import 'package:drift/drift.dart' show Value;
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:nuzuln/src/widgets/lessons/lesson_attendance_screen.dart';
import 'package:nuzuln/src/widgets/lessons/lessons_day_view.dart';

class _MockApiClient extends Mock implements ApiClient {}

/// ✅ م.12.4 — شاشتا الدروس الجماعية: دروسُ اليوم، والتسجيلُ بالبحث وبرمز البطاقة (قارئ USB) والقائمةُ والإنهاء.
void main() {
  late AppDatabase db;
  late LessonRepository repository;
  final today = DateTime.now();
  final iso = today.toIso8601String().substring(0, 10);

  setUp(() async {
    db = AppDatabase(NativeDatabase.memory());
    repository = LessonRepository(
      db: db,
      syncEngine: SyncEngine(db: db, apiClient: _MockApiClient(), app: 'admin', deviceUuid: 'device-1'),
    );

    await db.into(db.circles).insert(CirclesCompanion.insert(id: const Value(1), uuid: 'crc-1', instituteId: 1, name: 'حلقة الفرقان'));
    await db.into(db.courseCircles).insert(
          CourseCirclesCompanion.insert(id: const Value(1), uuid: 'cc-1', courseId: 1, circleId: 1, shiftId: 1),
        );

    for (final (id, uuid, first, number) in [
      (1, '0190f0a0-0000-7000-8000-000000000001', 'علي', '1001'),
      (2, '0190f0a0-0000-7000-8000-000000000002', 'بدر', '1002'),
    ]) {
      await db.into(db.students).insert(StudentsCompanion.insert(
            id: Value(id),
            uuid: uuid,
            instituteId: 1,
            firstName: first,
            fatherName: 'سالم',
            familyName: 'الحلبي',
            registrationNo: Value(number),
          ));
      await db.into(db.enrollments).insert(EnrollmentsCompanion.insert(
            id: Value(id),
            uuid: 'enr-$id',
            courseCircleId: 1,
            studentId: id,
            enrolledOn: Value(DateTime(2026, 1, 1)),
          ));
    }

    await SyncPayloadApplier(db).apply(tableName: 'lessons', operation: 'create', rowUuid: 'les-1', payload: {
      'id': 1,
      'uuid': 'les-1',
      'institute_id': 1,
      'title': 'محاضرة في السيرة',
      'audience': 'institute',
      'schedule': 'once',
      'starts_on': iso,
      'is_active': true,
    });
  });

  tearDown(() => db.close());

  Widget wrap(Widget home) => MousqeApp(theme: MousqeTheme.light(), home: home);

  testWidgets('today lists the lesson with its audience and opens the recording screen', (tester) async {
    await tester.runAsync(() async {
      await tester.pumpWidget(wrap(Scaffold(body: LessonsDayView(repository: repository, graceMinutes: 0))));
      await Future<void>.delayed(const Duration(milliseconds: 300));
    });
    await tester.pump();

    expect(find.text('محاضرة في السيرة'), findsOneWidget);
    expect(find.textContaining('سُجّل 0 من 2'), findsOneWidget);
  });

  testWidgets('a card code typed by a USB reader records the student, and completion marks the rest', (tester) async {
    final lesson = (await tester.runAsync(repository.loadLessons))!.single;

    await tester.runAsync(() async {
      await tester.pumpWidget(wrap(LessonAttendanceScreen(repository: repository, lesson: lesson, date: today, graceMinutes: 0)));
      await Future<void>.delayed(const Duration(milliseconds: 300));
    });
    await tester.pump();

    expect(find.text('علي سالم الحلبي'), findsOneWidget);

    await tester.enterText(find.byKey(const ValueKey('lesson-search')), 'nuzuln://s/0190f0a0-0000-7000-8000-000000000001');
    await tester.runAsync(() async {
      await tester.testTextInput.receiveAction(TextInputAction.done);
      await Future<void>.delayed(const Duration(milliseconds: 300));
    });
    await tester.pump();

    var session = (await tester.runAsync(() => repository.loadSession(lesson, today)))!;
    expect(session.entryFor(1)!.status, AttendanceStatus.present);

    await tester.tap(find.byKey(const ValueKey('complete-lesson')));
    await tester.pumpAndSettle();
    await tester.runAsync(() async {
      await tester.tap(find.text('إنهاء').last);
      await Future<void>.delayed(const Duration(milliseconds: 300));
    });
    await tester.pump();

    session = (await tester.runAsync(() => repository.loadSession(lesson, today)))!;
    expect(session.entryFor(2)!.status, AttendanceStatus.absent);
    expect(session.status, 'completed');
  });
}
