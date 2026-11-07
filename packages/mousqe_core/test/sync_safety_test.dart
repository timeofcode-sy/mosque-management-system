import 'package:dio/dio.dart';
import 'package:drift/drift.dart' hide isNotNull, isNull;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/src/api/api_client.dart';
import 'package:mousqe_core/src/db/database.dart';
import 'package:mousqe_core/src/sync/sync_engine.dart';
import 'package:retrofit/retrofit.dart';

class _MockApiClient extends Mock implements ApiClient {}

HttpResponse<dynamic> _response(Map<String, dynamic> data) {
  return HttpResponse(data, Response(requestOptions: RequestOptions(), data: data));
}

Map<String, dynamic> _circleChange(int seq, String uuid) => {
      'server_seq': seq,
      'table_name': 'circles',
      'row_uuid': uuid,
      'operation': 'create',
      'payload': {'id': seq, 'uuid': uuid, 'institute_id': 1, 'name': 'حلقة $seq'},
    };

/// ما يحمي كتاباتِ الجهاز حين يتعثّر الخادم أو يعود إلى نسخةٍ أقدم.
void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late SyncEngine engine;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();
    engine = SyncEngine(db: db, apiClient: api, app: 'teacher', deviceUuid: 'device-1');
  });

  tearDown(() => db.close());

  Future<int> queued() => db.pendingOperations.count().getSingle();

  Future<int> cursor() async {
    final row = await db.select(db.syncState).getSingleOrNull();

    return row?.lastPulledSeq ?? 0;
  }

  group('push', () {
    test('a deferred operation stays queued and is neither isolated nor deleted', () async {
      final first = await engine.enqueue('attendance.session.open', {});
      final second = await engine.enqueue('attendance.take', {});

      when(() => api.syncPush(any())).thenAnswer(
        (_) async => _response({
          'applied': [first],
          'skipped': <String>[],
          'deferred': [second],
          'failed': <Map<String, dynamic>>[],
        }),
      );

      await engine.push();

      final rows = await db.select(db.pendingOperations).get();

      expect(rows.map((row) => row.opUuid), [second]);
      expect(rows.single.failedReason, isNull);
    });

    test('a long queue goes out in bounded batches, in order', () async {
      for (var i = 0; i < 450; i++) {
        await engine.enqueue('points.award', {'n': i});
      }

      final sizes = <int>[];
      final order = <int>[];

      when(() => api.syncPush(any())).thenAnswer((invocation) async {
        final body = invocation.positionalArguments.first as Map<String, dynamic>;
        final operations = (body['operations'] as List).cast<Map<String, dynamic>>();

        sizes.add(operations.length);
        order.addAll(operations.map((op) => op['n'] as int));

        return _response({
          'applied': [for (final op in operations) op['op_uuid']],
          'skipped': <String>[],
          'failed': <Map<String, dynamic>>[],
        });
      });

      await engine.push();

      expect(sizes, [200, 200, 50]);
      expect(order, List.generate(450, (i) => i));
      expect(await queued(), 0);
    });

    test('a deferred batch holds back the batches behind it', () async {
      for (var i = 0; i < 250; i++) {
        await engine.enqueue('points.award', {'n': i});
      }

      when(() => api.syncPush(any())).thenAnswer((invocation) async {
        final body = invocation.positionalArguments.first as Map<String, dynamic>;
        final operations = (body['operations'] as List).cast<Map<String, dynamic>>();

        return _response({
          'applied': <String>[],
          'skipped': <String>[],
          'deferred': [for (final op in operations) op['op_uuid']],
          'failed': <Map<String, dynamic>>[],
        });
      });

      await engine.push();

      verify(() => api.syncPush(any())).called(1);
      expect(await queued(), 250);
    });

    test('the batch tells the server the time and what waits on the device', () async {
      await engine.enqueue('attendance.session.open', {});
      Map<String, dynamic>? sent;

      when(() => api.syncPush(any())).thenAnswer((invocation) async {
        sent = invocation.positionalArguments.first as Map<String, dynamic>;

        return _response({'applied': <String>[], 'skipped': <String>[], 'failed': <Map<String, dynamic>>[]});
      });

      await engine.push();

      expect(DateTime.tryParse(sent!['sent_at'] as String), isNotNull);
      expect(sent!['queue'], {'pending': 1, 'failed': 0});
    });
  });

  group('pull', () {
    test('a page that fails half way leaves neither rows nor a moved cursor', () async {
      when(() => api.syncPull(any(), any(), any())).thenAnswer(
        (_) async => _response({
          'server_seq': 2,
          'changes': [
            _circleChange(1, 'c-1'),
            {'server_seq': 2, 'table_name': 'circles', 'row_uuid': 'c-2', 'operation': 'create', 'payload': {'id': 'bad'}},
          ],
        }),
      );

      await expectLater(engine.pull(), throwsA(anything));

      expect(await db.select(db.circles).get(), isEmpty);
      expect(await cursor(), 0);
    });

    test('a raised epoch rebuilds the store and keeps the queue', () async {
      await db.writeAppState('sync_epoch', '1');
      await db.into(db.circles).insert(
            CirclesCompanion.insert(id: const Value(9), uuid: 'stale', instituteId: 1, name: 'قديمة'),
          );
      await db.into(db.syncState).insert(SyncStateCompanion.insert(deviceUuid: 'device-1', lastPulledSeq: const Value(500)));
      final op = await engine.enqueue('attendance.take', {});

      final asked = <int>[];

      when(() => api.syncPull(any(), any(), any())).thenAnswer((invocation) async {
        final since = invocation.positionalArguments.first as int;
        asked.add(since);

        return _response({
          'server_seq': since == 0 ? 1 : since,
          'sync_epoch': 2,
          'resync': false,
          'changes': since == 0 && asked.length == 2 ? [_circleChange(1, 'fresh')] : <Map<String, dynamic>>[],
        });
      });

      await engine.pull();

      expect(asked.first, 500);
      expect(asked[1], 0);
      expect((await db.select(db.circles).get()).map((row) => row.uuid), ['fresh']);
      expect((await db.select(db.pendingOperations).getSingle()).opUuid, op);
      expect(await db.readAppState('sync_epoch'), '2');
    });

    test('a cursor ahead of the server rebuilds the store', () async {
      await db.into(db.syncState).insert(SyncStateCompanion.insert(deviceUuid: 'device-1', lastPulledSeq: const Value(900)));

      when(() => api.syncPull(any(), any(), any())).thenAnswer((invocation) async {
        final since = invocation.positionalArguments.first as int;

        return _response({
          'server_seq': since,
          'sync_epoch': 1,
          'resync': since == 900,
          'changes': <Map<String, dynamic>>[],
        });
      });

      await engine.pull();

      verify(() => api.syncPull(900, any(), any())).called(1);
      verify(() => api.syncPull(0, any(), any())).called(1);
      expect(await cursor(), 0);
    });

    test('a server without the epoch is left alone', () async {
      await db.into(db.syncState).insert(SyncStateCompanion.insert(deviceUuid: 'device-1', lastPulledSeq: const Value(7)));

      when(() => api.syncPull(any(), any(), any())).thenAnswer(
        (_) async => _response({'server_seq': 7, 'changes': <Map<String, dynamic>>[]}),
      );

      await engine.pull();

      expect(await cursor(), 7);
    });

    test('deleting a session takes its attendance rows with it', () async {
      await db.into(db.attendanceSessions).insert(
            AttendanceSessionsCompanion.insert(
              id: const Value(5),
              uuid: 'session-1',
              courseCircleId: 1,
              sessionDate: DateTime(2026, 9, 1),
            ),
          );
      await db.into(db.attendances).insert(
            AttendancesCompanion.insert(
              id: const Value(6),
              uuid: 'row-1',
              attendanceSessionId: 5,
              studentId: 1,
              recordedAt: DateTime(2026, 9, 1),
            ),
          );

      when(() => api.syncPull(any(), any(), any())).thenAnswer((invocation) async {
        final since = invocation.positionalArguments.first as int;

        return _response({
          'server_seq': 1,
          'changes': since == 0
              ? [
                  {'server_seq': 1, 'table_name': 'attendance_sessions', 'row_uuid': 'session-1', 'operation': 'delete', 'payload': null},
                ]
              : <Map<String, dynamic>>[],
        });
      });

      await engine.pull();

      expect(await db.select(db.attendances).get(), isEmpty);
    });
  });

  test('clearing what came from the server keeps what has not reached it', () async {
    await db.into(db.circles).insert(
          CirclesCompanion.insert(id: const Value(1), uuid: 'c', instituteId: 1, name: 'حلقة'),
        );
    await db.writeAppState('username', 'teacher1');
    await engine.enqueue('attendance.take', {});

    await db.clearSynced();

    expect(await db.select(db.circles).get(), isEmpty);
    expect(await queued(), 1);
    expect(await db.readAppState('username'), 'teacher1');
  });
}
