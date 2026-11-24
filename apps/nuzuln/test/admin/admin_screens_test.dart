import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:drift/drift.dart' show Value;
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:nuzuln/src/features/admin/di/app_scope.dart';
import 'package:nuzuln/src/features/admin/screens/announcements_screen.dart';
import 'package:nuzuln/src/features/admin/screens/catalog_screen.dart';
import 'package:nuzuln/src/features/admin/screens/circles_screen.dart';
import 'package:nuzuln/src/features/admin/screens/institute_data_screen.dart';
import 'package:nuzuln/src/features/admin/screens/institute_settings_screen.dart';
import 'package:nuzuln/src/features/admin/screens/stats_screen.dart';
import 'package:nuzuln/src/features/admin/screens/curricula_screen.dart';
import 'package:nuzuln/src/features/admin/screens/exams_screen.dart';
import 'package:nuzuln/src/features/admin/screens/excuses_screen.dart';
import 'package:nuzuln/src/features/admin/screens/fields_traits_screen.dart';
import 'package:nuzuln/src/features/admin/screens/student_form_screen.dart';
import 'package:nuzuln/src/features/admin/screens/students_screen.dart';
import 'package:nuzuln/src/features/admin/screens/teachers_screen.dart';
import 'package:nuzuln/src/features/admin/screens/users_screen.dart';
import 'package:nuzuln/src/features/admin/state/institute_switcher.dart';
import 'package:nuzuln/src/features/admin/widgets/adaptive.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:retrofit/retrofit.dart';

import 'support/snapshots.dart';

class _MockApiClient extends Mock implements ApiClient {}

class _MemoryTokenStore implements TokenStore {
  String? token = '12|secret';

  @override
  Future<String?> readToken() async => token;

  @override
  Future<void> saveToken(String value) async => token = value;

  @override
  Future<void> clearToken() async => token = null;

  @override
  Future<String> deviceUuid() async => 'device-1';
}

HttpResponse<dynamic> _response(Object? data) =>
    HttpResponse(data, Response(requestOptions: RequestOptions(), data: data));

/// شاشاتُ الإدارة اليومية وسطحِ الإدارة — ✅ م.6.5.
///
/// وما يُقاس هنا هو نفسُ ما قاسته م.6.3 في القائمة الجانبية وم.6.4 في شاشة
/// التفقّد، **داخلَ الأبواب الجديدة**: أن الواجهة تُبنى على `user.permissions`،
/// وأن **ما لا يملكه المستخدم لا يظهر أصلاً** — لا معطَّلاً ولا برسالةِ رفضٍ عند
/// الضغط. ونفسُ الشيفرة، ولقطتان.
void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late AppDependencies dependencies;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();
  });

  tearDown(() => db.close());

  Future<void> boot(List<String> permissions) async {
    final tokens = _MemoryTokenStore();
    final engine = SyncEngine(
      db: db,
      apiClient: api,
      app: 'admin_desktop',
      deviceUuid: 'device-1',
    );
    final session = SessionController(
      db: db,
      apiClient: api,
      tokenStore: tokens,
      deviceUuid: 'device-1',
      app: 'admin_desktop',
      appLabel: 'إدارة المعهد',
      activeInstitute: ActiveInstitute(),
    );
    final sync = SyncController(engine: engine, session: session);

    when(() => api.bootstrap()).thenAnswer(
      (_) async => _response(bootstrapBody(permissions: permissions)),
    );

    dependencies = AppDependencies(
      endpoint: ServerEndpoint(fallbackBaseUrl: 'http://test.invalid/api/v1'),
      db: db,
      tokenStore: tokens,
      apiClient: api,
      syncEngine: engine,
      session: session,
      sync: sync,
      institutes: InstituteSwitcher(session: session, sync: sync),
      circles: CircleRepository(db: db, syncEngine: engine),
      students: StudentRepository(db: db, syncEngine: engine),
      catalog: CatalogRepository(db: db, apiClient: api),
      admin: AdminRepository(apiClient: api),
      content: InstituteContentRepository(db: db, apiClient: api),
      stats: StatsRepository(db: db),
      conflicts: ConflictRepository(apiClient: api),
      media: testMedia(db, engine),
    );

    await session.restore();
  }

  /// معهدٌ بدورةٍ جارية وحلقةٍ وطالبٍ مسجَّل — كما يصل في `sync/pull`.
  Future<void> seed() async {
    await db.into(db.institutes).insert(
          InstitutesCompanion.insert(
            id: const Value(1),
            uuid: 'ins-1',
            name: 'معهد النور',
          ),
        );
    await db.into(db.courses).insert(
          CoursesCompanion.insert(
            id: const Value(1),
            uuid: 'crs-1',
            instituteId: 1,
            name: 'دورة 1447',
            startsOn: DateTime(2026, 9, 1),
            isCurrent: const Value(true),
          ),
        );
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
    await db.into(db.shiftDays).insert(
          ShiftDaysCompanion.insert(uuid: 'sd-1', shiftId: 1, weekday: 1),
        );
    await db.into(db.circles).insert(
          CirclesCompanion.insert(
            id: const Value(1),
            uuid: 'crc-1',
            instituteId: 1,
            name: 'حلقة الفرقان',
          ),
        );
    await db.into(db.courseCircles).insert(
          CourseCirclesCompanion.insert(
            id: const Value(1),
            uuid: 'cc-1',
            courseId: 1,
            circleId: 1,
            shiftId: 1,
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
            registrationNo: const Value('S-101'),
          ),
        );
    await db.into(db.enrollments).insert(
          EnrollmentsCompanion.insert(
            id: const Value(1),
            uuid: 'enr-1',
            courseCircleId: 1,
            studentId: 1,
            enrolledOn: Value(DateTime(2026, 9, 1)),
          ),
        );
  }

  Future<void> pump(WidgetTester tester, Widget screen) async {
    tester.view.physicalSize = const Size(1440, 1024);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      AppScope(
        dependencies: dependencies,
        child: MousqeApp(
          // ثيمُ المكتب لا ثيمُ الهاتف — درسُ [CHECKPOINT-PHASE-6.4.MD §7].
          theme: MousqeTheme.light(density: NzDensity.desktop),
          home: screen,
        ),
      ),
    );
    await tester.pump();
  }

  /// تفكيكُ الشجرة ثم تمريرُ الزمن — تدفّقاتُ drift تُبقي مؤقّتَ إبقاءٍ بعد
  /// انصراف آخر مستمع، وإطارُ الاختبار يفحصها قبل `tearDown`.
  Future<void> settle(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 15));
  }

  group('the student roster', () {
    testWidgets('shows each student current circle and the register button',
        (tester) async {
      await boot(SeededRoles.supervisor);
      await seed();
      await pump(tester, const StudentsScreen());
      await tester.pump();

      expect(find.text('علي حسن الشامي'), findsOneWidget);
      expect(find.text('S-101'), findsOneWidget);
      expect(find.text('حلقة الفرقان'), findsOneWidget);
      expect(find.text('تسجيل طالب'), findsOneWidget);

      await settle(tester);
    });

    testWidgets('search folds hamza and the circle filter finds the unplaced',
        (tester) async {
      await boot(SeededRoles.supervisor);
      await seed();
      // طالبٌ ثانٍ بلا حلقة، وأبوه متوفى.
      await db.into(db.students).insert(
            StudentsCompanion.insert(
              id: const Value(2),
              uuid: 'stu-2',
              instituteId: 1,
              firstName: 'أحمد',
              fatherName: 'محمود',
              familyName: 'سكر',
            ),
          );
      await pump(tester, const StudentsScreen());
      await tester.pump();

      // «احمد» بلا همزة تجد «أحمد».
      await tester.enterText(find.byType(TextField).first, 'احمد سكر');
      await tester.pump();
      expect(find.text('أحمد محمود سكر'), findsOneWidget);
      expect(find.text('علي حسن الشامي'), findsNothing);

      await tester.enterText(find.byType(TextField).first, '');
      await tester.pump();

      await tester.tap(find.text('كل الحلقات'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('بلا حلقة').last);
      await tester.pumpAndSettle();

      expect(find.text('أحمد محمود سكر'), findsOneWidget);
      expect(find.text('علي حسن الشامي'), findsNothing);
      // وشارةُ التصفية تُزال فيعود الكشف كاملاً.
      await tester.tap(find.byIcon(Icons.clear).first);
      await tester.pumpAndSettle();
      expect(find.text('علي حسن الشامي'), findsOneWidget);

      await settle(tester);
    });

    testWidgets('an account that only reads gets no register button',
        (tester) async {
      // الأستاذُ يملك `students.view` ولا يملك `students.manage`.
      await boot(SeededRoles.teacher);
      await seed();
      await pump(tester, const StudentsScreen());
      await tester.pump();

      expect(find.text('علي حسن الشامي'), findsOneWidget);
      // ولا زرَّ معطَّلاً: بابٌ مقفلٌ ظاهر يجعل نصفَ البرنامج حائطاً.
      expect(find.text('تسجيل طالب'), findsNothing);
      expect(find.byTooltip('نقل إلى حلقة أخرى'), findsNothing);

      await settle(tester);
    });
  });

  group('the registration form', () {
    /// علي ابنُ «حسن الشامي» و«مريم العلي» — كما يصلان في `sync/pull`.
    Future<void> seedParents() async {
      for (final (id, name, relation) in [
        (1, 'حسن الشامي', 'father'),
        (2, 'مريم العلي', 'mother'),
      ]) {
        await db.into(db.guardians).insert(
              GuardiansCompanion.insert(
                id: Value(id),
                uuid: 'grd-$id',
                instituteId: 1,
                fullName: name,
              ),
            );
        await db.into(db.guardianStudentTable).insert(
              GuardianStudentTableCompanion.insert(
                uuid: 'gs-$id',
                guardianId: id,
                studentId: 1,
                relation: Value(relation),
              ),
            );
      }
    }

    /// الاستمارةُ مفتوحةً فوق شاشةٍ أخرى، فيعود منها الحفظُ كما في التطبيق.
    Future<void> openForm(WidgetTester tester) async {
      await pump(
        tester,
        Builder(
          builder: (context) => TextButton(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => const StudentFormScreen(),
              ),
            ),
            child: const Text('افتح'),
          ),
        ),
      );
      await tester.tap(find.text('افتح'));
      await tester.pumpAndSettle();
    }

    Future<void> type(WidgetTester tester, String label, String text) =>
        tester.enterText(find.widgetWithText(TextFormField, label), text);

    testWidgets('the father full name follows the personal data, read-only',
        (tester) async {
      await boot(SeededRoles.supervisor);
      await seed();
      await openForm(tester);

      await type(tester, 'اسم الأب *', 'حسان');
      await type(tester, 'اسم العائلة *', 'الأحمد');
      await tester.pump();

      final field = tester.widget<TextField>(
        find.descendant(
          of: find.widgetWithText(TextFormField, 'اسم الأب الكامل'),
          matching: find.byType(TextField),
        ),
      );

      expect(field.controller!.text, 'حسان الأحمد');
      expect(field.readOnly, isTrue);
      // اسمُ الأم بقسمين يُكتبان، لا حقلٌ واحدٌ للاسم الكامل.
      expect(find.text('اسم الأم'), findsOneWidget);
      expect(find.text('كنية الأم'), findsOneWidget);
      expect(find.text('اسم الأم الكامل'), findsNothing);

      await settle(tester);
    });

    testWidgets('a confirmed brother is linked to the registered parents',
        (tester) async {
      await boot(SeededRoles.supervisor);
      await seed();
      await seedParents();
      await openForm(tester);

      await type(tester, 'اسم الطالب *', 'عمر');
      await type(tester, 'اسم الأب *', 'حسن');
      await type(tester, 'اسم العائلة *', 'الشامي');
      await type(tester, 'اسم الأم', 'مريم');
      await type(tester, 'كنية الأم', 'العلي');

      await tester.tap(find.text('حفظ'));
      // مؤشّرُ الحفظ يدور ما دام السؤال مفتوحاً، فلا يستقرّ الإطار.
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      expect(
        find.text('هل الطالب عمر حسن الشامي هو أخ الطالب علي حسن الشامي؟'),
        findsOneWidget,
      );

      await tester.tap(find.text('نعم، أخوان'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      final operation = await db.select(db.pendingOperations).getSingle();
      final payload = jsonDecode(operation.payload) as Map<String, dynamic>;

      expect(
        payload['sibling_guardian_uuids'],
        {'father': 'grd-1', 'mother': 'grd-2'},
      );

      await settle(tester);
    });

    testWidgets('a declined brother is saved with parents of its own',
        (tester) async {
      await boot(SeededRoles.supervisor);
      await seed();
      await seedParents();
      await openForm(tester);

      await type(tester, 'اسم الطالب *', 'عمر');
      await type(tester, 'اسم الأب *', 'حسن');
      await type(tester, 'اسم العائلة *', 'الشامي');
      await type(tester, 'اسم الأم', 'مريم');
      await type(tester, 'كنية الأم', 'العلي');

      await tester.tap(find.text('حفظ'));
      // مؤشّرُ الحفظ يدور ما دام السؤال مفتوحاً، فلا يستقرّ الإطار.
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));
      await tester.tap(find.text('لا، ليسا أخوين'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));

      final operation = await db.select(db.pendingOperations).getSingle();
      final payload = jsonDecode(operation.payload) as Map<String, dynamic>;

      expect(payload.containsKey('sibling_guardian_uuids'), isFalse);
      final guardians = payload['guardians'] as Map;

      expect(guardians['father']['first_name'], 'حسن');
      expect(guardians['father']['family_name'], 'الشامي');
      expect(guardians['mother']['first_name'], 'مريم');
      expect(guardians['mother']['family_name'], 'العلي');

      await settle(tester);
    });
  });

  group('absence excuses', () {
    Future<void> seedExcuse() async {
      await db.into(db.absenceExcusesTable).insert(
            AbsenceExcusesTableCompanion.insert(
              uuid: 'exc-1',
              studentId: 1,
              fromDate: DateTime(2026, 9, 20),
              toDate: DateTime(2026, 9, 22),
              reason: 'سفر مع العائلة',
            ),
          );
    }

    testWidgets('a reviewer gets accept and reject on a pending excuse',
        (tester) async {
      await boot(SeededRoles.supervisor);
      await seed();
      await seedExcuse();
      await pump(tester, const ExcusesScreen());
      await tester.pump();

      expect(find.text('علي حسن الشامي'), findsOneWidget);
      expect(find.text('سفر مع العائلة'), findsOneWidget);
      expect(find.text('قبول'), findsOneWidget);
      expect(find.text('رفض'), findsOneWidget);

      await settle(tester);
    });

    testWidgets('a decided excuse is not decided twice', (tester) async {
      await boot(SeededRoles.supervisor);
      await seed();
      await db.into(db.absenceExcusesTable).insert(
            AbsenceExcusesTableCompanion.insert(
              uuid: 'exc-2',
              studentId: 1,
              fromDate: DateTime(2026, 9, 1),
              toDate: DateTime(2026, 9, 2),
              reason: 'مرض',
              status: const Value('approved'),
            ),
          );

      await pump(tester, const ExcusesScreen());
      await tester.pump();

      // «المعلَّقة» هو الافتراضي، فالمبتوتُ فيه لا يظهر أصلاً.
      expect(find.text('لا عذرَ ينتظر المراجعة.'), findsOneWidget);

      await tester.tap(find.text('الكل'));
      await tester.pump();

      expect(find.text('مقبول'), findsOneWidget);
      expect(find.text('قبول'), findsNothing);

      await settle(tester);
    });
  });

  group('the course catalogue', () {
    testWidgets('tabs follow the permissions that open them', (tester) async {
      await boot(SeededRoles.admin);
      await seed();
      await pump(tester, const CatalogScreen());
      await tester.pump();

      expect(find.text('الدورات'), findsOneWidget);
      expect(find.text('أوقات الدوام'), findsOneWidget);
      // الحلقاتُ انتقلت إلى بابها (1.1.0).
      expect(find.text('الحلقات'), findsNothing);
      expect(find.text('دورة 1447'), findsOneWidget);

      await settle(tester);
    });

    testWidgets('a supervisor who only reads the catalogue reaches no tab',
        (tester) async {
      // المشرفُ يرى الدوراتِ والحلقات ولا **يديرها** — `*.manage` ليست له.
      await boot(SeededRoles.supervisor);
      await seed();
      await pump(tester, const CatalogScreen());
      await tester.pump();

      expect(find.text('لا تملك صلاحيةَ تهيئةِ بنية الدورة.'), findsOneWidget);

      await settle(tester);
    });

    testWidgets('a shift reads its weekdays', (tester) async {
      await boot(SeededRoles.admin);
      await seed();
      await pump(tester, const CatalogScreen());
      await tester.pump();

      await tester.tap(find.text('أوقات الدوام'));
      await tester.pumpAndSettle();

      expect(find.textContaining('الاثنين'), findsOneWidget);

      await settle(tester);
    });
  });

  // 🔄 1.1.0: «الحلقات» إدارةٌ للحلقات كما في اللوحة — مقسّمةً حسب الدوام، وما لا يعمل في الدورة في قسمه.
  group('the circles door', () {
    testWidgets('circles are grouped by shift and an idle one has its own section', (tester) async {
      await boot(SeededRoles.admin);
      await seed();
      await db.into(db.circles).insert(
            CirclesCompanion.insert(id: const Value(2), uuid: 'crc-2', instituteId: 1, name: 'حلقة النووي'),
          );
      await pump(tester, const CirclesScreen());
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 50));

      expect(find.text('الدوام الصباحي'), findsOneWidget);
      expect(find.text('حلقة الفرقان'), findsOneWidget);
      expect(find.text('لا تعمل في الدورة الجارية'), findsOneWidget);
      expect(find.text('حلقة النووي'), findsOneWidget);
      expect(find.text('حلقة جديدة'), findsWidgets);

      await settle(tester);
    });

    testWidgets('the circle form is one section with the level from a list', (tester) async {
      await boot(SeededRoles.admin);
      await seed();
      await pump(tester, const CirclesScreen());
      await tester.pump();

      await tester.tap(find.text('حلقة جديدة').first);
      await tester.pumpAndSettle();

      for (final label in ['اسم الحلقة', 'المستوى', 'الدوام في الدورة الجارية', 'حلقة فعّالة']) {
        expect(find.text(label), findsOneWidget, reason: label);
      }

      await tester.tap(find.text('بلا مستوى'));
      await tester.pumpAndSettle();
      expect(find.text('ابتدائي'), findsWidgets);

      await settle(tester);
    });
  });

  group('curricula', () {
    testWidgets('the fixed quran gets no add or delete, but a global badge',
        (tester) async {
      await boot(SeededRoles.admin);
      await seed();

      await db.into(db.curricula).insert(CurriculaCompanion.insert(
            id: const Value(1),
            uuid: 'cur-quran',
            name: 'القرآن الكريم',
            slug: 'quran',
            type: const Value('quran'),
          ));
      await db.into(db.curriculumItems).insert(CurriculumItemsCompanion.insert(
            uuid: 'itm-juz-30',
            curriculumId: 1,
            name: 'جزء عمّ',
            code: 'juz-30',
          ));

      await pump(tester, const CurriculaScreen());
      await tester.pump();

      expect(find.text('القرآن الكريم'), findsOneWidget);
      expect(find.text('عامّ'), findsOneWidget);
      // أجزاءُ القرآن ثابتة، والمنهجُ العامّ لا يُحرَّر وعاؤه — فلا زرَّ لأيّهما.
      expect(find.byTooltip('بند جديد'), findsNothing);
      expect(find.byTooltip('تحرير المنهج'), findsNothing);

      await settle(tester);
    });

    testWidgets('an institute curriculum gets both, and its item count shows',
        (tester) async {
      await boot(SeededRoles.admin);
      await seed();

      await db.into(db.curricula).insert(CurriculaCompanion.insert(
            id: const Value(2),
            uuid: 'cur-mutun',
            name: 'المتون',
            slug: 'mutun',
            type: const Value('mutun'),
            instituteId: const Value(1),
          ));
      await db.into(db.curriculumItems).insert(CurriculumItemsCompanion.insert(
            uuid: 'itm-bayquniyyah',
            curriculumId: 2,
            name: 'البيقونية',
            code: 'bayquniyyah',
            meta: const Value('{"abyat":34}'),
          ));

      await pump(tester, const CurriculaScreen());
      await tester.pump();

      expect(find.byTooltip('بند جديد'), findsOneWidget);
      expect(find.byTooltip('تحرير المنهج'), findsOneWidget);

      await tester.tap(find.text('المتون'));
      await tester.pumpAndSettle();

      expect(find.textContaining('عدد الأبيات: 34'), findsOneWidget);

      await settle(tester);
    });
  });

  // ما كان في لوحة الويب وحدها فصار في برنامج الإدارة.
  group('juz exams', () {
    testWidgets('the manager records an exam for a student of the institute',
        (tester) async {
      await boot(SeededRoles.admin);
      await seed();
      when(() => api.adminExams(null)).thenAnswer(
        (_) async => _response({'data': <dynamic>[], 'pass_mark': 80}),
      );
      when(() => api.storeAdminExam(any())).thenAnswer(
        (_) async => _response({
          'data': {
            'uuid': 'ex-1',
            'student_uuid': 'stu-1',
            'student_name': 'علي حسن الشامي',
            'juz': 30,
            'score': 90,
            'passed': true,
            'examined_on': '2026-10-26',
          },
        }),
      );

      await pump(tester, const ExamsScreen());
      await tester.pumpAndSettle();

      await tester.tap(find.byKey(const ValueKey('new-exam')));
      await tester.pumpAndSettle();

      await tester.tap(find.byKey(const ValueKey('exam-student')));
      await tester.pumpAndSettle();
      // في القائمة اسمُ الطالب وحده، والحلقةُ عنوانٌ فوقه.
      await tester.tap(find.byType(ListTile).first);
      await tester.pumpAndSettle();

      await tester.tap(find.byType(DropdownButtonFormField<int>));
      await tester.pumpAndSettle();
      await tester.tap(find.text('الجزء 3').last);
      await tester.pumpAndSettle();

      await tester.enterText(find.byKey(const ValueKey('exam-score')), '90');
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('save-exam')));
      await tester.pumpAndSettle();

      final body = verify(() => api.storeAdminExam(captureAny())).captured.single as Map<String, dynamic>;
      expect(body['student_uuid'], 'stu-1');
      expect(body['juz'], 3);
      expect(body['score'], 90);

      await settle(tester);
    });

    testWidgets('a supervisor without the exam permission gets no new-exam button',
        (tester) async {
      await boot([
        for (final permission in SeededRoles.supervisor)
          if (permission != 'exams.conduct') permission,
      ]);
      when(() => api.adminExams(null)).thenAnswer(
        (_) async => _response({'data': <dynamic>[], 'pass_mark': 80}),
      );

      await pump(tester, const ExamsScreen());
      await tester.pumpAndSettle();

      expect(find.byKey(const ValueKey('new-exam')), findsNothing);
      expect(find.text('لم يُسبر أحدٌ بعد.'), findsOneWidget);

      await settle(tester);
    });
  });

  group('institute content', () {
    testWidgets(
        'users: a supervisor sees the accounts with no action, an admin acts only on what the server lets him (1.1.0)',
        (tester) async {
      Map<String, dynamic> row(int id, String name, {required bool manage}) => {
            'id': id,
            'name': name,
            'username': 'u$id',
            'is_active': true,
            'can_manage': manage,
            'can_delete': manage,
            'roles': [
              {'role': 'admin', 'label': 'مدير معهد', 'institute': 'معهد النور', 'is_global': false},
            ],
          };

      await boot(SeededRoles.supervisor);
      when(() => api.adminRoles()).thenAnswer(
        (_) async => _response({'assignable': <dynamic>[], 'creatable': <dynamic>[], 'can_manage': false}),
      );
      when(() => api.adminUsers(any(), any(), any(), any())).thenAnswer(
        (_) async => _response({
          'data': [row(1, 'مدير المعهد', manage: false)],
          'meta': {'current_page': 1, 'last_page': 1, 'total': 1},
        }),
      );

      await pump(tester, const UsersScreen());
      await tester.pumpAndSettle();

      expect(find.text('مدير المعهد'), findsOneWidget);
      expect(find.text('حساب جديد'), findsNothing);
      expect(find.byType(RowActionsMenu), findsNothing);

      await settle(tester);
    });

    testWidgets('a teacher is deleted only after the confirmation',
        (tester) async {
      await boot(SeededRoles.admin);
      await seed();
      await db.into(db.teachers).insert(TeachersCompanion.insert(
            uuid: 'tch-1',
            instituteId: 1,
            displayName: 'أحمد المصري',
            phone: const Value('0933000000'),
          ));
      when(() => api.deleteTeacher('tch-1'))
          .thenAnswer((_) async => _response({'deleted': true}));
      when(() => api.syncPull(any(), any(), any())).thenAnswer(
        (_) async => _response({'server_seq': 0, 'changes': <dynamic>[]}),
      );

      await pump(tester, const TeachersScreen());
      await tester.pump();

      expect(find.text('أحمد المصري'), findsOneWidget);
      expect(find.text('مستمر · 0933000000'), findsOneWidget);

      await tester.tap(find.byTooltip('حذف'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('إلغاء'));
      await tester.pumpAndSettle();
      verifyNever(() => api.deleteTeacher(any()));

      await tester.tap(find.byTooltip('حذف'));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'حذف'));
      await tester.pumpAndSettle();
      verify(() => api.deleteTeacher('tch-1')).called(1);

      await settle(tester);
    });

    testWidgets(
        'a teacher opens in one form with every field and custom fields, and no account button',
        (tester) async {
      await boot(SeededRoles.admin);
      await seed();
      await db.into(db.teachers).insert(TeachersCompanion.insert(
            uuid: 'tch-1',
            instituteId: 1,
            displayName: 'أحمد المصري',
          ));
      await db.into(db.customFields).insert(CustomFieldsCompanion.insert(
            uuid: 'cf-1',
            instituteId: 1,
            entity: 'teacher',
            key: 'ijaza',
            label: 'الإجازة',
          ));
      when(() => api.showTeacher('tch-1')).thenAnswer(
        (_) async => _response({
          'data': {
            'uuid': 'tch-1',
            'display_name': 'أحمد المصري',
            'qualification': 'إجازة في القراءات',
            'hired_on': '2024-09-01',
            'status': 'active',
            'can_conduct_exams': true,
            'can_recite_hadith': false,
            'can_recite_mutun': false,
            'custom_fields': {'cf-1': 'حفص'},
          },
        }),
      );
      when(() => api.updateTeacher('tch-1', any())).thenAnswer(
        (_) async => _response({'data': {'uuid': 'tch-1'}}),
      );
      when(() => api.syncPull(any(), any(), any())).thenAnswer(
        (_) async => _response({'server_seq': 0, 'changes': <dynamic>[]}),
      );

      await pump(tester, const TeachersScreen());
      await tester.pump();

      expect(find.byTooltip('إنشاء حساب دخول'), findsNothing);
      expect(find.byTooltip('الصورة'), findsNothing);

      await tester.tap(find.text('أحمد المصري'));
      await tester.pumpAndSettle();

      expect(find.text('الصورة الشخصية'), findsOneWidget);
      expect(find.text('إجازة في القراءات'), findsOneWidget);
      expect(find.text('2024-09-01'), findsOneWidget);
      expect(find.text('حفص'), findsOneWidget);

      await tester.tap(find.widgetWithText(FilledButton, 'حفظ'));
      await tester.pumpAndSettle();

      final body = verify(() => api.updateTeacher('tch-1', captureAny()))
          .captured
          .single as Map<String, dynamic>;
      expect(body['qualification'], 'إجازة في القراءات');
      expect(body['hired_on'], '2024-09-01');
      expect(body['custom_fields'], {'cf-1': 'حفص'});

      await settle(tester);
    });

    testWidgets(
        'institute settings are read from the server and saved whole, points and exam included',
        (tester) async {
      await boot(SeededRoles.admin);
      when(() => api.adminInstitute()).thenAnswer(
        (_) async => _response({
          'data': {
            'name': 'معهد النور',
            'short_name': 'النور',
            'address': 'دمشق',
            'attendance': {'late_grace_minutes': 10},
            'sabr': {'pass_mark': 80},
            'points': {
              'quran_hifz_per_page': 10.0,
              'quran_tilawah_per_page': 5.0,
              'hadith_per_item': 5.0,
              'mutun_per_bayt': 1.0,
              'quran_exam_per_juz': 20.0,
              'attendance': {'present': 2.0, 'late': 1.0, 'excused': 0.0, 'absent': 0.0},
              'grade_multiplier': {'excellent': 100.0, 'very_good': 80.0, 'good': 60.0},
            },
          },
        }),
      );
      when(() => api.updateInstitute(any()))
          .thenAnswer((_) async => _response({'data': <String, dynamic>{}}));

      await pump(tester, const InstituteSettingsScreen());
      await tester.pumpAndSettle();

      expect(find.text('دمشق'), findsOneWidget);
      expect(find.text('سبر الأجزاء'), findsOneWidget);
      expect(find.text('معامل التقدير'), findsOneWidget);

      await tester.enterText(
        find.widgetWithText(TextFormField, 'علامة النجاح · من 100'),
        '70',
      );
      await tester.tap(find.text('حفظ').first);
      await tester.pumpAndSettle();

      final body = verify(() => api.updateInstitute(captureAny()))
          .captured
          .single as Map<String, dynamic>;
      expect(body['sabr'], {'pass_mark': 70});
      expect(body['short_name'], 'النور');
      expect((body['points'] as Map)['grade_multiplier'], {
        'excellent': 100,
        'very_good': 80,
        'good': 60,
      });

      await settle(tester);
    });

    testWidgets(
        'statistics come from the server: the ranking in the chosen order, the donut and the curve',
        (tester) async {
      await boot(SeededRoles.admin);
      when(() => api.adminStats(any())).thenAnswer(
        (invocation) async => _response({
          'data': {
            'from': '2026-10-24',
            'to': '2026-10-30',
            'unit': '%',
            'rows': (invocation.positionalArguments.first as Map)['sort'] == 'asc'
                ? [
                    {'name': 'حلقة الصدّيق', 'value': 40.0},
                    {'name': 'حلقة الفاروق', 'value': 95.5},
                  ]
                : [
                    {'name': 'حلقة الفاروق', 'value': 95.5},
                    {'name': 'حلقة الصدّيق', 'value': 40.0},
                  ],
            'breakdown': {'present': 12, 'absent': 3, 'late': 2, 'excused': 1},
            'trend': [
              {'date': '2026-10-29', 'rate': 80.0, 'sessions': 2},
              {'date': '2026-10-30', 'rate': 0.0, 'sessions': 0},
            ],
          },
        }),
      );

      await pump(tester, const StatsScreen());
      await tester.pumpAndSettle();

      expect(find.text('95.5%'), findsOneWidget);
      expect(find.text('18'), findsOneWidget, reason: 'المجموعُ في وسط الحلقة الدائرية');
      expect(find.text('منحنى الحضور في المدى'), findsOneWidget);
      expect(
        tester.getTopLeft(find.text('حلقة الفاروق')).dy,
        lessThan(tester.getTopLeft(find.text('حلقة الصدّيق')).dy),
      );

      await tester.tap(find.text('الأعلى أولاً'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('الأدنى أولاً').last);
      await tester.pumpAndSettle();

      final query = verify(() => api.adminStats(captureAny())).captured.last as Map;
      expect(query['sort'], 'asc');
      expect(
        tester.getTopLeft(find.text('حلقة الصدّيق')).dy,
        lessThan(tester.getTopLeft(find.text('حلقة الفاروق')).dy),
      );

      await settle(tester);
    });

    testWidgets('announcements read from the server, drafts marked as such',
        (tester) async {
      await boot(SeededRoles.admin);
      when(() => api.adminAnnouncements()).thenAnswer(
        (_) async => _response({
          'data': [
            {
              'uuid': 'ann-1',
              'title': 'عطلة الجمعة',
              'body': 'لا دوام يوم الجمعة القادم.',
              'scope': 'all',
              'scope_ids': <int>[],
              'audience': ['students', 'guardians'],
              'published_at': '2026-10-10T08:00:00+03:00',
              'author': 'المدير',
            },
            {
              'uuid': 'ann-2',
              'title': 'مسابقة الحفظ',
              'body': 'تفاصيل لاحقاً.',
              'scope': 'circle',
              'scope_ids': [1],
              'audience': ['teachers'],
              'published_at': null,
            },
          ],
        }),
      );

      await pump(tester, const AnnouncementsScreen());
      await tester.pumpAndSettle();

      // 🔄 1.1.0 — بطاقةٌ بصورةٍ (أو نقش) بنسبة 16:9، فالثانيةُ تحت حافّة الشاشة: تُعدّ ولو لم تُرَ.
      expect(find.text('عطلة الجمعة'), findsOneWidget);
      expect(find.text('منشور', skipOffstage: false), findsOneWidget);
      expect(find.text('مسودّة', skipOffstage: false), findsOneWidget);
      // الفئاتُ شاراتٌ بالشطف لا سطرُ «إلى:».
      expect(find.widgetWithText(NzTag, 'الطلاب'), findsOneWidget);
      expect(find.widgetWithText(NzTag, 'أولياء الأمور'), findsOneWidget);
      expect(find.textContaining('1 حلقة', skipOffstage: false), findsOneWidget);

      // وتُفتح البطاقةُ في صفحة الإعلان بنصّه كلِّه.
      await tester.tap(find.text('عطلة الجمعة'));
      await tester.pumpAndSettle();
      expect(find.text('الإعلان'), findsOneWidget);
      expect(find.byTooltip('تحرير'), findsOneWidget);

      await settle(tester);
    });

    testWidgets('a global trait is locked for an institute admin, an institute one is editable and draggable',
        (tester) async {
      await boot(SeededRoles.admin);
      await seed();
      await db.into(db.personalTraits).insert(PersonalTraitsCompanion.insert(
            uuid: 'trt-1',
            name: 'مثابر',
            slug: 'persistent',
            polarity: const Value('positive'),
          ));
      await db.into(db.personalTraits).insert(PersonalTraitsCompanion.insert(
            uuid: 'trt-2',
            instituteId: const Value(1),
            name: 'كثير الغياب',
            slug: 'absent',
            polarity: const Value('negative'),
            sortOrder: const Value(1),
          ));

      await pump(tester, const FieldsTraitsScreen());
      await tester.tap(find.text('الصفات الشخصية'));
      await tester.pumpAndSettle();

      expect(find.text('صفة إيجابية · عامّة لكل المعاهد'), findsOneWidget);
      expect(find.text('صفة تحتاج متابعة · خاصّة بالمعهد'), findsOneWidget);
      // مديرُ المعهد يحرّر صفاتِ معهده ويرتّبها، والعامّةُ لمن يكتب العامّة وحده.
      expect(find.byTooltip('إجراءات'), findsOneWidget);
      expect(find.byType(ReorderableDragStartListener), findsOneWidget);

      await settle(tester);
    });
  });

  // ✅ م.11.8b — «الاستيراد والتصدير»: كلُّ بطاقةٍ بصلاحيتها، والإضافةُ لا تبدأ بلا مصنّف.
  group('the institute data screen', () {
    testWidgets('export alone without the import permission, both with it', (tester) async {
      await boot(['institute.export']);
      await pump(tester, const InstituteDataScreen());

      expect(find.byKey(const ValueKey('export-card')), findsOneWidget);
      expect(find.byKey(const ValueKey('import-card')), findsNothing);

      await settle(tester);
      await boot(SeededRoles.admin);
      await pump(tester, const InstituteDataScreen());

      expect(find.byKey(const ValueKey('export-card')), findsOneWidget);
      expect(find.byKey(const ValueKey('import-card')), findsOneWidget);

      await settle(tester);
    });

    testWidgets('checking without a workbook asks for one first', (tester) async {
      await boot(SeededRoles.admin);
      await pump(tester, const InstituteDataScreen());

      await tester.tap(find.byKey(const ValueKey('check-workbook')));
      await tester.pump();

      expect(find.text('اختر المصنّف أولاً.'), findsOneWidget);

      await settle(tester);
    });

    // ✅ م.11.8c — الإغلاقُ بالاسم المكتوب، ثم موعدُ الحذف، ثم الخروج.
    testWidgets('closing sends the typed name, tells the purge date and signs out', (tester) async {
      await boot(SeededRoles.admin);
      when(() => api.closeInstitute(any()))
          .thenAnswer((_) async => _response({'data': {'status': 'archived', 'purge_after': '2026-12-24'}}));
      when(() => api.logout()).thenAnswer((_) async => _response(null));

      await pump(tester, const InstituteDataScreen());
      await tester.ensureVisible(find.byKey(const ValueKey('open-close-institute')));
      await tester.tap(find.byKey(const ValueKey('open-close-institute')));
      await tester.pumpAndSettle();

      final confirm = find.byKey(const ValueKey('confirm-close-institute'));
      expect(tester.widget<FilledButton>(confirm).onPressed, isNull, reason: 'لا يُفتح الزرّ قبل كتابة الاسم');

      await tester.enterText(find.byKey(const ValueKey('close-confirmation')), 'معهد النور');
      await tester.pump();
      await tester.tap(confirm);
      await tester.pumpAndSettle();

      final body = verify(() => api.closeInstitute(captureAny())).captured.single as Map<String, dynamic>;
      expect(body, {'confirmation': 'معهد النور'});
      expect(find.textContaining('2026-12-24'), findsOneWidget);

      await tester.tap(find.text('حسناً'));
      await tester.pumpAndSettle();

      verify(() => api.logout()).called(1);
      expect(dependencies.session.snapshot, isNull);

      await settle(tester);
    });
  });
}
