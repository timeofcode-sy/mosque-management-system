import 'package:dio/dio.dart';
import 'package:drift/native.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mocktail/mocktail.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:nuzuln/src/features/admin/di/app_scope.dart';
import 'package:nuzuln/src/features/admin/state/institute_switcher.dart';
import 'package:retrofit/retrofit.dart';

import 'snapshots.dart';

class MockApiClient extends Mock implements ApiClient {}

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

HttpResponse<dynamic> response(Object? data) =>
    HttpResponse(data, Response(requestOptions: RequestOptions(), data: data));

/// شاشةٌ من قسم الإدارة بعرض هاتف، فوق قاعدةٍ في الذاكرة وخادمٍ مُقلَّد.
class AdminHarness {
  final db = AppDatabase(NativeDatabase.memory());
  final api = MockApiClient();
  late AppDependencies dependencies;

  Future<void> dispose() => db.close();

  Future<void> boot(List<String> permissions) async {
    final tokens = _MemoryTokenStore();
    final engine = SyncEngine(db: db, apiClient: api, app: 'admin_desktop', deviceUuid: 'device-1');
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

    when(api.bootstrap).thenAnswer((_) async => response(bootstrapBody(permissions: permissions)));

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

  Future<void> flush(WidgetTester tester) async {
    for (var frame = 0; frame < 12; frame++) {
      await tester.pump(const Duration(milliseconds: 50));
    }
  }

  Future<void> pump(WidgetTester tester, Widget screen) async {
    tester.view.physicalSize = const Size(420, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      AppScope(
        dependencies: dependencies,
        child: MousqeApp(theme: MousqeTheme.light(), home: screen),
      ),
    );
    await flush(tester);
  }

  /// تفكيكُ الشجرة ثم تمريرُ الزمن: تدفّقاتُ drift تُبقي مؤقّتَ إبقاء.
  Future<void> settle(WidgetTester tester) async {
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump(const Duration(seconds: 15));
  }
}
