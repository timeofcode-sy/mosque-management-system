import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import 'api_exception.dart';
import 'server_endpoint.dart';
import 'token_store.dart';

part 'api_client.g.dart';

/// ترويسةُ مبدّل المعاهد — نظير `App\Support\ApiScope::HEADER`.
///
/// الخادمُ بلا جلسة، فالمعهدُ العامل يُحمَل في كل طلب لا يُثبَّت مرّةً عنده: جهازان
/// لنفس الحساب يعملان في معهدين في آنٍ واحد بلا أن يزيح أحدُهما الآخر
/// ([API.md §4](../../../../../docs/API.md)).
const String instituteHeader = 'X-Institute';

/// يقرأ uuid المعهد العامل لحظةَ الطلب — دالّةٌ لا قيمةٌ ثابتة، فمبدّلُ المعاهد
/// يبدّل وجهةَ الطلبات التالية بلا إعادةِ بناء العميل ومعترضاته.
typedef InstituteUuidReader = String? Function();

/// يحقن التوكن من [TokenStore] في كل طلب، ويترجم استجابات الخطأ إلى
/// [ApiException] مصنَّفة — [API.md §5](../../../../docs/API.md).
class _AuthInterceptor extends Interceptor {
  _AuthInterceptor(this._tokenStore, this._instituteUuid, this._baseUrl);

  final TokenStore _tokenStore;
  final InstituteUuidReader? _instituteUuid;
  final BaseUrlReader? _baseUrl;

  @override
  Future<void> onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    // العنوانُ يُقرأ هنا لا عند بناء العميل: اختيارُ الخادم من شاشة البدء يتبدّل
    // والعميلُ قائم، وما بناه Retrofit في الخيارات هو عنوانُ البناء لا الحالي.
    final baseUrl = _baseUrl?.call();
    if (baseUrl != null && baseUrl.isNotEmpty) {
      options.baseUrl = baseUrl;
    }

    final token = await _tokenStore.readToken();
    if (token != null) {
      options.headers['Authorization'] = 'Bearer $token';
    }

    // تُحذف الترويسةُ ولا تُرسَل فارغة: ترويسةٌ فارغة تعني «معهدٌ لم يُعثر عليه»
    // فيردّ الخادمُ 403، بينما غيابُها يعني «معهدي الأصلي» وهو المقصود.
    final instituteUuid = _instituteUuid?.call();
    if (instituteUuid != null && instituteUuid.isNotEmpty) {
      options.headers[instituteHeader] = instituteUuid;
    }

    handler.next(options);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) {
    final response = err.response;
    if (response == null) {
      handler.next(err);
      return;
    }

    final body = response.data;
    final message = body is Map ? body['message'] as String? : null;
    final code = body is Map ? body['code'] as String? : null;

    switch (response.statusCode) {
      case 401:
        handler.next(_wrap(err, const UnauthenticatedException()));
      case 403:
        handler.next(_wrap(err, forbiddenFrom(code: code, message: message)));
      case 404:
        handler.next(_wrap(err, ForbiddenException(message ?? 'Not found')));
      case 422:
        final rawErrors = body is Map ? body['errors'] as Map<String, dynamic>? : null;
        final errors = <String, List<String>>{
          if (rawErrors != null)
            for (final entry in rawErrors.entries) entry.key: List<String>.from(entry.value as List),
        };
        handler.next(_wrap(err, ValidationException(message ?? 'Validation failed', errors)));
      default:
        handler.next(_wrap(err, UnknownApiException(message ?? err.message ?? 'Unknown error')));
    }
  }

  DioException _wrap(DioException original, ApiException exception) {
    return original.copyWith(error: exception);
  }
}

/// ما بلغه من الأجوبة يُفكّ ترميزه خارج خيط الواجهة؛ ودونه كلفةُ المعزل أكبرُ من كلفة الفكّ.
const _backgroundDecodeBytes = 32 * 1024;

/// عميل REST على `/api/v1` — نقاط 5.2 الكافية لنطاق تطبيق الأستاذ في 5.3،
/// وسطحُ إدارة الديسكتوب مضافاً في م.6.2
/// ([mousqe_core plan §2.3](../../../../.claude/plans/reactive-sauteeing-island.md)).
@RestApi()
abstract class ApiClient {
  factory ApiClient(Dio dio, {String baseUrl}) = _ApiClient;

  factory ApiClient.create({
    required TokenStore tokenStore,
    required String baseUrl,
    Dio? dio,
    InstituteUuidReader? instituteUuid,
    BaseUrlReader? baseUrlReader,
  }) {
    final client = dio ?? Dio();
    client.options.baseUrl = baseUrl;
    // بلا مهلة يعلق طلبٌ على شبكةٍ ضعيفة إلى الأبد، فتبقى الدورةُ «جارية» وتتوقف المزامنة حتى إعادة التشغيل.
    client.options.connectTimeout ??= const Duration(seconds: 15);
    client.options.sendTimeout ??= const Duration(seconds: 60);
    client.options.receiveTimeout ??= const Duration(seconds: 60);
    // صفحةُ السحب خمسمئةُ صفٍّ بحمولاتها: فكُّ ترميزها على خيط الواجهة يوقفها مع كل صفحة، فما كبُر يُفكّ في معزلٍ جانبي.
    client.transformer = FusedTransformer(contentLengthIsolateThreshold: _backgroundDecodeBytes);
    client.interceptors.add(
      _AuthInterceptor(tokenStore, instituteUuid, baseUrlReader),
    );
    return ApiClient(client, baseUrl: baseUrl);
  }

  @POST('/auth/login')
  Future<HttpResponse<dynamic>> login(@Body() Map<String, dynamic> body);

  @POST('/auth/logout')
  Future<HttpResponse<dynamic>> logout();

  @GET('/auth/me')
  Future<HttpResponse<dynamic>> me();

  @POST('/devices/register')
  Future<HttpResponse<dynamic>> registerDevice(@Body() Map<String, dynamic> body);

  @GET('/bootstrap')
  Future<HttpResponse<dynamic>> bootstrap();

  @GET('/sync/pull')
  Future<HttpResponse<dynamic>> syncPull(
    @Query('since') int since,
    @Query('app') String app,
    @Query('device_uuid') String? deviceUuid,
  );

  @POST('/sync/push')
  Future<HttpResponse<dynamic>> syncPush(@Body() Map<String, dynamic> body);

  /// 🔄 1.5.0 — صورةُ جدولٍ من جداول الكشف يطابق بها الجهازُ ما عنده ([SyncEngine.reconcile]).
  @GET('/sync/snapshot')
  Future<HttpResponse<dynamic>> syncSnapshot(@Query('table') String table);

  @GET('/institutes')
  Future<HttpResponse<dynamic>> institutes();

  @GET('/sync/conflicts')
  Future<HttpResponse<dynamic>> syncConflicts(@Query('status') String status);

  @POST('/sync/conflicts/{uuid}/resolve')
  Future<HttpResponse<dynamic>> resolveSyncConflict(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  // ── سطحُ الإدارة ✅ م.6.2 — [API.md §3.10] ───────────────────────────────────
  // كلُّها REST مباشر لا أنواعَ عملياتٍ في الطابور: حسابٌ ودورٌ وكلمةُ مرور، وبنيةُ
  // دورةٍ تُهيَّأ مرّةً في الفصل — كتاباتٌ متّصلةٌ بطبعها ([PHASE-6-STAGES.MD §3.1]).
  // وما يُكتب في المسجد بلا شبكة (تسجيلُ طالب، والتسجيلُ في حلقة، والنقل، ومراجعةُ
  // الأعذار) يمرّ بـ[SyncEngine.enqueue] لا هنا.

  /// 🔄 1.1.0 — المعهدُ العامل بإعداداته كلّها، لتحريرها متّصلاً على آخر ما حُفظ.
  @GET('/admin/institute')
  Future<HttpResponse<dynamic>> adminInstitute();

  @PUT('/admin/institute')
  Future<HttpResponse<dynamic>> updateInstitute(@Body() Map<String, dynamic> body);

  @POST('/admin/institutes')
  Future<HttpResponse<dynamic>> createInstitute(@Body() Map<String, dynamic> body);

  // ── الصور — multipart، يرسلها [SyncEngine] بعد الدفعة لا الشاشات ([SYNC-PROTOCOL.md §3.4]) ──
  // و`upload_uuid` اسمُ الملفّ على الخادم: إعادةُ الرفع بعد استجابةٍ ضائعة لا تُنشئ ملفّاً ثانياً.

  @POST('/admin/institute/logo')
  @MultiPart()
  Future<HttpResponse<dynamic>> uploadInstituteLogo(
    @Part(name: 'image') MultipartFile image,
    @Part(name: 'upload_uuid') String uploadUuid,
  );

  @DELETE('/admin/institute/logo')
  Future<HttpResponse<dynamic>> deleteInstituteLogo();

  @POST('/admin/students/{uuid}/photo')
  @MultiPart()
  Future<HttpResponse<dynamic>> uploadStudentPhoto(
    @Path('uuid') String uuid,
    @Part(name: 'image') MultipartFile image,
    @Part(name: 'upload_uuid') String uploadUuid,
  );

  @DELETE('/admin/students/{uuid}/photo')
  Future<HttpResponse<dynamic>> deleteStudentPhoto(@Path('uuid') String uuid);

  /// 🔄 1.1.0 — صورةُ الإعلان، تُرفع بعد حفظه مباشرةً (الإعلاناتُ متّصلة لا تمرّ بالطابور).
  @POST('/admin/announcements/{uuid}/image')
  @MultiPart()
  Future<HttpResponse<dynamic>> uploadAnnouncementImage(
    @Path('uuid') String uuid,
    @Part(name: 'image') MultipartFile image,
  );

  @DELETE('/admin/announcements/{uuid}/image')
  Future<HttpResponse<dynamic>> deleteAnnouncementImage(@Path('uuid') String uuid);

  @POST('/admin/teachers/{uuid}/photo')
  @MultiPart()
  Future<HttpResponse<dynamic>> uploadTeacherPhoto(
    @Path('uuid') String uuid,
    @Part(name: 'image') MultipartFile image,
    @Part(name: 'upload_uuid') String uploadUuid,
  );

  @DELETE('/admin/teachers/{uuid}/photo')
  Future<HttpResponse<dynamic>> deleteTeacherPhoto(@Path('uuid') String uuid);

  @PUT('/admin/institutes/{uuid}')
  Future<HttpResponse<dynamic>> updateInstituteByUuid(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  /// ✅ م.11.8a — «ابدأ هنا» للمدير.
  @GET('/admin/institute/onboarding')
  Future<HttpResponse<dynamic>> instituteOnboarding();

  /// ✅ م.11.8b — مصنّفُ المعهد العامل: النموذجُ الفارغ (`institute.import`)، والتصدير (`institute.export`)،
  /// والإضافةُ منه — `dry_run` يتحقّق ويعدّ بلا كتابة.
  @GET('/admin/institute/workbook/template')
  @DioResponseType(ResponseType.bytes)
  Future<HttpResponse<List<int>>> instituteWorkbookTemplate();

  @GET('/admin/institute/workbook/export')
  @DioResponseType(ResponseType.bytes)
  Future<HttpResponse<List<int>>> exportInstituteWorkbook();

  @POST('/admin/institute/workbook/import')
  @MultiPart()
  Future<HttpResponse<dynamic>> importInstituteWorkbook(
    @Part(name: 'file') MultipartFile file,
    @Part(name: 'dry_run') String dryRun,
  );

  /// ✅ م.11.8c — المديرُ يغلق المعهدَ العامل بكتابة اسمه (`institute.close`): يُؤرشف، ويُحذف بعد المهلة.
  @POST('/admin/institute/close')
  Future<HttpResponse<dynamic>> closeInstitute(@Body() Map<String, dynamic> body);

  /// ✅ م.11.7 — «حساب المعهد في نزلاً»: الحالةُ والحدودُ والميزات، للفريق وحده (`institutes.manage`).
  @GET('/admin/institutes/{uuid}/plan')
  Future<HttpResponse<dynamic>> institutePlan(@Path('uuid') String uuid);

  @PUT('/admin/institutes/{uuid}/plan')
  Future<HttpResponse<dynamic>> updateInstitutePlan(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @PUT('/admin/institutes/{uuid}/status')
  Future<HttpResponse<dynamic>> setInstituteStatus(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @GET('/admin/roles')
  Future<HttpResponse<dynamic>> adminRoles();

  @GET('/admin/users')
  Future<HttpResponse<dynamic>> adminUsers(
    @Query('q') String? search,
    @Query('role') String? role,
    @Query('scope') String? scope, [
    @Query('page') int? page,
  ]);

  @PUT('/admin/users/{id}')
  Future<HttpResponse<dynamic>> updateUser(
    @Path('id') int id,
    @Body() Map<String, dynamic> body,
  );

  /// 🔄 1.1.0 — حذفُ حسابٍ إداري يديره صاحبُ الجلسة.
  @DELETE('/admin/users/{id}')
  Future<HttpResponse<dynamic>> deleteUser(@Path('id') int id);

  @POST('/admin/users')
  Future<HttpResponse<dynamic>> inviteUser(@Body() Map<String, dynamic> body);

  @POST('/admin/users/{id}/roles')
  Future<HttpResponse<dynamic>> assignUserRole(
    @Path('id') int id,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/users/{id}/roles')
  Future<HttpResponse<dynamic>> revokeUserRole(
    @Path('id') int id,
    @Body() Map<String, dynamic> body,
  );

  @POST('/admin/users/{id}/password')
  Future<HttpResponse<dynamic>> resetUserPassword(
    @Path('id') int id,
    @Body() Map<String, dynamic> body,
  );

  @POST('/admin/users/{id}/activation')
  Future<HttpResponse<dynamic>> setUserActivation(
    @Path('id') int id,
    @Body() Map<String, dynamic> body,
  );

  /// 🔄 1.1.0 — التقريرُ المخصّص من محرّك اللوحة (`ReportQuery`): entity · type · range · from · to · sort ·
  /// group · shift_uuid · course_circle_uuid.
  @GET('/admin/reports')
  Future<HttpResponse<dynamic>> adminReport(@Queries() Map<String, dynamic> criteria);

  /// 🔄 1.1.0 — الإحصائيات: entity · metric · range · from · to · sort.
  @GET('/admin/stats')
  Future<HttpResponse<dynamic>> adminStats(@Queries() Map<String, dynamic> criteria);

  /// 🔄 1.1.0 — كلمةٌ لكلّ من لا كلمةَ له في المعهد العامل.
  @POST('/admin/credentials/issue-missing')
  Future<HttpResponse<dynamic>> issueMissingPasswords();

  @GET('/admin/credentials')
  Future<HttpResponse<dynamic>> adminCredentials(
    @Query('role') String? role,
    @Query('q') String? search, [
    @Query('page') int? page,
    @Query('course_circle_uuid') String? courseCircleUuid,
  ]);

  @POST('/admin/courses')
  Future<HttpResponse<dynamic>> createCourse(@Body() Map<String, dynamic> body);

  @PUT('/admin/courses/{uuid}')
  Future<HttpResponse<dynamic>> updateCourse(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @POST('/admin/courses/{uuid}/activate')
  Future<HttpResponse<dynamic>> activateCourse(@Path('uuid') String uuid);

  @POST('/admin/shifts')
  Future<HttpResponse<dynamic>> createShift(@Body() Map<String, dynamic> body);

  @PUT('/admin/shifts/{uuid}')
  Future<HttpResponse<dynamic>> updateShift(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @POST('/admin/circles')
  Future<HttpResponse<dynamic>> createCircle(@Body() Map<String, dynamic> body);

  @PUT('/admin/circles/{uuid}')
  Future<HttpResponse<dynamic>> updateCircle(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  /// حذفُ الحلقة — وحلقةٌ فيها طلابٌ مسجَّلون تُرفض بـ422 ورسالتِها.
  @DELETE('/admin/circles/{uuid}')
  Future<HttpResponse<dynamic>> deleteCircle(@Path('uuid') String uuid);

  @POST('/admin/circles/{uuid}/run')
  Future<HttpResponse<dynamic>> runCircleInCourse(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  /// تعديلُ تشغيل الحلقة في دورتها: الدوامُ والقاعةُ والطاقةُ الاستيعابية.
  @PUT('/admin/circles/{uuid}/run')
  Future<HttpResponse<dynamic>> updateCircleRun(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  // ── المناهجُ وبنودُها ✅ م.6.5 — الفجوةُ المسمّاة منذ م.6.2 ────────────────
  // نفسُ حجج بنية الدورة: بنيةٌ يُبنى عليها لا حدثٌ يُسجَّل، فسجلُّ محفوظات
  // الطالب يُعلَّق على بنودها. ولا `GET` لها — تصل في `sync/pull`.

  @POST('/admin/curricula')
  Future<HttpResponse<dynamic>> createCurriculum(@Body() Map<String, dynamic> body);

  @PUT('/admin/curricula/{uuid}')
  Future<HttpResponse<dynamic>> updateCurriculum(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @POST('/admin/curricula/{uuid}/items')
  Future<HttpResponse<dynamic>> createCurriculumItem(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @PUT('/admin/curriculum-items/{uuid}')
  Future<HttpResponse<dynamic>> updateCurriculumItem(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/curriculum-items/{uuid}')
  Future<HttpResponse<dynamic>> deleteCurriculumItem(@Path('uuid') String uuid);

  @GET('/teacher/circles')
  Future<HttpResponse<dynamic>> teacherCircles();

  @GET('/teacher/sessions/{date}')
  Future<HttpResponse<dynamic>> teacherSession(
    @Path('date') String date,
    @Query('course_circle_uuid') String courseCircleUuid,
  );

  // ── نقاطُ ولي الأمر ✅ م.7.2 — [API.md §3.6] ─────────────────────────────────
  // **وهي كلُّ مصادر تطبيقه**: لا `syncPull` ولا `syncPush` في تطبيق ولي الأمر
  // إطلاقاً. التيّارُ يبثّ معهداً كاملاً لكل الأدوار، وذاك على جهاز الأب تسريبٌ
  // لا حِمل — ولا يحتاجه لأنه لا يكتب في الطابور أصلاً
  // ([CHECKPOINT-PHASE-7.1.MD §2](../../../../../docs/checkpoints/CHECKPOINT-PHASE-7.1.MD)).

  @GET('/guardian/children')
  Future<HttpResponse<dynamic>> guardianChildren();

  @GET('/guardian/children/{uuid}/attendance')
  Future<HttpResponse<dynamic>> guardianChildAttendance(@Path('uuid') String uuid);

  @GET('/guardian/children/{uuid}/progress')
  Future<HttpResponse<dynamic>> guardianChildProgress(@Path('uuid') String uuid);

  /// الجانبُ السلوكي لابنٍ بعينه — ملاحظاتُ التفقّد والصفاتُ ونقاطُ السلوك.
  @GET('/guardian/children/{uuid}/behavior')
  Future<HttpResponse<dynamic>> guardianChildBehavior(@Path('uuid') String uuid);

  @GET('/guardian/excuses')
  Future<HttpResponse<dynamic>> guardianExcuses();

  @POST('/guardian/excuses')
  Future<HttpResponse<dynamic>> submitGuardianExcuse(@Body() Map<String, dynamic> body);

  // ── نقاطُ الطالب ✅ م.8.1 — [API.md §3.7] ────────────────────────────────────
  // **وهي كلُّ مصادر تطبيقه**، كوليّ الأمر: لا `syncPull` ولا `syncPush`.
  // **ولا مُعرِّفَ في أي مسار**: النطاقُ من الحساب لا من الطلب، فلا يستطيع
  // الطالبُ طلبَ بيانات غيره ولو حاول ([API.md §4]).
  //
  // 🔑 و`standing` تُحسب في الخادم عمداً — لو حُسبت على الجهاز لَاستقبل صفوفَ
  // حضورِ كلِّ زملائه ليستخرج رقماً واحداً
  // ([PHASE-8-STAGES.MD §1.1](../../../../../docs/phases/PHASE-8-STAGES.MD)).

  @GET('/student/me/attendance')
  Future<HttpResponse<dynamic>> studentAttendance();

  @GET('/student/me/progress')
  Future<HttpResponse<dynamic>> studentProgress();

  @GET('/student/me/standing')
  Future<HttpResponse<dynamic>> studentStanding();

  @GET('/student/me/behavior')
  Future<HttpResponse<dynamic>> studentBehavior();

  @GET('/student/me/points')
  Future<HttpResponse<dynamic>> studentPoints();

  @GET('/student/me/announcements')
  Future<HttpResponse<dynamic>> studentAnnouncements();

  // ── م.10.4 — الشاراتُ والمكتبة للطالب ووليّ أمره ──────────────────────────────

  @GET('/student/me/badges')
  Future<HttpResponse<dynamic>> studentBadges();

  @GET('/student/me/library')
  Future<HttpResponse<dynamic>> studentLibrary();

  @GET('/student/me/library/catalog')
  Future<HttpResponse<dynamic>> studentLibraryCatalog(
    @Query('shelf') String? shelf,
    @Query('q') String? query,
    @Query('page') int? page,
  );

  @GET('/student/me/library/leaderboard')
  Future<HttpResponse<dynamic>> studentLibraryLeaderboard(@Query('period') String? period);

  @GET('/guardian/children/{uuid}/badges')
  Future<HttpResponse<dynamic>> guardianChildBadges(@Path('uuid') String uuid);

  @GET('/guardian/children/{uuid}/library')
  Future<HttpResponse<dynamic>> guardianChildLibrary(@Path('uuid') String uuid);

  // ── م.10.4 — الشاراتُ والمكتبة في برنامج الإدارة (REST مباشر) ───────────────

  @GET('/admin/badges')
  Future<HttpResponse<dynamic>> adminBadges();

  @POST('/admin/badges')
  Future<HttpResponse<dynamic>> createBadge(@Body() Map<String, dynamic> body);

  @PUT('/admin/badges/{uuid}')
  Future<HttpResponse<dynamic>> updateBadge(@Path('uuid') String uuid, @Body() Map<String, dynamic> body);

  @DELETE('/admin/badges/{uuid}')
  Future<HttpResponse<dynamic>> deleteBadge(@Path('uuid') String uuid);

  /// سجلُّ منح شارةٍ واحدة، الأحدثُ أوّلاً.
  @GET('/admin/badges/awards')
  Future<HttpResponse<dynamic>> badgeAwards(@Query('badge') String badgeUuid, @Query('per_page') int perPage);

  @GET('/admin/badges/honour-wall')
  Future<HttpResponse<dynamic>> adminHonourWall();

  @GET('/admin/students/{uuid}/badges')
  Future<HttpResponse<dynamic>> adminStudentBadges(@Path('uuid') String uuid);

  /// `{badge_uuid, uuid?, note?, awarded_on?}`.
  @POST('/admin/students/{uuid}/badges')
  Future<HttpResponse<dynamic>> awardStudentBadge(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/student-badges/{uuid}')
  Future<HttpResponse<dynamic>> revokeStudentBadge(@Path('uuid') String uuid);

  @GET('/admin/library')
  Future<HttpResponse<dynamic>> libraryOverview();

  /// ما تحت أبواب البوّابة: أرقامُ الشهر، وما يُستحقّ، وآخرُ ما أُرجع، والأكثرُ قراءة، والأوائل.
  @GET('/admin/library/hub')
  Future<HttpResponse<dynamic>> libraryHub();

  /// قرّاءٌ باسمهم أو رقمهم لخطوة الإعارة الأولى — حرفان فأكثر.
  @GET('/admin/library/students')
  Future<HttpResponse<dynamic>> libraryStudents(@Query('q') String query);

  /// `{library: {...}, badges?: {...}}` — لمدير المعهد.
  @PUT('/admin/library/settings')
  Future<HttpResponse<dynamic>> updateLibrarySettings(@Body() Map<String, dynamic> body);

  // ── ✅ م.12.4 — الدروسُ الجماعية: إدارتُها عبر REST، وسجلُّ الطالب ووليّ أمره ───────────────

  @GET('/admin/lessons')
  Future<HttpResponse<dynamic>> lessonsOverview();

  @PUT('/admin/lessons/settings')
  Future<HttpResponse<dynamic>> updateLessonSettings(@Body() Map<String, dynamic> body);

  @POST('/admin/lessons/categories')
  Future<HttpResponse<dynamic>> storeLessonCategory(@Body() Map<String, dynamic> body);

  @PUT('/admin/lessons/categories/{uuid}')
  Future<HttpResponse<dynamic>> updateLessonCategory(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/lessons/categories/{uuid}')
  Future<HttpResponse<dynamic>> deleteLessonCategory(@Path('uuid') String uuid);

  @POST('/admin/lessons')
  Future<HttpResponse<dynamic>> storeLesson(@Body() Map<String, dynamic> body);

  @PUT('/admin/lessons/{uuid}')
  Future<HttpResponse<dynamic>> updateLesson(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/lessons/{uuid}')
  Future<HttpResponse<dynamic>> deleteLesson(@Path('uuid') String uuid);

  @GET('/student/me/lessons')
  Future<HttpResponse<dynamic>> studentLessons();

  @GET('/guardian/children/{uuid}/lessons')
  Future<HttpResponse<dynamic>> guardianChildLessons(@Path('uuid') String uuid);

  @POST('/admin/library/shelves')
  Future<HttpResponse<dynamic>> storeLibraryShelf(@Body() Map<String, dynamic> body);

  @PUT('/admin/library/shelves/{uuid}')
  Future<HttpResponse<dynamic>> updateLibraryShelf(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/library/shelves/{uuid}')
  Future<HttpResponse<dynamic>> deleteLibraryShelf(@Path('uuid') String uuid);

  @GET('/admin/library/books')
  Future<HttpResponse<dynamic>> libraryBooks(
    @Query('q') String? query,
    @Query('shelf') String? shelf,
    @Query('status') String? status,
    @Query('page') int? page,
    @Query('loanable') int? loanable,
    @Query('sort') String? sort,
    @Query('per_page') int? perPage,
  );

  /// نسخةُ ملف المكتبة القديم (JSON) أو فهرسٌ CSV.
  @POST('/admin/library/import')
  @MultiPart()
  Future<HttpResponse<dynamic>> importLibrary(@Part(name: 'file') MultipartFile file);

  @GET('/admin/library/export')
  @DioResponseType(ResponseType.bytes)
  Future<HttpResponse<List<int>>> exportLibrary();


  @POST('/admin/library/books')
  Future<HttpResponse<dynamic>> storeLibraryBook(@Body() Map<String, dynamic> body);

  @PUT('/admin/library/books/{uuid}')
  Future<HttpResponse<dynamic>> updateLibraryBook(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/library/books/{uuid}')
  Future<HttpResponse<dynamic>> deleteLibraryBook(@Path('uuid') String uuid);

  /// غلافُ الكتاب — يُرفع بعد حفظه مباشرةً (المكتبةُ متّصلة لا تمرّ بالطابور).
  @POST('/admin/library/books/{uuid}/cover')
  @MultiPart()
  Future<HttpResponse<dynamic>> uploadLibraryCover(
    @Path('uuid') String uuid,
    @Part(name: 'image') MultipartFile image,
  );

  @DELETE('/admin/library/books/{uuid}/cover')
  Future<HttpResponse<dynamic>> deleteLibraryCover(@Path('uuid') String uuid);

  @GET('/admin/library/loans')
  Future<HttpResponse<dynamic>> libraryLoans(
    @Query('status') String? status,
    @Query('q') String? query,
    @Query('student') String? studentUuid,
    @Query('page') int? page,
  );

  /// نقاطُ كلّ مستوى إنجاز لهذه الإعارة، في موعدها وبعده.
  @GET('/admin/library/loans/{uuid}/preview')
  Future<HttpResponse<dynamic>> libraryLoanPreview(@Path('uuid') String uuid);

  /// تصحيحُ تقييمٍ أخطأ فيه أمينُ المكتبة — `{level, on_time?, notes?}`.
  @PUT('/admin/library/loans/{uuid}')
  Future<HttpResponse<dynamic>> correctLibraryLoan(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  /// إلغاءُ إعارةٍ سُجّلت خطأً: تسقط نقاطُها.
  @DELETE('/admin/library/loans/{uuid}')
  Future<HttpResponse<dynamic>> deleteLibraryLoan(@Path('uuid') String uuid);

  @GET('/admin/library/challenges')
  Future<HttpResponse<dynamic>> libraryChallenges();

  @POST('/admin/library/challenges')
  Future<HttpResponse<dynamic>> storeLibraryChallenge(@Body() Map<String, dynamic> body);

  @PUT('/admin/library/challenges/{uuid}')
  Future<HttpResponse<dynamic>> updateLibraryChallenge(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/library/challenges/{uuid}')
  Future<HttpResponse<dynamic>> deleteLibraryChallenge(@Path('uuid') String uuid);

  /// `{book_uuid, student_uuid, days?}`.
  @POST('/admin/library/loans')
  Future<HttpResponse<dynamic>> lendLibraryBook(@Body() Map<String, dynamic> body);

  /// `{level, on_time?, notes?}`.
  @POST('/admin/library/loans/{uuid}/return')
  Future<HttpResponse<dynamic>> returnLibraryLoan(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @GET('/admin/library/leaderboard')
  Future<HttpResponse<dynamic>> libraryLeaderboard(@Query('period') String? period);

  @GET('/admin/library/readers/{uuid}')
  Future<HttpResponse<dynamic>> libraryReader(@Path('uuid') String uuid);

  /// إعلاناتُ المعهد وحلقاتِ أبنائه الموجَّهة إلى أولياء الأمور — والترشيحُ في الخادم.
  @GET('/guardian/announcements')
  Future<HttpResponse<dynamic>> guardianAnnouncements();

  /// إعلاناتُ المعهد وحلقاتِه الموجَّهة إلى الأساتذة — والترشيحُ في الخادم.
  @GET('/teacher/announcements')
  Future<HttpResponse<dynamic>> teacherAnnouncements();

  /// سجلُّ السبر: أحدثُ ما سُبر في حلقات الأستاذ، أو سجلُّ طالبٍ بعينه.
  @GET('/teacher/exams')
  Future<HttpResponse<dynamic>> teacherExams(@Query('student_uuid') String? studentUuid);

  /// يسجّل سبرَ جزء: `{student_uuid, juz, score, examined_on?, notes?}`.
  @POST('/teacher/exams')
  Future<HttpResponse<dynamic>> storeTeacherExam(@Body() Map<String, dynamic> body);

  // ---------------------------------------------------------------- سجلُّ التسميع

  /// تسميعاتُ الطالب الأخيرة — تحت شريط الأجزاء في «حفظي».
  @GET('/student/me/recitations')
  Future<HttpResponse<dynamic>> studentRecitations();

  /// تسميعاتُ ابنٍ بعينه — تحت شريط الأجزاء في لسان «الحفظ».
  @GET('/guardian/children/{uuid}/recitations')
  Future<HttpResponse<dynamic>> guardianChildRecitations(@Path('uuid') String uuid);

  // ---------------------------------------------------------------- سجلُّ السبر

  /// اختباراتُ الطالب — تحت سجلّ التسميع في «حفظي».
  @GET('/student/me/exams')
  Future<HttpResponse<dynamic>> studentExams();

  /// اختباراتُ ابنٍ بعينه — تحت سجلّ التسميع في لسان «الحفظ».
  @GET('/guardian/children/{uuid}/exams')
  Future<HttpResponse<dynamic>> guardianChildExams(@Path('uuid') String uuid);

  /// سجلُّ سبر المعهد لبرنامج الإدارة: أحدثُ ما سُبر، أو سجلُّ طالبٍ بعينه.
  @GET('/admin/exams')
  Future<HttpResponse<dynamic>> adminExams(@Query('student_uuid') String? studentUuid);

  /// سبرُ جزءٍ من برنامج الإدارة لأيّ طالبٍ في المعهد: `{student_uuid, juz, score, examined_on?, notes?}`.
  @POST('/admin/exams')
  Future<HttpResponse<dynamic>> storeAdminExam(@Body() Map<String, dynamic> body);

  // ---------------------------------------------------------------- ما كان في اللوحة وحدها

  /// 🔄 1.1.0 — إسنادُ أستاذٍ إلى الحلقة العاملة (`course_circles`) أو تغييرُ دوره، وإنهاءُ إسناده.
  @POST('/admin/course-circles/{uuid}/teachers')
  Future<HttpResponse<dynamic>> assignCircleTeacher(
    @Path('uuid') String courseCircleUuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/course-circles/{uuid}/teachers/{teacher}')
  Future<HttpResponse<dynamic>> unassignCircleTeacher(
    @Path('uuid') String courseCircleUuid,
    @Path('teacher') String teacherUuid,
  );

  @POST('/admin/teachers')
  Future<HttpResponse<dynamic>> storeTeacher(@Body() Map<String, dynamic> body);

  @PUT('/admin/teachers/{uuid}')
  Future<HttpResponse<dynamic>> updateTeacher(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/teachers/{uuid}')
  Future<HttpResponse<dynamic>> deleteTeacher(@Path('uuid') String uuid);

  /// 🔄 1.1.0 — الأستاذُ بحقوله كلّها وواصفاته، لاستمارة التعديل.
  @GET('/admin/teachers/{uuid}')
  Future<HttpResponse<dynamic>> showTeacher(@Path('uuid') String uuid);

  @GET('/admin/announcements')
  Future<HttpResponse<dynamic>> adminAnnouncements();

  @POST('/admin/announcements')
  Future<HttpResponse<dynamic>> storeAnnouncement(@Body() Map<String, dynamic> body);

  @PUT('/admin/announcements/{uuid}')
  Future<HttpResponse<dynamic>> updateAnnouncement(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @POST('/admin/announcements/{uuid}/unpublish')
  Future<HttpResponse<dynamic>> unpublishAnnouncement(@Path('uuid') String uuid);

  @POST('/admin/custom-fields')
  Future<HttpResponse<dynamic>> storeCustomField(@Body() Map<String, dynamic> body);

  @PUT('/admin/custom-fields/{uuid}')
  Future<HttpResponse<dynamic>> updateCustomField(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/custom-fields/{uuid}')
  Future<HttpResponse<dynamic>> deleteCustomField(@Path('uuid') String uuid);

  @POST('/admin/traits')
  Future<HttpResponse<dynamic>> storeTrait(@Body() Map<String, dynamic> body);

  @PUT('/admin/traits/{uuid}')
  Future<HttpResponse<dynamic>> updateTrait(
    @Path('uuid') String uuid,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/traits/{uuid}')
  Future<HttpResponse<dynamic>> deleteTrait(@Path('uuid') String uuid);

  /// ترتيبُ الصفات بالسحب: `{uuids: [...], scope?: global}` — قسمٌ واحد في كل مرّة.
  @POST('/admin/traits/reorder')
  Future<HttpResponse<dynamic>> reorderTraits(@Body() Map<String, dynamic> body);

  /// ترتيبُ الواصفات المخصّصة بالسحب: `{uuids: [...]}`.
  @POST('/admin/custom-fields/reorder')
  Future<HttpResponse<dynamic>> reorderCustomFields(@Body() Map<String, dynamic> body);

  // ---------------------------------------------------------------- طلباتُ التسجيل

  /// ما وصل من «سجّل مسجدك» في الموقع — خلف `institutes.manage`، و[status] يصفّيها.
  @GET('/admin/registrations')
  Future<HttpResponse<dynamic>> adminRegistrations(@Query('status') String? status);

  /// `{status}`: `pending` · `contacted` · `accepted` · `declined`.
  @PUT('/admin/registrations/{id}')
  Future<HttpResponse<dynamic>> updateRegistration(
    @Path('id') int id,
    @Body() Map<String, dynamic> body,
  );

  @DELETE('/admin/registrations/{id}')
  Future<HttpResponse<dynamic>> deleteRegistration(@Path('id') int id);

  // ---------------------------------------------------------------- ما كان في اللوحة وحدها

  @PUT('/auth/account')
  Future<HttpResponse<dynamic>> updateOwnAccount(@Body() Map<String, dynamic> body);

  @DELETE('/auth/account')
  Future<HttpResponse<dynamic>> deleteOwnAccount(@Body() Map<String, dynamic> body);

  @DELETE('/admin/students/{uuid}')
  Future<HttpResponse<dynamic>> deleteStudent(@Path('uuid') String uuid);

  @DELETE('/admin/shifts/{uuid}')
  Future<HttpResponse<dynamic>> deleteShift(@Path('uuid') String uuid);

  /// `{source_uuid}` — ينسخ دواماتِ الدورة المصدر وحلقاتِها وأساتذتها.
  @POST('/admin/courses/{uuid}/clone')
  Future<HttpResponse<dynamic>> cloneCourse(@Path('uuid') String uuid, @Body() Map<String, dynamic> body);

  @PUT('/admin/users/{id}/librarian')
  Future<HttpResponse<dynamic>> setLibrarian(@Path('id') int id, @Body() Map<String, dynamic> body);

  @GET('/admin/credentials/export')
  @DioResponseType(ResponseType.bytes)
  Future<HttpResponse<List<int>>> exportCredentials(@Query('role') String? role, @Query('q') String? search);

  @GET('/admin/badges/awards')
  Future<HttpResponse<dynamic>> badgeAwardLog(@Query('page') int page, @Query('per_page') int perPage);

  @GET('/admin/institutes-overview')
  Future<HttpResponse<dynamic>> institutesOverview(@Query('range') String range);

  @GET('/admin/teacher-attendance')
  Future<HttpResponse<dynamic>> teacherAttendance(@Query('range') String range);

  @GET('/admin/teacher-attendance/{uuid}')
  Future<HttpResponse<dynamic>> teacherAttendanceLog(@Path('uuid') String uuid, @Query('range') String range);

  @GET('/admin/contact-messages')
  Future<HttpResponse<dynamic>> contactMessages(@Query('status') String? status, @Query('page') int page);

  @PUT('/admin/contact-messages/{id}')
  Future<HttpResponse<dynamic>> updateContactMessage(@Path('id') int id, @Body() Map<String, dynamic> body);

  @DELETE('/admin/contact-messages/{id}')
  Future<HttpResponse<dynamic>> deleteContactMessage(@Path('id') int id);

  @GET('/admin/system/devices')
  Future<HttpResponse<dynamic>> systemDevices(@Query('page') int page);

  @GET('/admin/system/change-log')
  Future<HttpResponse<dynamic>> systemChangeLog(@Query('operation') String? operation, @Query('page') int page);

  @GET('/admin/system/app-releases')
  Future<HttpResponse<dynamic>> systemAppReleases();

  @PUT('/admin/system/app-releases/{uuid}')
  Future<HttpResponse<dynamic>> publishAppRelease(@Path('uuid') String uuid, @Body() Map<String, dynamic> body);

  // ---------------------------------------------------------------- نسخُ قاعدة الخادم

  /// أرشيفاتُ مجلَّد النسخ على الخادم — للمبرمج وحده (`system.debug`).
  @GET('/admin/backups')
  Future<HttpResponse<dynamic>> serverBackups();

  /// يكتب أرشيفاً جديداً للقاعدة كاملةً ويعيد اسمَه وحجمَه، ثم يُنزَّل بـ[downloadServerBackup].
  @POST('/admin/backups')
  Future<HttpResponse<dynamic>> createServerBackup();

  @GET('/admin/backups/{name}')
  @DioResponseType(ResponseType.bytes)
  Future<HttpResponse<List<int>>> downloadServerBackup(@Path('name') String name);
}
