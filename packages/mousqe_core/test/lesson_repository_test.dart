import 'dart:convert';

import 'package:drift/drift.dart' show OrderingTerm, Value;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';

import 'support/test_institute.dart';

class _MockApiClient extends Mock implements ApiClient {}

/// ✅ م.12.3 — الدروسُ الجماعية على الجهاز: الجمهور، والتسجيلُ أوف-لاين بالمسح والبحث، والتكرار، والتأخّر،
/// والإنهاء، والمسودّاتُ تحت ما حسمه الخادم، والنقاط، ورمزُ البطاقة.
void main() {
  late AppDatabase db;
  late TestInstitute fixture;
  late LessonRepository repository;

  final day = DateTime(2026, 9, 18); // الجمعة

  setUp(() async {
    db = AppDatabase(NativeDatabase.memory());
    fixture = await TestInstitute.seed(db);
    repository = LessonRepository(
      db: db,
      syncEngine: SyncEngine(
        db: db,
        apiClient: _MockApiClient(),
        app: 'teacher',
        deviceUuid: 'device-1',
      ),
    );

    // طالبٌ في حلقةٍ أخرى — ضيفٌ على درسٍ لحلقة الفرقان وحدها.
    await db
        .into(db.students)
        .insert(
          StudentsCompanion.insert(
            id: const Value(9),
            uuid: '0190f0a0-0000-7000-8000-000000000009',
            instituteId: 1,
            firstName: 'زيد',
            fatherName: 'عمر',
            familyName: 'الحموي',
            registrationNo: const Value('1009'),
          ),
        );
    await db
        .into(db.enrollments)
        .insert(
          EnrollmentsCompanion.insert(
            id: const Value(9),
            uuid: 'enr-9',
            courseCircleId: 2,
            studentId: 9,
            enrolledOn: Value(DateTime(2026, 9, 1)),
          ),
        );

    await SyncPayloadApplier(db).apply(
      tableName: 'lessons',
      operation: 'create',
      rowUuid: 'les-1',
      payload: {
        'id': 1,
        'uuid': 'les-1',
        'institute_id': 1,
        'title': 'مجلس التفسير',
        'audience': 'circles',
        'schedule': 'weekly',
        'starts_on': '2026-09-01',
        'weekdays': [5],
        'start_time': '17:00',
        'is_active': true,
      },
    );
    await SyncPayloadApplier(db).apply(
      tableName: 'lesson_circles',
      operation: 'create',
      rowUuid: 'lc-1',
      payload: {'id': 1, 'uuid': 'lc-1', 'lesson_id': 1, 'circle_id': 1},
    );
  });

  tearDown(() => db.close());

  Future<List<Map<String, dynamic>>> queue() async {
    final rows = await (db.select(
      db.pendingOperations,
    )..orderBy([(t) => OrderingTerm.asc(t.sequence)])).get();

    return [
      for (final row in rows)
        {'type': row.type, ...jsonDecode(row.payload) as Map<String, dynamic>},
    ];
  }

  Future<LessonView> lesson() async => (await repository.loadLessons()).single;

  test(
    'a weekly lesson occurs on its weekdays and its audience is its circles',
    () async {
      final view = await lesson();

      expect(view.occursOn(day), isTrue);
      expect(view.occursOn(day.add(const Duration(days: 1))), isFalse);
      expect(view.circleNames, ['حلقة الفرقان']);

      final today = await repository.loadDay(day);
      expect(today.single.audience, 3, reason: 'علي وبدر وجميل — لا زيد');
      expect(today.single.status, isNull);
    },
  );

  test('a whole-institute lesson counts students without a circle unless switched off', () async {
    // طالبٌ نشطٌ بلا حلقة، وآخرُ موقوف، وثالثٌ سُجّل في المعهد بعد الموعد.
    for (final (id, status, registered) in [
      (20, 'active', DateTime(2026, 9, 1)),
      (21, 'dismissed', DateTime(2026, 9, 1)),
      (22, 'active', DateTime(2026, 9, 30)),
    ]) {
      await db.into(db.students).insert(
            StudentsCompanion.insert(
              id: Value(id),
              uuid: 'stu-$id',
              instituteId: 1,
              firstName: 'ضيف',
              fatherName: 'بلا',
              familyName: 'حلقة',
              status: Value(status),
              registrationDate: Value(registered),
            ),
          );
    }

    Future<void> wholeInstitute({required bool includeUnassigned}) => SyncPayloadApplier(db).apply(
          tableName: 'lessons',
          operation: 'update',
          rowUuid: 'les-1',
          payload: {
            'id': 1,
            'uuid': 'les-1',
            'institute_id': 1,
            'title': 'مجلس الفجر',
            'audience': 'institute',
            'include_unassigned': includeUnassigned,
            'schedule': 'weekly',
            'starts_on': '2026-09-01',
            'weekdays': [5],
            'is_active': true,
          },
        );

    await wholeInstitute(includeUnassigned: true);
    final withThem = await repository.loadSession(await lesson(), day);
    final unassigned = withThem.entryFor(20)!;
    expect(unassigned.guest, isFalse);
    expect(unassigned.circleName, isNull);
    expect(withThem.entryFor(21), isNull, reason: 'الموقوفُ لا يُعدّ');
    expect(withThem.entryFor(22), isNull, reason: 'سُجّل في المعهد بعد الموعد');

    await repository.complete(withThem);
    final completed = await repository.loadSession(await lesson(), day);
    expect(completed.entryFor(20)!.status, AttendanceStatus.absent);

    await wholeInstitute(includeUnassigned: false);
    final withoutThem = await repository.loadSession(await lesson(), day);
    expect(withoutThem.entryFor(20)?.guest ?? true, isTrue, reason: 'بلا الخيار لا يُعدّ إلا ضيفاً سُجّل');
  });

  test('a scan records present offline, a repeat changes nothing, and a guest is recorded', () async {
    var session = await repository.loadSession(await lesson(), day);

    final first = await repository.record(
      session: session,
      studentId: TestInstitute.ali,
      method: 'scan',
      graceMinutes: 0,
      now: DateTime(2026, 9, 18, 16, 55),
    );
    expect(first!.status, AttendanceStatus.present);

    session = await repository.loadSession(await lesson(), day);
    final again = await repository.record(
      session: session,
      studentId: TestInstitute.ali,
      method: 'scan',
      graceMinutes: 0,
    );
    expect(again!.repeated, isTrue);

    final guest = await repository.record(
      session: session,
      studentId: 9,
      method: 'search',
      graceMinutes: 0,
      now: DateTime(2026, 9, 18, 17, 20),
    );
    expect(guest!.guest, isTrue);
    expect(guest.status, AttendanceStatus.late);
    expect(guest.lateMinutes, 20);

    session = await repository.loadSession(await lesson(), day);
    expect(session.count(AttendanceStatus.present), 1);
    expect(
      session.entries.where((entry) => entry.guest).single.fullName,
      'زيد عمر الحموي',
    );
    expect(session.status, 'draft');

    final ops = await queue();
    expect(ops.map((op) => op['type']), [
      'lesson.session.open',
      'lesson.attendance.take',
      'lesson.attendance.take',
    ]);
    expect(ops[1]['lesson_uuid'], 'les-1');
    expect(ops[1]['session_date'], '2026-09-18');
    expect((ops[2]['attendances'] as List).single['late_minutes'], 20);
  });

  test('completion writes absences and excuses for the rest and queues one operation', () async {
    await fixture.approveExcuse(TestInstitute.badr, day);
    var session = await repository.loadSession(await lesson(), day);
    await repository.record(
      session: session,
      studentId: TestInstitute.ali,
      method: 'list',
      graceMinutes: 0,
      now: DateTime(2026, 9, 18, 16),
    );

    session = await repository.loadSession(await lesson(), day);
    await repository.complete(session);

    session = await repository.loadSession(await lesson(), day);
    expect(session.status, 'completed');
    expect(
      session.entryFor(TestInstitute.badr)!.status,
      AttendanceStatus.excused,
    );
    expect(
      session.entryFor(TestInstitute.jamil)!.status,
      AttendanceStatus.absent,
    );
    expect((await queue()).last['type'], 'lesson.session.complete');
  });

  test('drafts settle under what the server confirmed', () async {
    final session = await repository.loadSession(await lesson(), day);
    await repository.setStatus(
      session: session,
      studentId: TestInstitute.ali,
      status: AttendanceStatus.absent,
    );

    final applier = SyncPayloadApplier(db);
    await applier.apply(
      tableName: 'lesson_sessions',
      operation: 'create',
      rowUuid: 'ls-1',
      payload: {
        'id': 1,
        'uuid': 'ls-1',
        'lesson_id': 1,
        'session_date': '2026-09-18',
        'status': 'draft',
      },
    );
    await applier.apply(
      tableName: 'lesson_attendances',
      operation: 'create',
      rowUuid: 'la-1',
      payload: {
        'id': 1,
        'uuid': 'la-1',
        'lesson_session_id': 1,
        'student_id': TestInstitute.ali,
        'status': 'present',
        'recorded_at': '2026-09-18T14:00:00Z',
      },
    );

    expect(
      (await repository.loadSession(
        await lesson(),
        day,
      )).entryFor(TestInstitute.ali)!.status,
      AttendanceStatus.absent,
      reason: 'المسودّةُ تعلو حتى يُفرغ الطابور',
    );

    await db.delete(db.pendingOperations).go();
    await repository.clearSettledDrafts();

    final settled = await repository.loadSession(await lesson(), day);
    expect(
      settled.entryFor(TestInstitute.ali)!.status,
      AttendanceStatus.present,
    );
    expect(settled.sessionUuid, 'ls-1');

    final points = await repository.points(
      [TestInstitute.ali],
      day,
      day,
      const {'present': 3, 'late': 1, 'excused': 0, 'absent': 0},
    );
    expect(points[TestInstitute.ali], 3);
  });

  test('the card code and the registration number find the student', () async {
    expect(
      (await repository.studentByCode(
        'nuzuln://s/0190F0A0-0000-7000-8000-000000000009',
      ))!.id,
      9,
    );
    expect((await repository.studentByCode('1009'))!.id, 9);
    expect(
      await repository.studentByCode(
        'nuzuln://s/0190f0a0-0000-7000-8000-00000000ffff',
      ),
      isNull,
    );
    expect((await repository.search('زيد')).single.circleName, 'حلقة النهار');
    expect(parseStudentQr('hello'), isNull);
  });
}
