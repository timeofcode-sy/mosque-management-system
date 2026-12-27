import 'package:dio/dio.dart';
import 'package:drift/drift.dart' show Value;
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:nuzuln/src/features/admin/screens/student_profile_screen.dart';

import 'support/admin_harness.dart';

/// انقطاعُ الشبكة يصل قبل أن يستمع له `FutureBuilder` — كان يصعد خطأً طليقاً إلى Sentry
/// (`Failed host lookup` من ملفّ الطالب) وإن عرضت الشاشةُ رسالتَه.
void main() {
  late AdminHarness harness;

  setUp(() => harness = AdminHarness());
  tearDown(() => harness.dispose());

  DioException offline() => DioException(
        requestOptions: RequestOptions(),
        type: DioExceptionType.connectionError,
        error: 'Failed host lookup',
      );

  testWidgets('a student profile opened offline says so and leaks no error', (tester) async {
    await harness.db.into(harness.db.students).insert(
          StudentsCompanion.insert(
            id: const Value(7),
            uuid: 'stu-7',
            instituteId: 1,
            firstName: 'علي',
            fatherName: 'أحمد',
            familyName: 'الحلبي',
          ),
        );
    when(() => harness.api.adminStudentBadges(any())).thenAnswer((_) async => throw offline());
    when(() => harness.api.adminExams(any())).thenAnswer((_) async => throw offline());

    await harness.boot(['students.view']);
    await harness.pump(tester, const StudentProfileScreen(studentId: 7));

    await tester.scrollUntilVisible(find.text('الأوسمة'), 300);
    await harness.flush(tester);

    expect(tester.takeException(), isNull);
    expect(find.text('الأوسمةُ تحتاج اتصالاً.'), findsOneWidget);

    await harness.settle(tester);
  });
}
