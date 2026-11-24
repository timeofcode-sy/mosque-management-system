import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:nuzuln/src/features/admin/di/app_scope.dart';
import 'package:nuzuln/src/features/admin/screens/dashboard_screen.dart';
import 'package:nuzuln/src/features/admin/screens/institute_plan_screen.dart';
import 'package:nuzuln/src/features/admin/state/institute_switcher.dart';
import 'package:retrofit/retrofit.dart';

import 'support/snapshots.dart';

class _MockApiClient extends Mock implements ApiClient {}

class _MemoryTokenStore implements TokenStore {
  @override
  Future<String?> readToken() async => '12|secret';

  @override
  Future<void> saveToken(String value) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<String> deviceUuid() async => 'device-1';
}

HttpResponse<dynamic> _response(Object? data) =>
    HttpResponse(data, Response(requestOptions: RequestOptions(), data: data));

Map<String, dynamic> _plan({String status = 'active', String? reason}) => {
      'data': {
        'uuid': 'ins-2',
        'name': 'مسجد الرحمن',
        'status': status,
        'status_label': status == 'active' ? 'يعمل' : 'موقوف',
        'suspended_reason': reason,
        'source': 'self_signup',
        'limits': [
          {'key': 'students', 'label': 'الطلاب', 'limit': 1000, 'usage': 42},
          {'key': 'teachers', 'label': 'الأساتذة', 'limit': null, 'usage': 3},
        ],
        'features': [
          {'key': 'library', 'label': 'المكتبة', 'enabled': true},
        ],
        'events': <Map<String, dynamic>>[],
      },
    };

/// ✅ م.11.7 — «حساب المعهد في نزلاً» في التطبيق: يقرأ الخطةَ من الخادم، ويحفظ الحدودَ والميزات، ويوقف بسببٍ ويفعّل.
void main() {
  late AppDatabase db;
  late _MockApiClient api;
  late AppDependencies dependencies;

  setUpAll(() => registerFallbackValue(<String, dynamic>{}));

  setUp(() {
    db = AppDatabase(NativeDatabase.memory());
    api = _MockApiClient();
    final engine = SyncEngine(db: db, apiClient: api, app: 'admin_desktop', deviceUuid: 'device-1');
    final session = SessionController(
      db: db,
      apiClient: api,
      tokenStore: _MemoryTokenStore(),
      deviceUuid: 'device-1',
      app: 'admin_desktop',
      appLabel: 'إدارة المعهد',
      activeInstitute: ActiveInstitute(),
    );
    final sync = SyncController(engine: engine, session: session);

    dependencies = AppDependencies(
      endpoint: ServerEndpoint(fallbackBaseUrl: 'http://test.invalid/api/v1'),
      db: db,
      tokenStore: _MemoryTokenStore(),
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
  });

  tearDown(() => db.close());

  Future<void> pump(WidgetTester tester, [Widget? screen]) async {
    tester.view.physicalSize = const Size(1200, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      AppScope(
        dependencies: dependencies,
        child: MousqeApp(
          theme: MousqeTheme.light(density: NzDensity.desktop),
          home: screen ?? const InstitutePlanScreen(uuid: 'ins-2', name: 'مسجد الرحمن'),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  testWidgets('shows the status, each limit with its usage and the features', (tester) async {
    when(() => api.institutePlan('ins-2')).thenAnswer((_) async => _response(_plan()));

    await pump(tester);

    expect(find.text('يعمل'), findsOneWidget);
    expect(find.text('أنشأه بنفسه'), findsOneWidget);
    expect(find.textContaining('المستعمل الآن: 42'), findsOneWidget);
    expect(find.byKey(const ValueKey('feature-library')), findsOneWidget);
    expect(find.byKey(const ValueKey('suspend')), findsOneWidget);
  });

  testWidgets('saves an empty limit as unlimited and a switched-off feature', (tester) async {
    when(() => api.institutePlan('ins-2')).thenAnswer((_) async => _response(_plan()));
    when(() => api.updateInstitutePlan('ins-2', any())).thenAnswer((_) async => _response(_plan()));

    await pump(tester);
    await tester.enterText(find.byKey(const ValueKey('limit-students')), '');
    await tester.tap(find.byKey(const ValueKey('feature-library')));
    await tester.tap(find.text('حفظ الحدود والميزات'));
    await tester.pumpAndSettle();

    final body = verify(() => api.updateInstitutePlan('ins-2', captureAny())).captured.single as Map<String, dynamic>;
    expect(body['limits'], {'students': null, 'teachers': null});
    expect(body['features'], {'library': false});
  });

  testWidgets('suspending asks for a reason and sends it', (tester) async {
    when(() => api.institutePlan('ins-2')).thenAnswer((_) async => _response(_plan()));
    when(() => api.setInstituteStatus('ins-2', any()))
        .thenAnswer((_) async => _response(_plan(status: 'suspended', reason: 'مراجعة')));

    await pump(tester);
    await tester.tap(find.byKey(const ValueKey('suspend')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField).last, 'مراجعة');
    await tester.tap(find.descendant(of: find.byType(AlertDialog), matching: find.widgetWithText(FilledButton, 'إيقاف')));
    await tester.pumpAndSettle();

    final body = verify(() => api.setInstituteStatus('ins-2', captureAny())).captured.single as Map<String, dynamic>;
    expect(body, {'status': 'suspended', 'reason': 'مراجعة'});
  });

  testWidgets('a suspended institute shows its reason and can be activated', (tester) async {
    when(() => api.institutePlan('ins-2')).thenAnswer((_) async => _response(_plan(status: 'suspended', reason: 'مراجعة')));

    await pump(tester);

    expect(find.text('السبب: مراجعة'), findsOneWidget);
    expect(find.byKey(const ValueKey('activate')), findsOneWidget);
    expect(find.byKey(const ValueKey('suspend')), findsNothing);
  });

  // ✅ م.11.8a — «ابدأ هنا» في رئيسيّة المدير: الخطواتُ من الخادم، ولا شيءَ حين تكتمل أو تغيب الشبكة.
  testWidgets('the onboarding card lists what is left and hides once complete or offline', (tester) async {
    when(() => api.instituteOnboarding()).thenAnswer((_) async => _response({
          'data': {
            'complete': false,
            'steps': [
              {'key': 'course', 'title': 'فعّل دورتك الأولى', 'hint': '', 'done': true},
              {'key': 'students', 'title': 'سجّل طلابك', 'hint': 'أو استوردهم من Excel.', 'done': false},
            ],
          },
        }));

    await pump(tester, const Scaffold(body: OnboardingCard()));

    expect(find.text('ابدأ هنا'), findsOneWidget);
    expect(find.text('1 من 2'), findsOneWidget);
    expect(find.text('أو استوردهم من Excel.'), findsOneWidget);

    when(() => api.instituteOnboarding()).thenAnswer((_) async => _response({'data': {'complete': true, 'steps': []}}));
    await tester.pumpWidget(const SizedBox.shrink());
    await pump(tester, const Scaffold(body: OnboardingCard()));
    expect(find.text('ابدأ هنا'), findsNothing);

    when(() => api.instituteOnboarding()).thenThrow(DioException.connectionError(requestOptions: RequestOptions(), reason: 'offline'));
    await tester.pumpWidget(const SizedBox.shrink());
    await pump(tester, const Scaffold(body: OnboardingCard()));
    expect(find.text('ابدأ هنا'), findsNothing);
  });
}