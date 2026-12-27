import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:nuzuln/src/app.dart';
import 'package:nuzuln/src/config.dart';
import 'package:nuzuln/src/di/app_scope.dart';
import 'package:nuzuln/src/features/admin/shell/desktop_shell.dart';
import 'package:nuzuln/src/features/guardian/screens/guardian_shell.dart';
import 'package:nuzuln/src/features/student/screens/student_shell.dart';
import 'package:nuzuln/src/screens/account_screen.dart';
import 'package:nuzuln/src/screens/login_screen.dart';
import 'package:retrofit/retrofit.dart';

class _MockApiClient extends Mock implements ApiClient {}

class _MemoryTokenStore implements TokenStore {
  String? token;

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

Map<String, dynamic> _bootstrap(String role) => {
      'user': {
        'name': 'أحمد بن سعيد',
        'roles': [role],
        'permissions': <String>[],
        'teacher_uuid': null,
      },
      'institute': {
        'uuid': 'ins-1',
        'name': 'معهد النور',
        'logo_path': null,
        'theme': {
          'primary': '#7d0a0a',
          'secondary': '#ffbf9b',
          'surface': '#ead196',
        },
        'attendance': {'late_grace_minutes': 7},
      },
      'course': null,
      'circles': <Map<String, dynamic>>[],
    };

void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late _MemoryTokenStore tokens;
  late NuzulDependencies dependencies;
  late int pushTokenReads;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() async {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();
    tokens = _MemoryTokenStore();
    pushTokenReads = 0;
    dependencies = await NuzulDependencies.create(
      endpoint: ServerEndpoint(fallbackBaseUrl: 'http://test.invalid/api/v1'),
      database: db,
      tokens: tokens,
      api: api,
      // Firebase الحقيقية لا تعمل في اختبار وحدة — والعدّ يقيس من يُسأل الإذن.
      pushToken: () async {
        pushTokenReads++;
        return 'fcm-1';
      },
      // قراءةُ المنصّة الحقيقية لا تكتمل في زمن الاختبار المزيَّف.
      deviceDetails: () async => const {'platform': 'android', 'app_version': '1.0.0'},
    );

    when(() => api.registerDevice(any())).thenAnswer(
      (_) async => _response({'device_uuid': 'device-1', 'last_pulled_seq': 0}),
    );
    when(() => api.logout()).thenAnswer((_) async => _response(null));
    // الرئيسيّاتُ تُفتح بلا شبكة: يكفي هنا أيُّ سطحٍ فُتح، لا ما يعرضه.
    when(api.guardianChildren).thenThrow(_offline());
    when(api.studentStanding).thenThrow(_offline());
  });

  tearDown(() => db.close());

  void account(String role) {
    when(() => api.login(any())).thenAnswer(
      (_) async => _response({
        'token': '12|secret',
        'user': {'id': 41, 'name': 'أحمد بن سعيد', 'roles': [role]},
      }),
    );
    when(() => api.bootstrap()).thenAnswer((_) async => _response(_bootstrap(role)));
  }

  Future<void> signIn(WidgetTester tester, String username) async {
    final fields = find.byType(TextFormField);
    await tester.enterText(fields.at(0), username);
    await tester.enterText(fields.at(1), 'secret-pass');
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
  }

  Future<void> launch(WidgetTester tester) async {
    await tester.pumpWidget(NuzulApp(dependencies: dependencies));
    await tester.pumpAndSettle();
    expect(find.byType(LoginScreen), findsOneWidget);
  }

  testWidgets('a guardian account opens the guardian surface and registers for notifications', (tester) async {
    account('guardian');
    await launch(tester);

    await signIn(tester, 'guardian1000');

    expect(find.byType(GuardianShell), findsOneWidget);
    final registration =
        verify(() => api.registerDevice(captureAny())).captured.single
            as Map<String, dynamic>;
    expect(registration['app'], 'guardian');
    expect(registration['fcm_token'], 'fcm-1');
  });

  /// الهاتفُ العائلي: يخرج الأبُ فيدخل الابنُ، ولا يرث شيئاً منه.
  testWidgets('signing out and back in as a student on the same phone swaps the surface', (tester) async {
    account('guardian');
    await launch(tester);
    await signIn(tester, 'guardian1000');
    expect(find.byType(GuardianShell), findsOneWidget);

    await dependencies.session.signOut();
    await tester.pumpAndSettle();
    expect(find.byType(LoginScreen), findsOneWidget);
    expect(await db.readAppState(SessionController.surfaceKey), isNull);

    clearInteractions(api);
    account('student');
    await signIn(tester, 'student1000');

    expect(find.byType(StudentShell), findsOneWidget);
    expect(find.byType(GuardianShell), findsNothing);
    final registration =
        verify(() => api.registerDevice(captureAny())).captured.single
            as Map<String, dynamic>;
    expect(registration['app'], 'student');
    // ✅ 2026-11-30 — والطالبُ يُسأل إذنَ الإشعارات أيضاً: تصله الإعلانات (NotifyAnnouncementAudience).
    expect(registration['fcm_token'], isNotNull);
    expect(pushTokenReads, 2);
  });

  /// 🔄 1.3.0 — كان المشرفُ يُردّ إلى تطبيق الإدارة؛ والإدارةُ الآن صفةٌ في التطبيق الواحد.
  /// انتهاءُ الجلسة يغلق الحوارَ وصفحةَ «حسابي»، وكان إغلاقُهما ثانيةً يُخرج الرئيسيةَ فتسودّ الشاشة.
  testWidgets('deleting the account lands on the sign-in screen', (tester) async {
    account('guardian');
    when(() => api.me()).thenAnswer(
      (_) async => _response({'first_name': 'أحمد', 'last_name': 'سعيد', 'username': 'guardian1000'}),
    );
    when(() => api.deleteOwnAccount(any())).thenAnswer((_) async => _response(null));
    await launch(tester);
    await signIn(tester, 'guardian1000');

    openOwnAccount(tester.element(find.byType(GuardianShell)), dependencies.session);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('delete-account')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('delete-account-password')), 'secret-pass');
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey('confirm-delete-account')));
    await tester.pumpAndSettle();

    expect(find.byType(LoginScreen), findsOneWidget);
    expect(find.byType(AccountScreen), findsNothing);
  });

  testWidgets('a staff account opens the admin surface and registers as the admin app did', (tester) async {
    for (final role in ['supervisor', 'admin', 'super_admin']) {
      account(role);
      when(() => api.institutes()).thenThrow(_offline());
      await launch(tester);

      await signIn(tester, 'staff@nuzuln.com');

      expect(find.byType(DesktopShell), findsOneWidget, reason: role);
      expect(dependencies.session.app, Surface.admin);
      final registration =
          verify(() => api.registerDevice(captureAny())).captured.single as Map<String, dynamic>;
      // قيمةُ تطبيق الإدارة على الهاتف: مؤشّرُ المزامنة وتسميةُ «الأجهزة المزامِنة» كما كانا.
      expect(registration['app'], 'admin_mobile', reason: role);
      expect(registration.containsKey('fcm_token'), isFalse);

      await dependencies.session.signOut();
      await tester.pumpAndSettle();
      clearInteractions(api);
    }
  });

  // ✅ م.11.7 — «أنشئ معهدك مجاناً» يفتح الموقع، ولا معنى له على خادم معهدٍ محلّي.
  testWidgets('the sign-in screen offers to create an institute on the main server only', (tester) async {
    await launch(tester);
    expect(find.byKey(const ValueKey('create-institute')), findsNothing);

    await tester.pumpWidget(const SizedBox.shrink());
    dependencies = await NuzulDependencies.create(
      endpoint: ServerEndpoint(fallbackBaseUrl: ServerEndpoint.primaryBaseUrl),
      database: db,
      tokens: tokens,
      api: api,
      pushToken: () async => 'fcm-1',
      deviceDetails: () async => const {'platform': 'android', 'app_version': '1.0.0'},
    );
    await launch(tester);

    expect(find.byKey(const ValueKey('create-institute')), findsOneWidget);
    expect(find.text('ليس لمعهدك حسابٌ بعد؟ أنشئه مجاناً'), findsOneWidget);
  });

  testWidgets('an account with no role the app serves is turned away', (tester) async {
    account('applicant');
    await launch(tester);

    await signIn(tester, 'someone');

    expect(find.byType(LoginScreen), findsOneWidget);
    expect(find.textContaining('لا يحمل صفةً'), findsOneWidget);
    expect(tokens.token, isNull);
  });

  testWidgets('a teacher who is also a supervisor is asked which one to sign in as', (tester) async {
    when(() => api.login(any())).thenAnswer(
      (_) async => _response({
        'token': '12|secret',
        'user': {'id': 41, 'name': 'أحمد بن سعيد', 'roles': ['teacher', 'supervisor']},
      }),
    );
    when(() => api.bootstrap()).thenAnswer((_) async => _response(_bootstrap('supervisor')));
    when(() => api.institutes()).thenThrow(_offline());
    await launch(tester);

    final fields = find.byType(TextFormField);
    await tester.enterText(fields.at(0), 'teacher1000');
    await tester.enterText(fields.at(1), 'secret-pass');
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 300));

    expect(find.text('الدخول بصفة'), findsOneWidget);
    expect(find.text('الإدارة'), findsOneWidget);
    expect(find.text('الأستاذ'), findsOneWidget);

    await tester.tap(find.text('الإدارة'));
    await tester.pumpAndSettle();
    expect(find.byType(DesktopShell), findsOneWidget);

    // الخروجُ يوقف دورةَ المزامنة فلا يبقى مؤقّتُها بعد الاختبار.
    await dependencies.session.signOut();
    await tester.pumpAndSettle();
  });
}
