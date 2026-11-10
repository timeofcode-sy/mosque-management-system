import 'package:dio/dio.dart';
import 'package:drift/drift.dart' show Value;
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:nuzuln/src/features/teacher/di/app_scope.dart';
import 'package:nuzuln/src/features/teacher/screens/announcements_screen.dart';
import 'package:nuzuln/src/features/teacher/screens/attendance_screen.dart';
import 'package:nuzuln/src/features/teacher/screens/circles_screen.dart';
import 'package:nuzuln/src/features/teacher/screens/exams_screen.dart';
import 'package:nuzuln/src/features/teacher/screens/student_profile_screen.dart';
import 'package:nuzuln/src/features/teacher/screens/teacher_shell.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:retrofit/retrofit.dart';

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

/// ما يبقى خاصّاً بتطبيق الأستاذ بعد أن رُفع مستودعُه إلى `mousqe_core` (م.6.4).
///
/// الاستعلاماتُ والكتابةُ تُختبَر هناك مرّةً للسطحين؛ وما يُختبَر هنا **الفرقان
/// اللذان لا يظهران إلا في شاشته**:
///
/// 1. كشفُه حلقاتُه هو — يمرّر `teacher_uuid` من اللقطة، فلا يرى حلقةَ زميله وهي
///    في مخزنه (السحبُ معهدٌ كامل).
/// 2. جلسةٌ أُكملت لا يحرّرها — **لأن لقطته بلا `attendance.amend`** لا لأن
///    الشيفرة تمنعه. وهو الفرقُ الذي صار معاملاً في م.6.4 بدل أن يكون مفروضاً.
void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late AppDependencies dependencies;

  final day = DateTime(2026, 9, 15);

  /// حدُّ الأستاذ اليومي كما يقرّره الخادم — `null` بلا حدّ.
  int? dailyLimit;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();
    dailyLimit = null;
  });

  tearDown(() => db.close());

  Map<String, dynamic> bootstrapBody() => {
    'user': {
      'id': 7,
      'daily_points_limit': dailyLimit,
      'name': 'أحمد بن سعيد',
      'roles': ['teacher'],
      // صلاحياتُ الأستاذ كما تبذرها `RolesAndPermissionsSeeder` — وليس فيها
      // `attendance.amend` ولا `attendance.lock`.
      'permissions': [
        'circles.view',
        'students.view',
        'exams.conduct',
        'attendance.view',
        'attendance.take',
        'sync.pull',
        'sync.push',
      ],
      'teacher_uuid': 'tch-me',
    },
    'institute': {
      'uuid': 'ins-1',
      'name': 'معهد النور',
      'logo_path': null,
      'theme': {
        'primary': '#0F5132',
        'secondary': '#C9A227',
        'surface': '#F7F3EA',
      },
      'attendance': {'late_grace_minutes': 5},
    },
    'course': {'uuid': 'crs-1', 'name': 'دورة 1447'},
    'circles': <Map<String, dynamic>>[],
  };

  Future<void> boot() async {
    final tokens = _MemoryTokenStore();
    final engine = SyncEngine(
      db: db,
      apiClient: api,
      app: 'teacher',
      deviceUuid: 'device-1',
    );
    final session = SessionController(
      db: db,
      apiClient: api,
      tokenStore: tokens,
      deviceUuid: 'device-1',
      app: 'teacher',
      appLabel: 'تطبيق الأستاذ',
    );
    final repository = CircleRepository(db: db, syncEngine: engine);

    when(
      () => api.bootstrap(),
    ).thenAnswer((_) async => _response(bootstrapBody()));

    dependencies = AppDependencies(
      endpoint: ServerEndpoint(fallbackBaseUrl: 'http://test.invalid/api/v1'),
      db: db,
      tokenStore: tokens,
      apiClient: api,
      syncEngine: engine,
      repository: repository,
      session: session,
      sync: SyncController(engine: engine, session: session),
    );

    await session.restore();
  }

  /// حلقتان في نفس المعهد: واحدةٌ لأستاذنا وأخرى لزميله — كلتاهما في مخزنه.
  Future<CircleView> seed({String? sessionStatus}) async {
    await db
        .into(db.institutes)
        .insert(
          InstitutesCompanion.insert(
            id: const Value(1),
            uuid: 'ins-1',
            name: 'معهد النور',
          ),
        );
    await db
        .into(db.courses)
        .insert(
          CoursesCompanion.insert(
            id: const Value(1),
            uuid: 'crs-1',
            instituteId: 1,
            name: 'دورة 1447',
            startsOn: DateTime(2026, 9, 1),
            isCurrent: const Value(true),
          ),
        );
    await db
        .into(db.shifts)
        .insert(
          ShiftsCompanion.insert(
            id: const Value(1),
            uuid: 'shf-1',
            courseId: 1,
            name: 'الدوام الصباحي',
            startsAt: '08:00:00',
            endsAt: '10:00:00',
          ),
        );

    for (final (id, name, teacherId) in [
      (1, 'حلقة الفرقان', 1),
      (2, 'حلقة النهار', 2),
    ]) {
      await db
          .into(db.circles)
          .insert(
            CirclesCompanion.insert(
              id: Value(id),
              uuid: 'crc-$id',
              instituteId: 1,
              name: name,
            ),
          );
      await db
          .into(db.courseCircles)
          .insert(
            CourseCirclesCompanion.insert(
              id: Value(id),
              uuid: 'cc-$id',
              courseId: 1,
              circleId: id,
              shiftId: 1,
            ),
          );
      await db
          .into(db.teachers)
          .insert(
            TeachersCompanion.insert(
              id: Value(teacherId),
              uuid: teacherId == 1 ? 'tch-me' : 'tch-other',
              instituteId: 1,
              displayName: teacherId == 1 ? 'أحمد بن سعيد' : 'خالد بن عمر',
            ),
          );
      await db
          .into(db.courseCircleTeachers)
          .insert(
            CourseCircleTeachersCompanion.insert(
              id: Value(id),
              uuid: 'cct-$id',
              courseCircleId: id,
              teacherId: teacherId,
            ),
          );
    }

    await db
        .into(db.students)
        .insert(
          StudentsCompanion.insert(
            id: const Value(1),
            uuid: 'stu-1',
            instituteId: 1,
            firstName: 'علي',
            fatherName: 'حسن',
            familyName: 'الشامي',
          ),
        );
    await db
        .into(db.enrollments)
        .insert(
          EnrollmentsCompanion.insert(
            id: const Value(1),
            uuid: 'enr-1',
            courseCircleId: 1,
            studentId: 1,
            enrolledOn: Value(DateTime(2026, 9, 1)),
          ),
        );

    if (sessionStatus != null) {
      await db
          .into(db.attendanceSessions)
          .insert(
            AttendanceSessionsCompanion.insert(
              id: const Value(1),
              uuid: 'ses-1',
              courseCircleId: 1,
              sessionDate: day,
              status: Value(sessionStatus),
            ),
          );
    }

    return (await dependencies.repository.loadCircles('tch-me')).single;
  }

  Future<void> pump(WidgetTester tester, Widget home) async {
    await tester.pumpWidget(
      AppScope(
        dependencies: dependencies,
        child: MousqeApp(theme: MousqeTheme.light(), home: home),
      ),
    );
    await tester.pump();
  }

  /// تفكيكُ الشجرة داخل الاختبار ثم تمريرُ الزمن — تدفّقاتُ drift تُبقي مؤقّتَ
  /// إبقاءٍ بعد انصراف آخر مستمع، وإطارُ الاختبار يفحصها قبل `tearDown`.
  Future<void> settle(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 15));
  }

  testWidgets('«حلقاتي» is the teacher\'s own, not the institute\'s',
      (tester) async {
    await boot();
    await seed();
    await pump(tester, const CirclesScreen());
    await tester.pump();

    expect(find.text('حلقة الفرقان'), findsOneWidget);
    // حلقةُ الزميل في مخزنه — السحبُ معهدٌ كامل — ولا تظهر في كشفه.
    expect(find.text('حلقة النهار'), findsNothing);

    await settle(tester);
  });

  testWidgets('a completed session is frozen because the snapshot lacks amend',
      (tester) async {
    await boot();
    final circle = await seed(sessionStatus: 'completed');
    await pump(tester, AttendanceScreen(circle: circle, date: day));

    // الاسمُ والكنية في الكشف: لا يشاركه فيهما أحدٌ في الحلقة.
    expect(find.text('علي الشامي'), findsOneWidget);
    // لا زرَّ حفظٍ ولا إقفال: الجلسةُ مغلقةٌ في وجه من لا يملك `attendance.amend`.
    expect(find.text('حفظ التفقّد'), findsNothing);
    expect(find.text('إقفال'), findsNothing);

    await settle(tester);
  });

  testWidgets('a draft session is his to write', (tester) async {
    await boot();
    final circle = await seed(sessionStatus: 'draft');
    await pump(tester, AttendanceScreen(circle: circle, date: day));

    expect(find.text('حفظ التفقّد'), findsOneWidget);
    expect(find.text('إقفال'), findsOneWidget);

    await settle(tester);
  });

  testWidgets('each student offers present, absent or late, with his doors beside his name', (tester) async {
    await boot();
    final circle = await seed(sessionStatus: 'draft');
    await pump(tester, AttendanceScreen(circle: circle, date: day));

    expect(find.text('حاضر'), findsWidgets);
    expect(find.text('متأخر'), findsWidgets);
    // «غائب بعذر» يصل من عذرٍ قبلته الإدارة ولا يُختار هنا.
    expect(find.text('غائب بعذر'), findsNothing);
    for (final door in ['تسميع', 'نقاط', 'ملاحظة']) {
      expect(find.byTooltip(door), findsOneWidget);
    }
    // ملفُّ الطالب من اسمه لا من زرٍّ رابع (1.0.8)، والأعدادُ أيقوناتٌ بلا كلماتها.
    expect(find.byTooltip('ملف الطالب'), findsNothing);
    expect(find.byType(AttendanceCounts), findsOneWidget);

    // «متأخر» تُظهر دقائقَه سطراً يُنقر للتصحيح اليدوي.
    await tester.tap(find.text('متأخر').last);
    await tester.pump();
    expect(find.textContaining('اضغط'), findsOneWidget);

    await settle(tester);
  });

  testWidgets('late minutes typed by hand show on the roll and go out with the save', (tester) async {
    await boot();
    final circle = await seed(sessionStatus: 'draft');
    await pump(tester, AttendanceScreen(circle: circle, date: day));

    await tester.tap(find.text('متأخر').last);
    await tester.pump();
    await tester.tap(find.textContaining('اضغط'));
    await tester.pumpAndSettle();

    // العبارةُ كاملةٌ لا مقصوصة: سطرٌ ثانٍ إن لم يسعها الأول.
    final field = tester.widget<TextField>(find.byType(TextField)).decoration!;
    expect(field.helperMaxLines, greaterThan(1));

    await tester.enterText(find.byType(TextField), '12');
    await tester.tap(find.text('حفظ'));
    await tester.pumpAndSettle();

    expect(find.textContaining('تأخّر 12 دقيقة'), findsOneWidget);
    expect(find.textContaining('يدوياً'), findsOneWidget);

    await tester.tap(find.text('حفظ التفقّد'));
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 100)));
    await tester.pump();

    // كان الرقمُ يُمحى قبل الحفظ فلا يصل الخادمَ شيء.
    final queued = await tester.runAsync(() => db.select(db.pendingOperations).get());
    expect(queued!.single.payload, contains('"late_minutes":12'));
    expect(find.textContaining('تأخّر 12 دقيقة'), findsOneWidget);

    await settle(tester);
  });

  /// هاتفٌ بعرض 393 وخطٍّ بحجمٍ معيّن — كما في لقطات Redmi Note 14 Pro.
  void phone(WidgetTester tester, double textScale, {double width = 393}) {
    tester.view.physicalSize = Size(width, 873);
    tester.view.devicePixelRatio = 1;
    tester.platformDispatcher.textScaleFactorTestValue = textScale;
    addTearDown(tester.view.reset);
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  }

  Future<void> openPoints(WidgetTester tester) async {
    final circle = await seed(sessionStatus: 'draft');
    await pump(tester, AttendanceScreen(circle: circle, date: day));
    await tester.tap(find.byTooltip('نقاط'));
    await tester.pumpAndSettle();
  }

  Future<String> queuedPayload(WidgetTester tester) async {
    final rows = await tester.runAsync(() => db.select(db.pendingOperations).get());

    return rows!.singleWhere((row) => row.type == 'points.award').payload;
  }

  testWidgets('points are chosen from six visible values, not typed', (tester) async {
    await boot();
    await openPoints(tester);

    for (final value in ['1', '2', '5', '10', '15', '25']) {
      expect(find.text(value), findsOneWidget, reason: value);
    }
    expect(find.text('النقاط'), findsNothing);
    // ولا عدّادَ لمن لا حدَّ عليه.
    expect(find.textContaining('بقي لك'), findsNothing);

    await tester.tap(find.text('10'));
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey('save-points')));
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 100)));
    await tester.pump();

    expect(await queuedPayload(tester), contains('"points":10.0'));
    await settle(tester);
  });

  testWidgets('a deduction is the same values with the minus sign', (tester) async {
    await boot();
    await openPoints(tester);

    await tester.tap(find.text('خصم').first);
    await tester.pump();
    await tester.tap(find.text('5'));
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey('save-points')));
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 100)));
    await tester.pump();

    expect(await queuedPayload(tester), contains('"points":-5.0'));
    await settle(tester);
  });

  testWidgets('the daily limit counts what he gave and disables what no longer fits', (tester) async {
    dailyLimit = 30;
    await boot();

    final given = day.add(const Duration(hours: 1));

    // منحتُه المؤكَّدة، ومنحةُ زميله التي لا تُحسب عليه، وخصمُه الذي لا يُحسب أصلاً.
    for (final (id, by, points) in [(1, 7, 20.0), (2, 8, 25.0), (3, 7, -10.0)]) {
      await db.into(db.studentPoints).insert(
        StudentPointsCompanion.insert(
          id: Value(id),
          uuid: 'pt-$id',
          studentId: 1,
          points: points,
          reason: 'participation',
          awardedBy: Value(by),
          awardedOn: given,
        ),
      );
    }

    await openPoints(tester);

    expect(find.text('بقي لك 10 من 30 نقطة لهذا اليوم.'), findsOneWidget);

    await tester.tap(find.text('25'));
    await tester.pump();
    final save = tester.widget<FilledButton>(find.byKey(const ValueKey('save-points')));
    expect(find.text('25'), findsOneWidget);
    expect(save.onPressed, isNotNull, reason: 'تبقى القيمةُ الأولى 1 مختارة');

    final picker = tester.widget<PointsPicker>(find.byType(PointsPicker));
    expect(picker.value, 1, reason: 'ما لا يسعه الحدُّ لا يُختار');

    // والخصمُ خارج الحدّ.
    await tester.tap(find.text('خصم').first);
    await tester.pump();
    await tester.tap(find.text('25'));
    await tester.pump();
    expect(tester.widget<PointsPicker>(find.byType(PointsPicker)).value, 25);

    await settle(tester);
  });

  testWidgets('a spent limit leaves nothing selected and says so', (tester) async {
    dailyLimit = 20;
    await boot();
    await db.into(db.studentPoints).insert(
      StudentPointsCompanion.insert(
        id: const Value(1),
        uuid: 'pt-1',
        studentId: 1,
        points: 20,
        reason: 'participation',
        awardedBy: const Value(7),
        awardedOn: day,
      ),
    );

    await openPoints(tester);

    expect(find.textContaining('بلغت حدَّك اليومي'), findsOneWidget);
    expect(
      tester.widget<FilledButton>(find.byKey(const ValueKey('save-points'))).onPressed,
      isNull,
    );

    await settle(tester);
  });

  for (final scale in [1.3, 2.0]) {
    testWidgets('at text scale $scale the points screen fits', (tester) async {
      // يُفتح بخطٍّ عاديّ: بالخطّ الكبير تجتمع الأبوابُ في «إجراءات»، وما يُقاس هنا الشاشةُ لا القائمة.
      phone(tester, 1, width: 360);
      dailyLimit = 100;
      await boot();
      await openPoints(tester);

      tester.platformDispatcher.textScaleFactorTestValue = scale;
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      await settle(tester);
    });
  }

  testWidgets('tapping a student name opens his profile', (tester) async {
    await boot();
    final circle = await seed(sessionStatus: 'draft');
    await pump(tester, AttendanceScreen(circle: circle, date: day));

    await tester.tap(find.text('علي الشامي'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));

    expect(find.byType(StudentProfileScreen), findsOneWidget);

    await settle(tester);
  });

  for (final scale in [1.0, 2.0]) {
    testWidgets('at text scale $scale the two actions match and stay on one line', (tester) async {
      phone(tester, scale);
      await boot();
      final circle = await seed(sessionStatus: 'draft');
      await pump(tester, AttendanceScreen(circle: circle, date: day));

      final save = tester.getRect(find.ancestor(of: find.text('حفظ التفقّد'), matching: find.byType(FilledButton)));
      final lock = tester.getRect(find.ancestor(of: find.text('إقفال'), matching: find.byType(OutlinedButton)));

      expect(save.height, lock.height);
      expect(save.width, greaterThan(lock.width));
      // التسميةُ داخل زرّها لا تخرج منه ولا تلتفّ.
      expect(save.contains(tester.getRect(find.text('حفظ التفقّد')).center), isTrue);
      expect(tester.takeException(), isNull);

      await settle(tester);
    });
  }

  testWidgets('the doors stay one tap away, and gather in a menu only when the name would not fit', (tester) async {
    // خطُّ الاختبار (Ahem) يرسم كلَّ حرفٍ مربّعاً كاملاً فيعرض الاسمَ أعرضَ منه على الهاتف:
    // السطرُ الواحد يُختبر على شاشةٍ أعرض (عمودٌ واحد ما دامت دون 720).
    phone(tester, 1, width: 700);
    await boot();
    final circle = await seed(sessionStatus: 'draft');
    await pump(tester, AttendanceScreen(circle: circle, date: day));

    final name = tester.getRect(find.text('علي الشامي'));
    final door = tester.getRect(find.byTooltip('تسميع'));
    // يتّسع السطر: الأبوابُ الأربعة ظاهرةٌ بجانب الاسم، ولا قائمة.
    expect((name.center.dy - door.center.dy).abs(), lessThan(8));
    for (final label in ['نقاط', 'ملاحظة']) {
      expect(find.byTooltip(label), findsOneWidget);
    }
    expect(find.byTooltip('إجراءات'), findsNothing);

    // هاتفٌ بخطٍّ مضاعف: لا يسع الاسمَ والأبوابَ سطرٌ، فتجتمع في «إجراءات».
    tester.view.physicalSize = const Size(393, 873);
    tester.platformDispatcher.textScaleFactorTestValue = 2;
    await tester.pump();

    expect(find.byTooltip('تسميع'), findsNothing);
    expect(find.byTooltip('إجراءات'), findsOneWidget);
    await tester.tap(find.byTooltip('إجراءات'));
    await tester.pump();
    for (final label in ['تسميع', 'نقاط', 'ملاحظة']) {
      expect(find.text(label), findsOneWidget, reason: label);
    }
    expect(tester.takeException(), isNull);

    await settle(tester);
  });

  for (final scale in [1.0, 1.3, 2.0]) {
    testWidgets('at text scale $scale every tab label fits its slot on one line', (tester) async {
      phone(tester, scale);
      await boot();
      await seed();
      await pump(tester, const TeacherShell());

      final bar = find.byType(PhoneNavBar);
      final slot = tester.getSize(bar).width / 5;
      for (final tab in ['الرئيسية', 'سجل الجلسات', 'الاختبارات', 'الإعلانات', 'المزيد']) {
        final label = tester.getRect(find.descendant(of: bar, matching: find.text(tab)));
        expect(label.width, lessThanOrEqualTo(slot), reason: tab);
        // سطرٌ واحد: ارتفاعُ التسمية أقلّ من سطرين بحجم 12 مكبَّراً حتى 1.3.
        expect(label.height, lessThan(2 * 12 * 1.25 * 1.3), reason: tab);
      }
      expect(tester.takeException(), isNull);

      await settle(tester);
    });
  }

  testWidgets('the teacher works from five tabs, exams among them', (tester) async {
    // الشريطُ السفلي للهاتف — من 600px تحلّ محلَّه القائمةُ الجانبية (🔄 1.3.0).
    tester.view.physicalSize = const Size(393, 873);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await boot();
    await seed();
    when(() => api.teacherExams(any())).thenAnswer((_) async => _response({'data': <dynamic>[]}));
    await pump(tester, const TeacherShell());

    for (final tab in ['الرئيسية', 'سجل الجلسات', 'الاختبارات', 'الإعلانات', 'المزيد']) {
      expect(find.text(tab), findsWidgets);
    }

    await tester.tap(find.text('الاختبارات'));
    // قائمةُ الطلاب من drift ثم السجلُّ من الشبكة: إطاراتٌ قليلة حتى يستقرّا.
    for (var i = 0; i < 5; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    expect(find.byType(ExamsScreen), findsOneWidget);
    expect(find.text('أحدثُ ما سُبر في حلقاتك'), findsOneWidget);

    await settle(tester);
  });

  /// 🔄 1.3.0 — على الحاسوب: قائمةٌ جانبية، والحلقاتُ بطاقتان في الصفّ، وما يُفتح يُفتح إلى جانبها.
  for (final size in const [Size(1024, 700), Size(1360, 860)]) {
    testWidgets('on a ${size.width.toInt()}px window the teacher works from a side menu', (tester) async {
      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await boot();
      await seed();
      when(() => api.teacherExams(any())).thenAnswer((_) async => _response({'data': <dynamic>[]}));
      await pump(tester, const TeacherShell());
      for (var i = 0; i < 5; i++) {
        await tester.pump(const Duration(milliseconds: 100));
      }

      final menu = find.byType(SideNav);
      expect(menu, findsOneWidget);
      expect(find.byType(PhoneNavBar), findsNothing);
      for (final tab in ['الرئيسية', 'سجل الجلسات', 'الاختبارات', 'الإعلانات', 'المزيد']) {
        expect(find.descendant(of: menu, matching: find.text(tab)), findsOneWidget);
      }

      await tester.tap(find.descendant(of: menu, matching: find.text('الاختبارات')));
      for (var i = 0; i < 5; i++) {
        await tester.pump(const Duration(milliseconds: 100));
      }
      expect(find.byType(ExamsScreen), findsOneWidget);
      expect(tester.takeException(), isNull);

      await settle(tester);
    });
  }

  Future<void> openExams(WidgetTester tester) async {
    await boot();
    await seed();
    when(() => api.teacherExams(any())).thenAnswer(
      (invocation) async => _response({
        'data': [
          {
            'uuid': 'exam-1',
            'student_uuid': 'stu-1',
            'student_name': 'علي حسن الشامي',
            'juz': 30,
            'score': 90,
            'passed': true,
            'examined_on': '2026-10-26',
          },
        ],
      }),
    );
    await pump(tester, const ExamsScreen());
    for (var i = 0; i < 5; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  Future<void> pickFirstStudent(WidgetTester tester, Key field) async {
    await tester.tap(find.byKey(field));
    await tester.pumpAndSettle();
    // صفُّ «كل الطلاب» أولُها في المرشّح، والنموذجُ بلا صفٍّ كهذا.
    await tester.tap(find.byType(ListTile).last);
    await tester.pumpAndSettle();
  }

  testWidgets('a student narrows the exams, and one tap brings everyone back', (tester) async {
    await openExams(tester);
    expect(find.text('أحدثُ ما سُبر في حلقاتك'), findsOneWidget);
    expect(find.text('كل الطلاب'), findsOneWidget);

    await pickFirstStudent(tester, const ValueKey('exam-student'));
    expect(find.text('أحدثُ ما سُبر في حلقاتك'), findsNothing);
    expect(find.textContaining('اختبارات '), findsOneWidget);
    verify(() => api.teacherExams('stu-1')).called(1);

    await tester.tap(find.byTooltip('كل الطلاب'));
    await tester.pumpAndSettle();
    expect(find.text('أحدثُ ما سُبر في حلقاتك'), findsOneWidget);

    await settle(tester);
  });

  testWidgets('the student list shows names alone, without a circle on every line', (tester) async {
    await openExams(tester);

    await tester.tap(find.byKey(const ValueKey('exam-student')));
    await tester.pumpAndSettle();

    expect(find.byType(ListTile), findsWidgets);
    expect(
      find.descendant(of: find.byType(ListTile), matching: find.textContaining(' · ')),
      findsNothing,
    );
    await tester.tap(find.byType(ListTile).first);
    await tester.pumpAndSettle();

    await settle(tester);
  });

  testWidgets('a new exam opens on the filtered student and saves from its sheet', (tester) async {
    await openExams(tester);
    when(() => api.storeTeacherExam(any())).thenAnswer(
      (_) async => _response({
        'data': {
          'uuid': 'exam-2',
          'student_uuid': 'stu-1',
          'student_name': 'علي حسن الشامي',
          'juz': 3,
          'score': 80,
          'passed': true,
          'examined_on': '2026-10-27',
        },
      }),
    );

    await pickFirstStudent(tester, const ValueKey('exam-student'));
    await tester.tap(find.byKey(const ValueKey('new-exam')));
    await tester.pumpAndSettle();

    await tester.tap(find.byType(DropdownButtonFormField<int>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('الجزء 3').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('exam-score')), '80');
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey('save-exam')));
    await tester.pumpAndSettle();

    final body = verify(() => api.storeTeacherExam(captureAny())).captured.single as Map<String, dynamic>;
    expect(body['student_uuid'], 'stu-1');
    expect(body['juz'], 3);
    expect(body['score'], 80);
    expect(find.byKey(const ValueKey('save-exam')), findsNothing);

    await settle(tester);
  });

  for (final scale in [1.3, 2.0]) {
    testWidgets('at text scale $scale the exams, their sheet and the picker fit', (tester) async {
      phone(tester, scale, width: 360);
      await openExams(tester);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byKey(const ValueKey('new-exam')));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);

      await tester.tap(find.byKey(const ValueKey('exam-form-student')));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);

      await tester.tap(find.byType(ListTile).first);
      await tester.pumpAndSettle();
      await settle(tester);
    });
  }

  /// إعلاناتُ الأستاذ: يقرؤها من `/teacher/announcements` لا من نقطة الطالب، والترشيحُ في الخادم.
  testWidgets('the announcements screen reads the teacher endpoint and badges a circle one', (tester) async {
    await boot();
    when(api.teacherAnnouncements).thenAnswer(
      (_) async => _response({
        'data': [
          {'uuid': 'a1', 'title': 'اجتماع الأساتذة', 'body': 'الخميس.', 'scope': 'all', 'published_at': null},
          {'uuid': 'a2', 'title': 'خطة الحلقة', 'body': 'للأستاذ.', 'scope': 'circle', 'published_at': null},
        ],
      }),
    );

    await pump(tester, const AnnouncementsScreen());
    await tester.pump();
    await tester.pump();

    expect(find.text('اجتماع الأساتذة'), findsOneWidget);
    expect(find.text('خطة الحلقة'), findsOneWidget);
    expect(find.text('لحلقتي'), findsOneWidget);
    verify(() => api.teacherAnnouncements()).called(1);
    verifyNever(() => api.studentAnnouncements());

    await settle(tester);
  }
  );
}
