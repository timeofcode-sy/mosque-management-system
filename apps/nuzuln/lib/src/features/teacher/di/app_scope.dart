import 'package:flutter/widgets.dart';
import 'package:mousqe_core/mousqe_core.dart';

import '../../../config.dart';

/// اعتماديات التطبيق، مبنيّةً مرّةً عند الإقلاع.
///
/// بلا حزمة حقن اعتماديات: الرسمُ البياني هنا ستة كائنات تُبنى بترتيبٍ واحد
/// ممكن، و`InheritedWidget` يوصلها إلى الشجرة بلا طبقةٍ ثالثة تُتعلَّم.
///
/// 🔄 في تطبيق «نزلاً» الموحَّد يبنيها `NuzulDependencies` من المخزن والعميل
/// والجلسة المشتركة؛ و[create] باقٍ لاختبارات هذا السطح وحده.
class AppDependencies {
  AppDependencies({
    required this.db,
    required this.tokenStore,
    required this.endpoint,
    required this.apiClient,
    required this.syncEngine,
    required this.repository,
    required this.session,
    required this.sync,
  });

  final AppDatabase db;
  final TokenStore tokenStore;

  /// الخادمُ الذي يكلّمه هذا التثبيت — يُبدَّل من شاشة البدء ([ServerEndpoint]).
  final ServerEndpoint endpoint;
  final ApiClient apiClient;
  final SyncEngine syncEngine;
  final CircleRepository repository;
  final SessionController session;
  final SyncController sync;

  /// ✅ م.12.4 — الدروسُ الجماعية للأستاذ المأذون له: قراءةٌ وتسجيلٌ أوف-لاين.
  LessonRepository get lessons => LessonRepository(db: db, syncEngine: syncEngine);

  static Future<AppDependencies> create({
    AppDatabase? database,
    TokenStore? tokens,
    String baseUrl = AppConfig.baseUrl,
  }) async {
    final db = database ?? AppDatabase();
    final tokenStore = tokens ?? TokenStore();

    // قبل بناء العميل: عنوانُه الأولُ هو ما اختاره صاحبُ الجهاز في المرّة السابقة
    // إن اختار، وإلا عنوانُ البناء.
    final endpoint = ServerEndpoint(fallbackBaseUrl: baseUrl);
    await endpoint.load();

    // ثابتٌ مدى عمر التثبيت: هو مفتاح `sync_devices` لا `user_id`، فللمستخدم أن
    // يعمل من هاتفه وحاسوب الحلقة بمؤشّرين ([API.md §1](../../../../../../../docs/API.md)).
    final deviceUuid = await tokenStore.deviceUuid();

    final apiClient = ApiClient.create(
      tokenStore: tokenStore,
      baseUrl: endpoint.baseUrl,
      baseUrlReader: () => endpoint.baseUrl,
    );
    final syncEngine = SyncEngine(
      db: db,
      apiClient: apiClient,
      app: Surface.teacher,
      deviceUuid: deviceUuid,
    );

    late final SessionController session;
    final repository = CircleRepository(db: db, syncEngine: syncEngine, prayerZone: () => session.snapshot?.institute.prayerZone ?? PrayerZone.damascus);
    session = SessionController(
      db: db,
      apiClient: apiClient,
      tokenStore: tokenStore,
      deviceUuid: deviceUuid,
      app: Surface.teacher,
      appLabel: AppConfig.label,
    );

    return AppDependencies(
      db: db,
      tokenStore: tokenStore,
      endpoint: endpoint,
      apiClient: apiClient,
      syncEngine: syncEngine,
      repository: repository,
      session: session,
      sync: SyncController(
        engine: syncEngine,
        session: session,
        // مسودّةُ الأستاذ تُنظَّف بعد كل دورةٍ تستقرّ — خطافٌ لا يعرفه المحرّك.
        onSettled: () async {
          await repository.clearSettledDrafts();
          await LessonRepository(db: db, syncEngine: syncEngine).clearSettledDrafts();
        },
      ),
    );
  }
}

class AppScope extends InheritedWidget {
  const AppScope({super.key, required this.dependencies, required super.child});

  final AppDependencies dependencies;

  static AppDependencies of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();
    assert(scope != null, 'AppScope غير موجود فوق هذه الشاشة.');

    return scope!.dependencies;
  }

  @override
  bool updateShouldNotify(AppScope oldWidget) =>
      dependencies != oldWidget.dependencies;
}
