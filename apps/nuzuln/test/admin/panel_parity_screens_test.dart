import 'package:drift/drift.dart' show Value;
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:nuzuln/src/features/admin/screens/badges_screen.dart';
import 'package:nuzuln/src/features/admin/screens/catalog_screen.dart';
import 'package:nuzuln/src/features/admin/screens/contact_messages_screen.dart';
import 'package:nuzuln/src/features/admin/screens/credentials_screen.dart';
import 'package:nuzuln/src/features/admin/screens/lessons/lessons_screen.dart';
import 'package:nuzuln/src/features/admin/screens/oversight_screens.dart';
import 'package:nuzuln/src/features/admin/screens/students_screen.dart';
import 'package:nuzuln/src/features/admin/screens/system_screens.dart';
import 'package:nuzuln/src/features/admin/screens/users_screen.dart';
import 'package:nuzuln/src/features/admin/shell/destinations.dart';
import 'package:nuzuln/src/screens/account_screen.dart';

import 'support/admin_harness.dart';
import 'support/snapshots.dart';

/// بنودُ خطة التوحيد (ت1–ت14): ما كان في اللوحة وحدها وصار للتطبيق — يظهر لصاحبه، ويُرسل طلبَه بعينه،
/// ويغيب عمّن لا يملكه.
void main() {
  late AdminHarness app;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() => app = AdminHarness());
  tearDown(() => app.dispose());

  Future<void> seed() async {
    final db = app.db;

    await db.into(db.institutes).insert(
          InstitutesCompanion.insert(id: const Value(1), uuid: 'ins-1', name: 'معهد النور'),
        );
    for (final (id, name, current) in [(1, 'دورة 1448', true), (2, 'دورة 1447', false)]) {
      await db.into(db.courses).insert(
            CoursesCompanion.insert(
              id: Value(id),
              uuid: 'crs-$id',
              instituteId: 1,
              name: name,
              startsOn: DateTime(2026, 9, 1),
              isCurrent: Value(current),
            ),
          );
    }
    await db.into(db.shifts).insert(
          ShiftsCompanion.insert(
            id: const Value(1),
            uuid: 'shf-1',
            courseId: 1,
            name: 'الدوام الصباحي',
            startsAt: '08:00:00',
            endsAt: '10:00:00',
          ),
        );
    await db.into(db.students).insert(
          StudentsCompanion.insert(
            id: const Value(1),
            uuid: 'stu-1',
            instituteId: 1,
            firstName: 'علي',
            fatherName: 'حسن',
            familyName: 'الشامي',
          ),
        );
  }

  Future<void> choose(WidgetTester tester, String action, {int menu = 0}) async {
    await tester.tap(find.byTooltip('إجراءات').at(menu));
    await app.flush(tester);
    await tester.tap(find.text(action));
    await app.flush(tester);
  }

  Future<void> confirm(WidgetTester tester, String label) async {
    await tester.tap(find.widgetWithText(FilledButton, label));
    await app.flush(tester);
  }

  List<String> ids(List<String> permissions) => [
        for (final section in desktopSections)
          if (permissions.any(section.permissions.contains)) section.id,
      ];

  test('the new doors open to whoever opens them in the panel', () {
    const programmer = ['devices', 'change-log', 'app-releases'];

    expect(ids(SeededRoles.developer), containsAll([...programmer, 'overview', 'messages', 'teacher-attendance']));
    expect(ids(SeededRoles.superAdmin), containsAll(['overview', 'messages']));
    expect(ids(SeededRoles.superAdmin).toSet().intersection(programmer.toSet()), isEmpty);
    expect(ids(SeededRoles.admin), contains('teacher-attendance'));
    expect(ids(SeededRoles.supervisor), contains('teacher-attendance'));
    for (final role in [SeededRoles.admin, SeededRoles.supervisor]) {
      expect(ids(role).toSet().intersection({...programmer, 'overview', 'messages'}), isEmpty);
    }
  });

  testWidgets('a student is deleted after a confirmation', (tester) async {
    when(() => app.api.deleteStudent('stu-1')).thenAnswer((_) async => response(null));
    await app.boot(SeededRoles.supervisor);
    await seed();
    await app.pump(tester, const StudentsScreen());

    await choose(tester, 'حذف الطالب');
    verifyNever(() => app.api.deleteStudent(any()));
    await confirm(tester, 'حذف');

    verify(() => app.api.deleteStudent('stu-1')).called(1);
    expect(find.text('حُذف الطالب.'), findsOneWidget);
    await app.settle(tester);
  });

  testWidgets('whoever only reads students gets no delete', (tester) async {
    await app.boot(['students.view']);
    await seed();
    await app.pump(tester, const StudentsScreen());

    expect(find.textContaining('علي'), findsWidgets);
    expect(find.byTooltip('إجراءات'), findsNothing);
    await app.settle(tester);
  });

  testWidgets('a course takes the structure of another', (tester) async {
    when(() => app.api.cloneCourse(any(), any())).thenAnswer((_) async => response({'data': {}}));
    await app.boot(SeededRoles.admin);
    await seed();
    await app.pump(tester, const CatalogScreen());

    await choose(tester, 'نسخ من دورة أخرى');
    final target = find.textContaining('نسخ إلى «دورة 1448»').evaluate().isNotEmpty ? 1 : 2;
    await tester.tap(find.byType(SimpleDialogOption));
    await app.flush(tester);

    verify(() => app.api.cloneCourse('crs-$target', {'source_uuid': 'crs-${3 - target}'})).called(1);
    await app.settle(tester);
  });

  testWidgets('a shift is deleted, and a refusal is read out', (tester) async {
    when(() => app.api.deleteShift('shf-1'))
        .thenThrow(const ValidationException('في هذا الدوام حلقاتٌ عاملة.', {}));
    await app.boot(SeededRoles.admin);
    await seed();
    await app.pump(tester, const CatalogScreen());
    await tester.tap(find.byType(Tab).at(1));
    await tester.pumpAndSettle();

    await tester.tap(find.byTooltip('حذف الدوام'));
    await app.flush(tester);
    await confirm(tester, 'حذف');

    verify(() => app.api.deleteShift('shf-1')).called(1);
    expect(find.text('في هذا الدوام حلقاتٌ عاملة.'), findsOneWidget);
    await app.settle(tester);
  });

  testWidgets('the award log takes back only what the server allows', (tester) async {
    Map<String, dynamic> award(String uuid, String student, {required bool revocable}) => {
          'uuid': uuid,
          'student': student,
          'badge': {'uuid': 'b-1', 'name': 'متطوّع', 'icon': 'hand', 'tier': 'bronze', 'kind': 'manual'},
          'awarded_on': '2026-12-01',
          'automatic': false,
          'awarded_by': 'خالد',
          'revocable': revocable,
        };

    when(app.api.adminBadges).thenAnswer((_) async => response({'data': []}));
    when(() => app.api.badgeAwardLog(1, any())).thenAnswer(
      (_) async => response({
        'data': [award('a-1', 'أحمد', revocable: true), award('a-2', 'سعيد', revocable: false)],
        'meta': {'current_page': 1, 'last_page': 1},
      }),
    );
    when(() => app.api.revokeStudentBadge('a-1')).thenAnswer((_) async => response({}));
    await app.boot(SeededRoles.supervisor);
    await app.pump(tester, const BadgesScreen());

    await tester.tap(find.byTooltip('سجل الأوسمة'));
    await tester.pumpAndSettle();
    expect(find.text('سعيد'), findsOneWidget);
    expect(find.byTooltip('سحب الوسام'), findsOneWidget);

    await tester.tap(find.byTooltip('سحب الوسام'));
    await app.flush(tester);
    await confirm(tester, 'سحب');

    verify(() => app.api.revokeStudentBadge('a-1')).called(1);
    verify(() => app.api.badgeAwardLog(1, any())).called(2);
    await app.settle(tester);
  });

  group('librarian', () {
    void users({required String role, required bool librarian}) {
      when(app.api.adminRoles).thenAnswer((_) async => response({'assignable': [], 'can_manage': true}));
      when(() => app.api.adminUsers(any(), any(), any(), any())).thenAnswer(
        (_) async => response({
          'data': [
            {
              'id': 7,
              'name': 'خالد',
              'is_active': true,
              'can_manage': true,
              'is_librarian': librarian,
              'roles': [
                {'role': role, 'label': 'دور', 'is_global': false},
              ],
            },
          ],
          'meta': {'current_page': 1, 'last_page': 1, 'total': 1},
        }),
      );
    }

    testWidgets('an admin appoints a supervisor', (tester) async {
      users(role: 'supervisor', librarian: false);
      when(() => app.api.setLibrarian(7, any())).thenAnswer((_) async => response({}));
      await app.boot(SeededRoles.admin);
      await app.pump(tester, const UsersScreen());

      await choose(tester, 'تعيينه أميناً للمكتبة');

      verify(() => app.api.setLibrarian(7, {'grant': true})).called(1);
      await app.settle(tester);
    });

    testWidgets('and takes it back', (tester) async {
      users(role: 'supervisor', librarian: true);
      when(() => app.api.setLibrarian(7, any())).thenAnswer((_) async => response({}));
      await app.boot(SeededRoles.admin);
      await app.pump(tester, const UsersScreen());

      await choose(tester, 'سحب أمانة المكتبة');

      verify(() => app.api.setLibrarian(7, {'grant': false})).called(1);
      await app.settle(tester);
    });

    testWidgets('it is not offered for an account that is not a supervisor', (tester) async {
      users(role: 'admin', librarian: false);
      await app.boot(SeededRoles.admin);
      await app.pump(tester, const UsersScreen());

      await tester.tap(find.byTooltip('إجراءات'));
      await app.flush(tester);

      expect(find.text('تعديل البيانات'), findsOneWidget);
      expect(find.text('تعيينه أميناً للمكتبة'), findsNothing);
      await app.settle(tester);
    });
  });

  testWidgets('credentials: the export is for its permission alone', (tester) async {
    when(() => app.api.adminCredentials(any(), any(), any(), any())).thenAnswer((_) async => response({'data': []}));
    await app.boot(['credentials.manage']);
    await app.pump(tester, const CredentialsScreen());
    expect(find.byTooltip('تصدير ملف'), findsNothing);

    await app.boot(SeededRoles.supervisor);
    await app.pump(tester, const SizedBox.shrink());
    await app.pump(tester, const CredentialsScreen());
    expect(find.byTooltip('تصدير ملف'), findsOneWidget);
    await app.settle(tester);
  });

  testWidgets('institutes are compared over the chosen range', (tester) async {
    when(() => app.api.institutesOverview(any())).thenAnswer(
      (_) async => response({
        'data': [
          {'uuid': 'i', 'name': 'معهد النور', 'is_active': true, 'students': 40, 'circles': 3, 'teachers': 4, 'sessions': 9, 'rate': 87.5, 'points': 120},
        ],
      }),
    );
    await app.boot(SeededRoles.superAdmin);
    await app.pump(tester, const InstitutesOverviewScreen());

    expect(find.text('87.5%'), findsOneWidget);
    expect(find.textContaining('40 طالباً · 3 حلقة · 4 أستاذاً'), findsOneWidget);

    await tester.tap(find.text('الأسبوع'));
    await app.flush(tester);
    verifyInOrder([() => app.api.institutesOverview('month'), () => app.api.institutesOverview('week')]);
    await app.settle(tester);
  });

  testWidgets('teacher attendance opens the log of one teacher', (tester) async {
    when(() => app.api.teacherAttendance(any())).thenAnswer(
      (_) async => response({
        'data': [
          {'uuid': 't-1', 'name': 'خالد الحمصي', 'circles': ['الفرقان'], 'present': 3, 'late': 1, 'absent': 1, 'excused': 0, 'unrecorded': 2, 'rate': 80},
        ],
      }),
    );
    when(() => app.api.teacherAttendanceLog('t-1', 'week')).thenAnswer(
      (_) async => response({
        'data': [
          {'date': '2026-12-20', 'circle': 'الفرقان', 'status': 'late', 'status_label': 'متأخّر', 'late_minutes': 12},
        ],
      }),
    );
    await app.boot(SeededRoles.supervisor);
    await app.pump(tester, const TeacherAttendanceScreen());

    expect(find.textContaining('بلا تسجيل 2'), findsOneWidget);
    await tester.tap(find.text('خالد الحمصي'));
    await tester.pumpAndSettle();

    expect(find.text('متأخّر 12 د'), findsOneWidget);
    await app.settle(tester);
  });

  testWidgets('contact messages are read page by page, filtered, marked and deleted', (tester) async {
    Map<String, dynamic> message(int id) => {
          'id': id,
          'name': 'مرسل $id',
          'phone': '0999',
          'subject_label': 'استفسار',
          'message': 'نص $id',
          'status': 'new',
          'created_at': '2026-12-20T10:00:00Z',
        };

    when(() => app.api.contactMessages(any(), any())).thenAnswer((call) async {
      final page = call.positionalArguments[1] as int;

      return response({
        'data': [message(page)],
        'meta': {'current_page': page, 'last_page': 2, 'total': 2},
      });
    });
    when(() => app.api.updateContactMessage(any(), any())).thenAnswer((_) async => response({}));
    when(() => app.api.deleteContactMessage(any())).thenAnswer((_) async => response(null));
    await app.boot(SeededRoles.superAdmin);
    await app.pump(tester, const ContactMessagesScreen());

    await tester.tap(find.byKey(const ValueKey('load-more')));
    await app.flush(tester);
    expect(find.text('مرسل 1'), findsOneWidget);
    expect(find.text('مرسل 2'), findsOneWidget);
    expect(find.byKey(const ValueKey('load-more')), findsNothing);

    await choose(tester, 'اجعلها: مقروءة');
    verify(() => app.api.updateContactMessage(1, {'status': 'read'})).called(1);

    await choose(tester, 'حذف');
    await confirm(tester, 'حذف');
    verify(() => app.api.deleteContactMessage(1)).called(1);

    await tester.tap(find.widgetWithText(ChoiceChip, 'تمّ الرد'));
    await app.flush(tester);
    verify(() => app.api.contactMessages('replied', 1)).called(1);
    await app.settle(tester);
  });

  testWidgets('devices show their version and what is stuck on them', (tester) async {
    when(() => app.api.systemDevices(1)).thenAnswer(
      (_) async => response({
        'data': [
          {'uuid': 'd', 'user': 'خالد', 'app': 'الأستاذ', 'platform': 'android', 'app_version': '1.7.0', 'app_build': 43, 'pending_ops': 2, 'failed_ops': 1},
        ],
        'meta': {'current_page': 1, 'has_more': false},
      }),
    );
    await app.boot(SeededRoles.developer);
    await app.pump(tester, const DevicesScreen());

    expect(find.textContaining('الإصدار 1.7.0 (43)'), findsOneWidget);
    expect(find.textContaining('معلّقة 2 · مرفوضة 1'), findsOneWidget);
    await app.settle(tester);
  });

  testWidgets('the change log filters by operation', (tester) async {
    when(() => app.api.systemChangeLog(any(), any())).thenAnswer(
      (_) async => response({
        'data': [
          {'id': 1, 'what': 'طالب', 'subject': 'علي الشامي', 'origin': 'الموقع', 'operation': 'update', 'operation_label': 'تعديل', 'actor': 'خالد'},
        ],
        'meta': {'current_page': 1, 'has_more': true},
      }),
    );
    await app.boot(SeededRoles.developer);
    await app.pump(tester, const ChangeLogScreen());

    expect(find.text('طالب: علي الشامي'), findsOneWidget);
    expect(find.byKey(const ValueKey('load-more')), findsOneWidget);

    await tester.tap(find.widgetWithText(ChoiceChip, 'حذف'));
    await app.flush(tester);
    verify(() => app.api.systemChangeLog('delete', 1)).called(1);
    await app.settle(tester);
  });

  testWidgets('a release is withdrawn only after a confirmation', (tester) async {
    when(app.api.systemAppReleases).thenAnswer(
      (_) async => response({
        'data': [
          {'uuid': 'r-1', 'target_label': 'أندرويد', 'version': '1.7.0', 'build_number': 43, 'published_at': '2026-12-20T10:00:00Z'},
        ],
      }),
    );
    when(() => app.api.publishAppRelease(any(), any())).thenAnswer((_) async => response({}));
    await app.boot(SeededRoles.developer);
    await app.pump(tester, const AppReleasesScreen());

    await tester.tap(find.byType(Switch));
    await app.flush(tester);
    verifyNever(() => app.api.publishAppRelease(any(), any()));
    await confirm(tester, 'سحب');

    verify(() => app.api.publishAppRelease('r-1', {'published': false})).called(1);
    await app.settle(tester);
  });

  testWidgets('lessons: a supervisor who takes attendance reads the reports and manages nothing', (tester) async {
    await app.boot(SeededRoles.supervisor);
    await app.pump(tester, const LessonsScreen());

    expect(find.text('التقارير'), findsOneWidget);
    expect(find.text('التصنيفات'), findsNothing);
    await app.settle(tester);
  });

  group('own account', () {
    setUp(() {
      when(() => app.api.me()).thenAnswer(
        (_) async => response({'first_name': 'علي', 'last_name': 'الشامي', 'username': 'student1000', 'email': null}),
      );
    });

    testWidgets('the name and the email are saved', (tester) async {
      when(() => app.api.updateOwnAccount(any())).thenAnswer((_) async => response({}));
      await app.boot(const []);
      await app.pump(tester, AccountScreen(session: app.dependencies.session));

      await tester.enterText(find.byKey(const ValueKey('account-last-name')), 'الحلبي');
      await tester.tap(find.byKey(const ValueKey('save-account')));
      await app.flush(tester);

      verify(() => app.api.updateOwnAccount({'first_name': 'علي', 'last_name': 'الحلبي', 'email': null})).called(1);
      await app.settle(tester);
    });

    testWidgets('a wrong password keeps the account and says so', (tester) async {
      when(() => app.api.deleteOwnAccount(any()))
          .thenThrow(const ValidationException('كلمة المرور غير صحيحة.', {}));
      await app.boot(const []);
      await app.pump(tester, AccountScreen(session: app.dependencies.session));

      await tester.tap(find.byKey(const ValueKey('delete-account')));
      await app.flush(tester);
      await tester.enterText(find.byKey(const ValueKey('delete-account-password')), 'x');
      await tester.pump();
      await tester.tap(find.byKey(const ValueKey('confirm-delete-account')));
      await app.flush(tester);

      expect(find.text('كلمة المرور غير صحيحة.'), findsOneWidget);
      verifyNever(() => app.api.logout());
      expect(await app.dependencies.tokenStore.readToken(), isNotNull);
      await app.settle(tester);
    });

    testWidgets('the right password deletes it and signs this device out', (tester) async {
      when(() => app.api.deleteOwnAccount(any())).thenAnswer((_) async => response(null));
      when(() => app.api.logout()).thenAnswer((_) async => response(null));
      await app.boot(const []);
      await app.pump(tester, AccountScreen(session: app.dependencies.session));

      await tester.tap(find.byKey(const ValueKey('delete-account')));
      await app.flush(tester);
      await tester.enterText(find.byKey(const ValueKey('delete-account-password')), 'secret');
      await tester.pump();
      await tester.tap(find.byKey(const ValueKey('confirm-delete-account')));
      await app.flush(tester);

      verify(() => app.api.deleteOwnAccount({'password': 'secret'})).called(1);
      expect(await app.dependencies.tokenStore.readToken(), isNull);
      await app.settle(tester);
    });
  });
}
