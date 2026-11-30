import 'package:flutter/widgets.dart';
import 'package:mousqe_core/mousqe_core.dart';

import '../config.dart';
import '../features/admin/di/app_scope.dart' as admin_surface;
import '../features/guardian/di/app_scope.dart' as guardian_surface;
import '../features/student/di/app_scope.dart' as student_surface;
import '../features/teacher/di/app_scope.dart' as teacher_surface;

/// الصفاتُ التي يُطلب لها إذنُ الإشعارات ويُسجَّل توكنُها — من يصله إعلانٌ أو إشعارٌ من الخادم.
const Set<String> _notifiedSurfaces = {Surface.guardian, Surface.student, Surface.teacher};

/// اعتماديات التطبيق الموحَّد، مبنيّةً مرّةً عند الإقلاع.
///
/// **مخزنٌ واحد وعميلٌ واحد وجلسةٌ واحدة** تتقاسمها الأسطحُ الثلاثة، ولكلّ سطحٍ
/// اعتمادياتُه كما كانت في تطبيقه المنفصل — فتبقى شاشاتُه تقرأ `AppScope.of`
/// الخاصَّ به بلا تعديل. والأسطحُ كلُّها تُبنى هنا لأن بناءها رخيص؛ الذي يُشغَّل
/// حسب الدور هو دورةُ مزامنة الأستاذ وحدها ([NuzulApp]).
class NuzulDependencies {
  NuzulDependencies({
    required this.endpoint,
    required this.media,
    required this.session,
    required this.teacher,
    required this.guardian,
    required this.student,
    required this.admin,
  });

  /// الخادمُ الذي يكلّمه هذا التثبيت — يُبدَّل من شاشة البدء ([ServerEndpoint]).
  final ServerEndpoint endpoint;

  /// نسخُ صور الطلاب على الجهاز — صورةٌ رُئيت مرّةً تظهر بعدها والشبكةُ مقطوعة: في تفقّد الأستاذ
  /// وأبناءِ وليّ الأمر وصفحةِ الطالب. والتطبيقُ لا يرفع صوراً؛ الرفعُ من برنامج الإدارة.
  final MediaStore media;

  /// السطحُ العامل فيها: [SessionController.app].
  final SessionController session;

  final teacher_surface.AppDependencies teacher;
  final guardian_surface.AppDependencies guardian;
  final student_surface.AppDependencies student;

  /// 🔄 1.3.0 — صفةُ الإدارة على مخزن الحساب نفسه، بمحرّك مزامنتها ومبدّل معاهدها.
  final admin_surface.AppDependencies admin;

  /// يوقف مزامنةَ الصفتين اللتين تزامنان (الأستاذ والإدارة) — والعاملةُ واحدةٌ منهما على الأكثر.
  void stopSync() {
    teacher.sync.stop();
    admin.sync.stop();
  }

  /// يُغلق مخزنَ الحساب حين يُبدَّل إلى غيره — بعد أن توقّفت مزامنتُه.
  Future<void> close() async {
    stopSync();
    await teacher.db.close();
  }

  static Future<NuzulDependencies> create({
    AppDatabase? database,
    TokenStore? tokens,
    ApiClient? api,
    ServerEndpoint? endpoint,
    PushTokenReader? pushToken,
    DeviceDetailsReader? deviceDetails,
    String baseUrl = AppConfig.baseUrl,
    String? namespace,
  }) async {
    // 🔄 1.2.0 — لكلّ حسابٍ على الجهاز مخزنُه وتوكنُه ([AccountSwitcher])، والأوّلُ (`null`) على
    // ملفّه ومفاتيحه من قبل.
    final db = database ?? AppDatabase.named(AppDatabase.fileFor(namespace));
    final tokenStore = tokens ?? TokenStore(namespace: namespace);

    // ثابتٌ مدى عمر التثبيت: هو مفتاح `sync_devices` لا `user_id`
    // ([API.md §1](../../../../../docs/API.md)).
    final deviceUuid = await tokenStore.deviceUuid();

    // قبل بناء العميل: عنوانُه الأولُ هو ما اختاره صاحبُ الجهاز في المرّة السابقة
    // إن اختار، وإلا عنوانُ البناء.
    final server = endpoint ?? ServerEndpoint(fallbackBaseUrl: baseUrl);
    if (endpoint == null) {
      await server.load();
    }

    // المعهدُ العامل لهذا الحساب — يحمله كلُّ طلبٍ في ترويسة `X-Institute` حين يبدّله مشرفٌ، ويبقى
    // فارغاً لغيره فلا تُرسل الترويسة.
    final activeInstitute = ActiveInstitute();

    final apiClient = api ??
        ApiClient.create(
          tokenStore: tokenStore,
          baseUrl: server.baseUrl,
          baseUrlReader: () => server.baseUrl,
          instituteUuid: () => activeInstitute.uuid,
        );

    // الإشعاراتُ لكل صفةٍ يصلها إعلانٌ: وليُّ الأمر (الغيابُ والأعذار والشارات والإعلانات)، والطالبُ والأستاذ
    // (الإعلانات — `NotifyAnnouncementAudience`، 2026-11-30). والإدارةُ تكتب الإعلانَ فلا يُسأل إذنَها.
    late final SessionController session;
    final readPushToken = pushToken ?? guardian_surface.readPushToken;
    session = SessionController(
      db: db,
      apiClient: apiClient,
      tokenStore: tokenStore,
      deviceUuid: deviceUuid,
      surfaces: Surface.all,
      surfaceRoles: Surface.roles,
      appIdOf: Surface.appId,
      appLabel: AppConfig.label,
      activeInstitute: activeInstitute,
      pushToken: () async => _notifiedSurfaces.contains(session.app) ? readPushToken() : null,
      deviceDetails: deviceDetails,
    );

    // `sync/pull?app=teacher` — المحرّكُ للأستاذ وحده، فاسمُه ثابت.
    final syncEngine = SyncEngine(
      db: db,
      apiClient: apiClient,
      app: Surface.teacher,
      deviceUuid: deviceUuid,
    );
    final circles = CircleRepository(db: db, syncEngine: syncEngine, prayerZone: () => session.snapshot?.institute.prayerZone ?? PrayerZone.damascus);

    final media = MediaStore.inSupportDirectory(urlOf: server.mediaUrl);

    return NuzulDependencies(
      endpoint: server,
      media: media,
      session: session,
      admin: admin_surface.AppDependencies.forAccount(
        db: db,
        tokenStore: tokenStore,
        endpoint: server,
        apiClient: apiClient,
        session: session,
        deviceUuid: deviceUuid,
        mediaStore: media,
      ),
      teacher: teacher_surface.AppDependencies(
        db: db,
        tokenStore: tokenStore,
        endpoint: server,
        apiClient: apiClient,
        syncEngine: syncEngine,
        repository: circles,
        session: session,
        sync: SyncController(
          engine: syncEngine,
          session: session,
          // مسودّةُ الأستاذ تُنظَّف بعد كل دورةٍ تستقرّ — خطافٌ لا يعرفه المحرّك.
          onSettled: () async {
            await circles.clearSettledDrafts();
            await LessonRepository(db: db, syncEngine: syncEngine).clearSettledDrafts();
          },
        ),
      ),
      guardian: guardian_surface.AppDependencies(
        db: db,
        tokenStore: tokenStore,
        endpoint: server,
        apiClient: apiClient,
        repository: GuardianRepository(db: db, apiClient: apiClient),
        session: session,
      ),
      student: student_surface.AppDependencies(
        db: db,
        tokenStore: tokenStore,
        endpoint: server,
        apiClient: apiClient,
        repository: StudentSelfRepository(db: db, apiClient: apiClient),
        session: session,
      ),
    );
  }
}

/// يوصل [NuzulDependencies] إلى ما فوق الأسطح — شاشةُ الدخول وحدها اليوم.
class NuzulScope extends InheritedWidget {
  const NuzulScope({super.key, required this.dependencies, required super.child});

  final NuzulDependencies dependencies;

  static NuzulDependencies of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<NuzulScope>();
    assert(scope != null, 'NuzulScope غير موجود فوق هذه الشاشة.');

    return scope!.dependencies;
  }

  @override
  bool updateShouldNotify(NuzulScope oldWidget) =>
      dependencies != oldWidget.dependencies;
}
