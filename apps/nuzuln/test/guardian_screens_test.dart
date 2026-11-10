import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:nuzuln/src/features/guardian/di/app_scope.dart';
import 'package:nuzuln/src/features/guardian/screens/announcements_screen.dart';
import 'package:nuzuln/src/features/guardian/screens/child_views.dart';
import 'package:nuzuln/src/features/guardian/screens/children_screen.dart';
import 'package:nuzuln/src/features/guardian/screens/excuses_screen.dart';
import 'package:nuzuln/src/features/guardian/screens/guardian_shell.dart';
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

DioException _offline() => DioException.connectionError(
      requestOptions: RequestOptions(),
      reason: 'no route to host',
    );

Map<String, dynamic> _children() => {
      'data': [
        {
          'uuid': 'std-1',
          'registration_no': '1042',
          'full_name': 'محمد بن خالد',
          'photo_path': null,
          'status': 'active',
        },
      ],
    };

/// طالبٌ مواظب: يومان تفقُّدٍ بحضورٍ كامل، وبينهما وبعدهما أيامٌ بلا جلسة.
Map<String, dynamic> _attendance() => {
      'summary': {
        'present': 2,
        'absent': 0,
        'late': 0,
        'excused': 0,
        'total': 2,
        'rate': 100,
      },
      'trend': [
        {'date': '2026-09-07', 'rate': 100, 'sessions': 1},
        {'date': '2026-09-08', 'rate': null, 'sessions': 0},
        {'date': '2026-09-09', 'rate': 100, 'sessions': 1},
      ],
      'recent': [
        {
          'uuid': 'att-1',
          'student_uuid': 'std-1',
          'student_name': 'محمد بن خالد',
          'status': 'present',
          'late_minutes': null,
          'note': null,
          // تصحيحٌ رجعي: كُتب في العاشر عن جلسة التاسع.
          'recorded_at': '2026-09-10T09:00:00.000000Z',
          'session_date': '2026-09-09',
        },
      ],
    };

/// طالبٌ كلُّ سجلّاته أعذار — لا مقامَ له، فلا نسبةَ له.
Map<String, dynamic> _allExcused() => {
      'summary': {
        'present': 0,
        'absent': 0,
        'late': 0,
        'excused': 3,
        'total': 3,
        'rate': null,
      },
      'trend': <Map<String, dynamic>>[],
      'recent': <Map<String, dynamic>>[],
    };

Widget _wrap(AppDependencies dependencies, Widget home) => AppScope(
      dependencies: dependencies,
      child: MousqeApp(theme: MousqeTheme.light(), home: home),
    );

void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late AppDependencies dependencies;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() async {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();
    dependencies = await AppDependencies.create(
      endpoint: ServerEndpoint(fallbackBaseUrl: 'http://test.invalid/api/v1'),
      database: db,
      tokens: _MemoryTokenStore(),
      api: api,
      // ✅ م.7.4: قارئُ التوكن يُزيَّف صراحةً ولا يُترك للافتراضي.
      //
      // الافتراضيُّ `readPushToken` يلمس Firebase الحقيقية، ولا يُستدعى إلا في
      // `signIn` — فهذه الاختباراتُ تمرّ بدونه اليوم **مصادفةً**. واختبارٌ يُضاف
      // غداً ويستدعي الدخولَ كان سيصطدم بقناةِ منصّةٍ لا تعمل في اختبار وحدة،
      // فيفشل لسببٍ لا علاقة له بما يقيسه.
      pushToken: () async => null,
    );
  });

  tearDown(() => db.close());

  testWidgets('the first screen lists the children of this account', (tester) async {
    when(api.guardianChildren).thenAnswer((_) async => _response(_children()));

    await tester.pumpWidget(_wrap(dependencies, const ChildrenScreen()));
    await tester.pumpAndSettle();

    expect(find.text('محمد بن خالد'), findsOneWidget);
    expect(find.text('رقم المعرف 1042'), findsOneWidget);
  });

  testWidgets('a child with an overdue library book carries a warning on the card', (tester) async {
    final child = (_children()['data'] as List).first as Map<String, dynamic>;
    final children = {
      'data': [
        {...child, 'overdue_books': 1},
      ],
    };
    when(api.guardianChildren).thenAnswer((_) async => _response(children));

    await tester.pumpWidget(_wrap(dependencies, const ChildrenScreen()));
    await tester.pumpAndSettle();

    expect(find.text('معه كتابٌ من المكتبة تأخّر عن موعد إرجاعه'), findsOneWidget);
  });

  testWidgets('no warning while nothing is overdue', (tester) async {
    when(api.guardianChildren).thenAnswer((_) async => _response(_children()));

    await tester.pumpWidget(_wrap(dependencies, const ChildrenScreen()));
    await tester.pumpAndSettle();

    expect(find.textContaining('تأخّر عن موعد'), findsNothing);
  });

  testWidgets('a guardian with no children is told so, not shown a blank screen', (tester) async {
    when(api.guardianChildren).thenAnswer((_) async => _response({'data': []}));

    await tester.pumpWidget(_wrap(dependencies, const ChildrenScreen()));
    await tester.pumpAndSettle();

    expect(find.textContaining('لا أبناءَ مسجَّلون'), findsOneWidget);
  });

  /// 🔑 القاعدةُ الأولى: بيانٌ قديم يجب أن يُعلَن قِدَمُه.
  testWidgets('a snapshot served offline announces that it is stale', (tester) async {
    when(api.guardianChildren).thenAnswer((_) async => _response(_children()));

    await tester.pumpWidget(_wrap(dependencies, const ChildrenScreen()));
    await tester.pumpAndSettle();
    expect(find.textContaining('لا اتصال'), findsNothing);

    when(api.guardianChildren).thenThrow(_offline());

    // مفتاحٌ جديد ⇒ حالةٌ جديدة ⇒ قراءةٌ ثانية: هو ما يماثل فتحَ الشاشة من جديد.
    // وبلا مفتاحٍ يُعاد استخدام العنصر نفسِه فلا يُستدعى `initState` أصلاً.
    await tester.pumpWidget(
      _wrap(dependencies, const ChildrenScreen(key: ValueKey('reopened'))),
    );
    await tester.pumpAndSettle();

    expect(find.text('محمد بن خالد'), findsOneWidget);
    expect(find.textContaining('لا اتصال'), findsOneWidget);
    expect(find.textContaining('آخر تحديث'), findsOneWidget);
  });

  testWidgets('an outage with nothing saved shows the reason and a retry', (tester) async {
    when(api.guardianChildren).thenThrow(_offline());

    await tester.pumpWidget(_wrap(dependencies, const ChildrenScreen()));
    await tester.pumpAndSettle();

    expect(find.textContaining('لا اتصال بالخادم'), findsOneWidget);
    expect(find.text('إعادة المحاولة'), findsOneWidget);
  });

  /// 🔑 القاعدةُ الثالثة على السطح الذي يقرؤه المستخدم.
  testWidgets('a rate that was never measured is shown as a dash, not a zero', (tester) async {
    when(() => api.guardianChildAttendance('std-1'))
        .thenAnswer((_) async => _response(_allExcused()));

    await tester.pumpWidget(_wrap(
      dependencies,
      const Scaffold(body: ChildAttendanceView(childUuid: 'std-1')),
    ));
    await tester.pumpAndSettle();

    expect(find.text('—'), findsWidgets);
    expect(find.text('0.0%'), findsNothing);
    expect(find.text('٠%'), findsNothing);
  });

  /// 🔴 الحاجبُ الذي فتح المرحلة: السجلُّ يُعرض بيوم الجلسة لا بيوم كتابته.
  testWidgets('an attendance row is dated by its session, not by when it was written', (tester) async {
    when(() => api.guardianChildAttendance('std-1'))
        .thenAnswer((_) async => _response(_attendance()));

    await tester.pumpWidget(_wrap(
      dependencies,
      const Scaffold(body: ChildAttendanceView(childUuid: 'std-1')),
    ));
    await tester.pumpAndSettle();

    // 2026-09-09 أربعاء، و2026-09-10 (يومُ الكتابة) خميس.
    expect(find.textContaining('الأربعاء'), findsOneWidget);
    expect(find.textContaining('الخميس'), findsNothing);
  });

  /// 🔑 القاعدةُ الثانية: إذنٌ «قيد المراجعة» ليس إذناً.
  testWidgets('a pending excuse says plainly that it is not an approval yet', (tester) async {
    when(api.guardianExcuses).thenAnswer(
      (_) async => _response({
        'data': [
          {
            'uuid': 'exc-1',
            'student_uuid': 'std-1',
            'student_name': 'محمد بن خالد',
            'from_date': '2026-09-12',
            'to_date': '2026-09-13',
            'reason': 'سفر عائلي',
            'status': 'pending',
            'status_label': 'قيد المراجعة',
            'reviewed_at': null,
            'review_note': null,
            'submitted_at': '2026-09-10T19:44:00.000000Z',
          },
        ],
      }),
    );

    await tester.pumpWidget(_wrap(dependencies, const ExcusesScreen()));
    await tester.pumpAndSettle();

    expect(find.text('قيد المراجعة'), findsOneWidget);
    expect(find.textContaining('لا يُحتسب غائباً بعذر قبل القبول'), findsOneWidget);
  });

  testWidgets('a rejected excuse carries the reason the staff gave', (tester) async {
    when(api.guardianExcuses).thenAnswer(
      (_) async => _response({
        'data': [
          {
            'uuid': 'exc-1',
            'student_uuid': 'std-1',
            'student_name': 'محمد بن خالد',
            'from_date': '2026-09-12',
            'to_date': '2026-09-13',
            'reason': 'سفر عائلي',
            'status': 'rejected',
            'status_label': 'مرفوض',
            'reviewed_at': '2026-09-11T07:10:00.000000Z',
            'review_note': 'الدورة في أيامها الأخيرة.',
            'submitted_at': '2026-09-10T19:44:00.000000Z',
          },
        ],
      }),
    );

    await tester.pumpWidget(_wrap(dependencies, const ExcusesScreen()));
    await tester.pumpAndSettle();

    expect(find.text('مرفوض'), findsOneWidget);
    expect(find.text('الدورة في أيامها الأخيرة.'), findsOneWidget);
  });

  testWidgets('guardian announcements: the circle one carries the "my child" badge', (tester) async {
    when(api.guardianAnnouncements).thenAnswer(
      (_) async => _response({
        'data': [
          {'uuid': 'a1', 'title': 'اجتماع الأولياء', 'body': 'السبت بعد العصر.', 'scope': 'all', 'published_at': null},
          {'uuid': 'a2', 'title': 'رحلة الحلقة', 'body': 'يوم الجمعة.', 'scope': 'circle', 'published_at': null},
        ],
      }),
    );

    await tester.pumpWidget(_wrap(dependencies, const AnnouncementsScreen()));
    await tester.pumpAndSettle();

    expect(find.text('اجتماع الأولياء'), findsOneWidget);
    expect(find.text('رحلة الحلقة'), findsOneWidget);
    // الشارةُ على إعلان حلقة الابن وحده.
    expect(find.text('لحلقة ابني'), findsOneWidget);
    verifyNever(() => api.studentAnnouncements());
  });

  testWidgets('guardian with no announcements is told so', (tester) async {
    when(api.guardianAnnouncements).thenAnswer((_) async => _response({'data': <dynamic>[]}));

    await tester.pumpWidget(_wrap(dependencies, const AnnouncementsScreen()));
    await tester.pumpAndSettle();

    expect(find.textContaining('لا إعلاناتٍ بعد'), findsOneWidget);
  });

  group('the bottom-bar shell', () {
    // الشريطُ السفلي للهاتف — من 600px تحلّ محلَّه القائمةُ الجانبية (🔄 1.3.0).
    void phone(WidgetTester tester) {
      tester.view.physicalSize = const Size(393, 873);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
    }

    testWidgets('a child card opens its memorization tab: the juz bar, then the recitation log', (tester) async {
      when(api.guardianChildren).thenAnswer((_) async => _response(_children()));
      when(() => api.guardianChildProgress('std-1')).thenAnswer((_) async => _response({'data': <String, dynamic>{}}));
      when(() => api.guardianChildRecitations('std-1')).thenAnswer(
        (_) async => _response({
          'data': [
            {
              'uuid': 'log-1',
              'date': '2026-10-12',
              'type': 'hifz',
              'type_label': 'حفظ',
              'grade': 'excellent',
              'grade_label': 'ممتاز',
              'from_surah_name': 'الملك',
              'from_ayah': 1,
              'to_surah_name': 'الملك',
              'to_ayah': 15,
              'lines': 12,
              'points': 5,
              'notes': null,
            },
          ],
        }),
      );

      await tester.pumpWidget(_wrap(dependencies, const GuardianShell()));
      await tester.pumpAndSettle();

      expect(find.text('محمد بن خالد'), findsOneWidget);

      await tester.tap(find.widgetWithText(OutlinedButton, 'الحفظ'));
      await tester.pumpAndSettle();

      expect(find.text('سجلّ التسميع'), findsOneWidget);
      expect(find.text('الملك 1 – 15'), findsOneWidget);
      expect(find.text('ممتاز'), findsOneWidget);
      // ولا نسبةَ مئوية لكل جزء تحت الشريط بعد اليوم.
      expect(find.byType(LinearProgressIndicator), findsNothing);
    });

    /// 🔄 1.3.0 — على الحاسوب: قائمةٌ جانبية لا شريطٌ سفلي، والمحتوى في عمودٍ مقروء.
    for (final size in const [Size(1024, 700), Size(1360, 860)]) {
      testWidgets('on a ${size.width.toInt()}px window a side menu replaces the bottom bar', (tester) async {
        tester.view.physicalSize = size;
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        when(api.guardianChildren).thenAnswer((_) async => _response(_children()));

        await tester.pumpWidget(_wrap(dependencies, const GuardianShell()));
        await tester.pumpAndSettle();

        expect(find.byType(SideNav), findsOneWidget);
        expect(find.byType(PhoneNavBar), findsNothing);
        expect(find.text('محمد بن خالد'), findsOneWidget);
        expect(tester.getSize(find.byType(ReadableWidth)).width, lessThanOrEqualTo(size.width - SideNav.railWidth));

        // بابٌ من القائمة الجانبية، ثم «المزيد» من أسفلها.
        await tester.tap(find.descendant(of: find.byType(SideNav), matching: find.text('المزيد')));
        await tester.pumpAndSettle();
        expect(find.text('تسجيل الخروج'), findsOneWidget);
        expect(tester.takeException(), isNull);
      });
    }

    testWidgets('back from a tab returns to the home tab instead of leaving the app', (tester) async {
      phone(tester);
      when(api.guardianChildren).thenAnswer((_) async => _response(_children()));

      await tester.pumpWidget(_wrap(dependencies, const GuardianShell()));
      await tester.pumpAndSettle();
      await tester.tap(find.text('المزيد'));
      await tester.pumpAndSettle();
      expect(find.text('المظهر'), findsOneWidget);

      // 🔄 1.2.1 — الرجوعُ من لسانٍ غير الأول يعود إلى الرئيسية.
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();

      expect(find.text('محمد بن خالد'), findsOneWidget);
      expect(find.text('المظهر'), findsNothing);
    });

    testWidgets('signing out from "more" asks first, and cancelling keeps the session', (tester) async {
      phone(tester);
      when(api.guardianChildren).thenAnswer((_) async => _response(_children()));
      when(api.logout).thenAnswer((_) async => _response(null));

      await tester.pumpWidget(_wrap(dependencies, const GuardianShell()));
      await tester.pumpAndSettle();

      await tester.tap(find.text('المزيد'));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(find.text('تسجيل الخروج'), 200);
      await tester.tap(find.text('تسجيل الخروج'));
      await tester.pumpAndSettle();

      expect(find.textContaining('هل تريد تسجيل الخروج'), findsOneWidget);

      await tester.tap(find.text('إلغاء'));
      await tester.pumpAndSettle();
      verifyNever(api.logout);

      await tester.tap(find.text('تسجيل الخروج'));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'خروج'));
      await tester.pumpAndSettle();
      verify(api.logout).called(1);
    });
  });
}
