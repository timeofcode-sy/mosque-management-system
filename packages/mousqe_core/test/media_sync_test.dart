import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:drift/drift.dart' hide isNull, isNotNull;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image/image.dart' as img;
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:retrofit/retrofit.dart';

class _MockApiClient extends Mock implements ApiClient {}

HttpResponse<dynamic> _response(Map<String, dynamic> data) {
  return HttpResponse(data, Response(requestOptions: RequestOptions(), data: data));
}

DioException _rejected(ApiException error, int status) => DioException(
      requestOptions: RequestOptions(),
      response: Response(requestOptions: RequestOptions(), statusCode: status),
      error: error,
    );

/// صورةٌ حقيقية بالحجم المطلوب — فالتجهيزُ يفكّها ويصغّرها فعلاً.
Uint8List _jpeg({int width = 64, int height = 64}) =>
    Uint8List.fromList(img.encodeJpg(img.Image(width: width, height: height)));

const _student = 'student-1';

void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late Directory root;
  late MediaStore store;
  late SyncEngine engine;
  late MediaRepository media;

  setUpAll(() {
    registerFallbackValue(<String, dynamic>{});
    registerFallbackValue(MultipartFile.fromBytes(const []));
  });

  setUp(() async {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();
    root = await Directory.systemTemp.createTemp('media_sync_test_');
    store = MediaStore(root: () async => root, urlOf: (_) => null);
    engine = SyncEngine(db: db, apiClient: api, app: 'admin', deviceUuid: 'device-1', media: store);
    media = MediaRepository(db: db, syncEngine: engine, store: store);

    await db.into(db.students).insert(StudentsCompanion.insert(
          id: const Value(7),
          uuid: _student,
          instituteId: 1,
          firstName: 'أحمد',
          fatherName: 'محمد',
          familyName: 'الشامي',
          photoPath: const Value('students/old.jpg'),
        ));

    when(() => api.syncPush(any())).thenAnswer((_) async => _response({'applied': [], 'skipped': []}));
  });

  tearDown(() async {
    await db.close();
    await root.delete(recursive: true);
  });

  Future<String?> photo() => media.currentImage(MediaTarget.student, _student);

  Future<List<PendingOperation>> queue() =>
      (db.select(db.pendingOperations)..orderBy([(t) => OrderingTerm.asc(t.sequence)])).get();

  Map<String, dynamic> payloadOf(PendingOperation row) => jsonDecode(row.payload) as Map<String, dynamic>;

  group('offline', () {
    test('a picked photo is shown at once and queued for upload', () async {
      await media.setImage(MediaTarget.student, _student, await prepareImage(_jpeg(), MediaTarget.student));

      final shown = await photo();
      expect(MediaStore.isLocal(shown), isTrue);
      expect(await store.read(shown), isNotNull);

      final rows = await queue();
      expect(rows.single.type, MediaOperations.upload);
      expect(payloadOf(rows.single), containsPair('server_path', 'students/old.jpg'));
      expect(payloadOf(rows.single), containsPair('file', shown));
    });

    test('a newer decision replaces the queued one instead of following it', () async {
      await media.setImage(MediaTarget.student, _student, await prepareImage(_jpeg(), MediaTarget.student));
      final first = await photo();

      await media.setImage(MediaTarget.student, _student, await prepareImage(_jpeg(), MediaTarget.student));
      await media.removeImage(MediaTarget.student, _student);

      final rows = await queue();
      expect(rows.single.type, MediaOperations.remove);
      // ما كان على الخادم قبل القرارات الثلاث — لا مسارٌ محلّيٌّ من بينها.
      expect(payloadOf(rows.single), containsPair('server_path', 'students/old.jpg'));
      expect(await photo(), isNull);
      expect(await store.read(first), isNull, reason: 'the superseded file is deleted');
    });

    test('a pull before the upload keeps the local photo and remembers the server value', () async {
      await media.setImage(MediaTarget.student, _student, await prepareImage(_jpeg(), MediaTarget.student));
      final local = await photo();

      await SyncPayloadApplier(db).apply(
        tableName: 'students',
        operation: 'update',
        rowUuid: _student,
        payload: {
          'id': 7,
          'uuid': _student,
          'institute_id': 1,
          'first_name': 'أحمد المعدَّل',
          'father_name': 'محمد',
          'family_name': 'الشامي',
          'photo_path': 'students/by-someone-else.jpg',
        },
      );

      final row = await (db.select(db.students)..where((t) => t.uuid.equals(_student))).getSingle();
      expect(row.firstName, 'أحمد المعدَّل');
      expect(row.photoPath, local);
      expect(payloadOf((await queue()).single), containsPair('server_path', 'students/by-someone-else.jpg'));
    });
  });

  group('push', () {
    test('the batch goes first, then the photo, which settles the row', () async {
      final opUuid = await engine.enqueue('student.save', {'uuid': _student});
      when(() => api.syncPush(any())).thenAnswer((_) async => _response({'applied': [opUuid]}));
      when(() => api.uploadStudentPhoto(any(), any(), any())).thenAnswer(
        (invocation) async => _response({
          'data': {'photo_path': 'students/${invocation.positionalArguments[2]}.jpg'},
        }),
      );

      await media.setImage(MediaTarget.student, _student, await prepareImage(_jpeg(), MediaTarget.student));
      final uploadUuid = payloadOf((await queue()).last)['upload_uuid'] as String;

      await engine.push();

      verifyInOrder([
        () => api.syncPush(any()),
        () => api.uploadStudentPhoto(_student, any(), uploadUuid),
      ]);
      expect(await queue(), isEmpty);
      expect(await photo(), 'students/$uploadUuid.jpg');
      // الملفُّ المحلّي صار نسخةَ مساره الخادمي: يُعرض بلا تنزيل.
      expect(await store.read('students/$uploadUuid.jpg'), isNotNull);
    });

    test('a lost connection keeps the photo queued for the next cycle', () async {
      when(() => api.uploadStudentPhoto(any(), any(), any())).thenThrow(
        DioException(requestOptions: RequestOptions(), type: DioExceptionType.connectionError),
      );

      await media.setImage(MediaTarget.student, _student, await prepareImage(_jpeg(), MediaTarget.student));
      await engine.push();

      final rows = await queue();
      expect(rows.single.failedReason, isNull);
      expect(MediaStore.isLocal(await photo()), isTrue);
    });

    test('a rejected photo is isolated, and discarding it restores the server photo', () async {
      when(() => api.uploadStudentPhoto(any(), any(), any())).thenThrow(
        _rejected(const ValidationException('invalid', {'image': ['الصورة أكبر من المسموح.']}), 422),
      );

      await media.setImage(MediaTarget.student, _student, await prepareImage(_jpeg(), MediaTarget.student));
      final local = await photo();
      await engine.push();

      final failed = (await queue()).single;
      expect(failed.failedReason, 'الصورة أكبر من المسموح.');

      await engine.discardFailed(failed.opUuid);

      expect(await queue(), isEmpty);
      expect(await photo(), 'students/old.jpg');
      expect(await store.read(local), isNull);
    });

    test('a removal reaches the server and empties the column', () async {
      when(() => api.deleteStudentPhoto(any())).thenAnswer((_) async => _response({'data': {'photo_path': null}}));

      await media.removeImage(MediaTarget.student, _student);
      await engine.push();

      verify(() => api.deleteStudentPhoto(_student)).called(1);
      expect(await queue(), isEmpty);
      expect(await photo(), isNull);
    });

    test('an engine without a media store leaves photos queued', () async {
      final plain = SyncEngine(db: db, apiClient: api, app: 'teacher', deviceUuid: 'device-1');

      await media.setImage(MediaTarget.student, _student, await prepareImage(_jpeg(), MediaTarget.student));
      await plain.push();

      verifyNever(() => api.uploadStudentPhoto(any(), any(), any()));
      verifyNever(() => api.syncPush(any()));
      expect(await queue(), hasLength(1));
    });
  });

  group('prepareImage', () {
    test('a camera-sized photo shrinks to a 512 px JPEG', () async {
      final prepared = await prepareImage(_jpeg(width: 3000, height: 2000), MediaTarget.student);
      final decoded = img.decodeImage(prepared.bytes)!;

      expect(prepared.extension, 'jpg');
      expect(decoded.width, 512);
      expect(decoded.height, lessThan(512));
    });

    test('a transparent logo stays PNG', () async {
      final logo = img.Image(width: 300, height: 100, numChannels: 4);
      final prepared = await prepareImage(Uint8List.fromList(img.encodePng(logo)), MediaTarget.institute);

      expect(prepared.extension, 'png');
    });

    test('a file that is not an image is refused', () async {
      expect(
        () => prepareImage(Uint8List.fromList(utf8.encode('not an image')), MediaTarget.student),
        throwsA(isA<FormatException>()),
      );
    });
  });
}
