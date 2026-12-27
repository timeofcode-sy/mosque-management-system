import 'dart:typed_data';

import 'package:dio/dio.dart' show MultipartFile;

import '../api/api_client.dart';
import '../models/admin_user.dart';
import '../models/institute_option.dart';
import '../models/institute_plan.dart';
import '../models/onboarding_step.dart';
import '../models/workbook_import_report.dart';
import '../models/mosque_registration.dart';
import '../models/oversight.dart';

/// صفحةٌ من قائمةٍ يقطّعها الخادم (`data` و`meta`) — 🔄 1.1.0: المستخدمون وبياناتُ الدخول كانا يُجلبان
/// كاملَين أو أوّلَ عشرين وحدها.
class AdminPage<T> {
  const AdminPage({
    required this.items,
    required this.page,
    required this.perPage,
    required this.total,
    this.pending = 0,
  });

  final List<T> items;

  /// 🔄 1.1.0 — في «بيانات الدخول»: من لم تُصدَر له كلمةٌ بعد في المعهد كلِّه (`meta.pending`).
  final int pending;

  /// رقمُ الصفحة من 1 كما يعدّها الخادم.
  final int page;
  final int perPage;
  final int total;

  static AdminPage<T> fromBody<T>(
    dynamic body,
    T Function(Map<String, dynamic>) parse,
    int fallbackPerPage,
  ) {
    final meta = body is Map && body['meta'] is Map
        ? Map<String, dynamic>.from(body['meta'] as Map)
        : const <String, dynamic>{};
    final items = AdminRepository._list(body).map(parse).toList();

    return AdminPage(
      items: items,
      page: (meta['current_page'] as num?)?.toInt() ?? 1,
      perPage: (meta['per_page'] as num?)?.toInt() ?? fallbackPerPage,
      total: (meta['total'] as num?)?.toInt() ?? items.length,
      pending: (meta['pending'] as num?)?.toInt() ?? 0,
    );
  }
}

/// سطحُ الإدارة المتّصل: المستخدمون والأدوارُ وبياناتُ الدخول وبياناتُ المعهد
/// وإدارةُ المعاهد — ✅ م.6.5، فوق النقاطِ التسعَ عشرةَ التي بُنيت في م.6.2.
///
/// **وهو الوحيدُ في التطبيق الذي لا يعمل أوف-لاين**، وذلك حكمٌ لا نقص:
///
/// - **الحساباتُ والأدوارُ وكلماتُ المرور متّصلةٌ بطبعها** — من يُنشئ حساباً
///   ينتظر كلمةَ المرور ليطبعها، ولا معنى لطابورٍ يحمل **سرّاً** إلى وقتٍ لاحق
///   ([PHASE-6-STAGES.MD §3.1](../../../../../docs/phases/PHASE-6-STAGES.MD)).
/// - **و`users` جدولٌ لا يُزامَن عمداً** — حمولتُه بيانات دخول لا تُبثّ في تيّارٍ
///   يقرؤه كل جهاز في المعهد ([SYNC-PROTOCOL.md §2](../../../../../docs/SYNC-PROTOCOL.md)).
///   فما لا يصل في `sync/pull` لا بدّ أن يُقرأ من الشبكة، ولا مخزنَ له.
///
/// **والحراسةُ في الأفعال لا هنا:** `assertAssignable` و`outranks` تُطبَّقان على
/// السطحين معاً، فلا يُسند أحدٌ دوراً أعلى من دوره ولا يبدّل مشرفٌ كلمةَ نظيره —
/// سواءٌ فتح اللوحةَ أو الديسكتوب. ورفضُ الفعل يعود **422 برسالته العربية** لا
/// 403 صامتة.
class AdminRepository {
  AdminRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  // ------------------------------------------------- المستخدمون والأدوار

  /// كتالوجُ الأدوار **من الخادم لا من نسخةٍ في Dart** — بدونه كان على الديسكتوب
  /// أن ينسخ `PanelRole` وهرمَه وتسمياتِه، فيفترق السطحان عند أوّل تعديل.
  ///
  /// 🔄 1.1.0: الخادمُ يعيد `{assignable, creatable}` لا `{data}` — فكانت القائمةُ تعود فارغةً أبداً، وزرُّ
  /// «حساب جديد» معطّلاً. والاثنتان صارتا واحدة: الأدوارُ الإدارية التي يحقّ لصاحب الحساب إسنادُها.
  Future<List<RoleOption>> loadRoles() async {
    final response = await _api.adminRoles();
    final body = response.data;
    final rows = body is Map ? (body['assignable'] ?? body['data']) : null;

    return [
      if (rows is List)
        for (final row in rows)
          if (row is Map) RoleOption.fromJson(Map<String, dynamic>.from(row)),
    ];
  }

  /// 🔄 1.1.0 — ما يملكه صاحبُ الجلسة في «المستخدمون والأدوار»: الأدوارُ التي يُنشئها ويُسندها، وهل يدير أصلاً (المشرفُ
  /// ومشرفُ المعاهد المطّلع يرون فقط)، وهل يمنح مشرفَ المعاهد إذنَ الإدارة (المبرمج وحده).
  Future<({List<RoleOption> roles, bool canManage, bool grantsInstituteManagement})> loadAccountPolicy() async {
    final response = await _api.adminRoles();
    final body = response.data;
    final rows = body is Map ? (body['assignable'] ?? body['data']) : null;
    final roles = [
      if (rows is List)
        for (final row in rows)
          if (row is Map) RoleOption.fromJson(Map<String, dynamic>.from(row)),
    ];

    return (
      roles: roles,
      canManage: body is Map && body['can_manage'] is bool ? body['can_manage'] as bool : roles.isNotEmpty,
      grantsInstituteManagement: body is Map && body['grants_institute_management'] == true,
    );
  }

  /// صفحةٌ من الحسابات الإدارية — [page] من 1، والخادمُ يقطّعها عشرين عشرين.
  Future<AdminPage<AdminUser>> loadUsers({
    String? search,
    String? role,
    String? scope,
    int page = 1,
  }) async {
    final response = await _api.adminUsers(search, role, scope, page);

    return AdminPage.fromBody(response.data, AdminUser.fromJson, 20);
  }

  /// تعديلُ الاسم والبريد والجوال — وكلمةُ المرور في «بيانات الدخول» وحدها.
  Future<void> updateUser({
    required int userId,
    required String firstName,
    required String lastName,
    String? email,
    String? phone,
    bool? managesInstitutes,
  }) => _api.updateUser(userId, {
    'first_name': firstName.trim(),
    'last_name': lastName.trim(),
    'email': email == null || email.trim().isEmpty ? null : email.trim(),
    'phone': phone == null || phone.trim().isEmpty ? null : phone.trim(),
    'manages_institutes': ?managesInstitutes,
  });

  /// 🔄 1.1.0 — حذفُ حسابٍ إداري (لا الحسابَ الأساسيّ للمبرمج ولا النفس).
  Future<void> deleteUser(int userId) => _api.deleteUser(userId);

  /// إنشاءُ حسابٍ جديد — ويعود بكلمة المرور المولَّدة **مرّةً واحدة**.
  Future<IssuedCredentials> inviteUser({
    required String firstName,
    required String lastName,
    required String role,
    String? email,
    String? phone,
  }) async {
    final response = await _api.inviteUser({
      'first_name': firstName,
      'last_name': lastName,
      'role': role,
      if (email != null && email.trim().isNotEmpty) 'email': email.trim(),
      if (phone != null && phone.trim().isNotEmpty) 'phone': phone.trim(),
    });

    final body = response.data;

    return IssuedCredentials.fromJson(
      Map<String, dynamic>.from(
        (body is Map ? body['credentials'] : null) as Map? ?? const {},
      ),
    );
  }

  Future<void> assignRole({required int userId, required String role}) =>
      _api.assignUserRole(userId, {'role': role});

  /// [instituteUuid] معهدُ الإسناد نفسه — وبدونه يُسحب من المعهد العامل.
  Future<void> revokeRole({
    required int userId,
    required String role,
    String? instituteUuid,
  }) => _api.revokeUserRole(userId, {
    'role': role,
    'institute_uuid': ?instituteUuid,
  });

  /// كلمةُ مرورٍ جديدة — يكتبها المشرف في [password]، أو يولّد الخادمُ ثمانيةَ أرقام إن غابت.
  /// وتعود مرّةً واحدة كما في [inviteUser].
  Future<IssuedCredentials> resetPassword(
    int userId, {
    String? password,
  }) async {
    final response = await _api.resetUserPassword(userId, {
      if (password != null && password.isNotEmpty) 'password': password,
    });

    final body = response.data;

    return IssuedCredentials.fromJson(
      Map<String, dynamic>.from(
        (body is Map ? body['credentials'] : null) as Map? ?? const {},
      ),
    );
  }

  /// إقفالُ حسابٍ أو فتحُه — والمقفلُ يُمسح مخزنُه عند أوّل طلبٍ يرفضه الخادم
  /// ([SYNC-PROTOCOL.md §8] البند 10).
  Future<void> setActivation({required int userId, required bool active}) =>
      _api.setUserActivation(userId, {'is_active': active});

  /// بطاقاتُ الدخول للطباعة — و`password` يعود `null` لمن بدّل كلمته بنفسه.
  ///
  /// 🔄 1.1.0: صفحةٌ يقطّعها الخادم ([page] من 1، خمسةٌ وعشرون) — كانت الحساباتُ كلُّها تُجلب وتُفكّ كلماتُها.
  Future<AdminPage<CredentialCard>> loadCredentials({
    String? role,
    String? search,
    int page = 1,
    String? courseCircleUuid,
  }) async {
    final response = await _api.adminCredentials(
      role,
      search,
      page,
      courseCircleUuid,
    );

    return AdminPage.fromBody(response.data, CredentialCard.fromJson, 25);
  }

  /// 🔄 1.1.0 — كلمةٌ لكلّ من لا كلمةَ له في المعهد العامل، كزرّ اللوحة. ويعود بعدد ما أُصدر.
  Future<int> issueMissingPasswords() async {
    final response = await _api.issueMissingPasswords();
    final body = response.data;

    return body is Map ? (body['issued'] as num?)?.toInt() ?? 0 : 0;
  }

  // ------------------------------------------------------------- المعهد

  /// حفظُ بيانات المعهد أو ألوانِه — **والحمولةُ الجزئية لا تمسح ما قبلها**.
  ///
  /// قواعدُ `InstituteForm` تطلب الألوانَ والتفقّدَ والنقاطَ كاملةً لأن اللوحة
  /// ترسل النموذج كلَّه في كل حفظ؛ والديسكتوبُ يبعث بابَ الألوان وحده. فبدل
  /// **تليين القاعدة** — وهو ما يجعل نموذجين للمعهد يفترقان — تُكمَّل الحمولةُ
  /// على الخادم من الحالة المخزَّنة قبل التحقّق
  /// ([CHECKPOINT-PHASE-6.2.MD §3.4](../../../../../docs/checkpoints/CHECKPOINT-PHASE-6.2.MD)).
  Future<void> updateInstitute(Map<String, dynamic> body) =>
      _api.updateInstitute(body);

  /// 🔄 1.1.0 — المعهدُ العامل كما على الخادم الآن (`GET /admin/institute`) — بالشكل نفسِه الذي يُرسل به
  /// الحفظ. النقاطُ وعلامةُ السبر ومهلةُ التأخير إعداداتٌ حسّاسة لا تُحرَّر على لقطةٍ قديمة في الجهاز.
  Future<Map<String, dynamic>> loadInstituteSettings() async {
    final response = await _api.adminInstitute();
    final body = response.data;

    return Map<String, dynamic>.from(
      (body is Map ? body['data'] : null) as Map? ?? const {},
    );
  }

  /// إنشاءُ معهد — لحاملِ `institutes.manage` وحده، وهي **منزوعةٌ من `admin`**
  /// عمداً: مديرُ المعهد يدير معهدَه لا شبكةَ المعاهد.
  Future<void> createInstitute(Map<String, dynamic> body) =>
      _api.createInstitute(body);

  Future<void> updateInstituteByUuid(String uuid, Map<String, dynamic> body) =>
      _api.updateInstituteByUuid(uuid, body);

  /// ✅ م.11.8a — «ابدأ هنا»: الخطواتُ وما تمّ منها، أو قائمةٌ فارغة إن اكتملت كلُّها.
  Future<List<OnboardingStep>> loadOnboarding() async {
    final body = (await _api.instituteOnboarding()).data;
    final data = Map<String, dynamic>.from((body is Map ? body['data'] : null) as Map? ?? const {});

    if (data['complete'] == true) {
      return const [];
    }

    final steps = data['steps'];

    return steps is List
        ? steps.map((step) => OnboardingStep.fromJson(Map<String, dynamic>.from(step as Map))).toList()
        : const [];
  }

  // ------------------------------------------------- مصنّفُ المعهد (م.11.8b)

  Future<Uint8List> instituteWorkbookTemplate() async => Uint8List.fromList((await _api.instituteWorkbookTemplate()).data);

  Future<Uint8List> exportInstituteWorkbook() async => Uint8List.fromList((await _api.exportInstituteWorkbook()).data);

  /// يتحقّق من المصنّف (`dryRun`) أو يضيفه إلى المعهد العامل، ويعيد تقريرَه في الحالتين.
  Future<WorkbookImportReport> importInstituteWorkbook(List<int> bytes, String filename, {required bool dryRun}) async {
    final body = (await _api.importInstituteWorkbook(MultipartFile.fromBytes(bytes, filename: filename), dryRun ? '1' : '0')).data;

    return WorkbookImportReport.fromJson(Map<String, dynamic>.from((body is Map ? body['data'] : null) as Map? ?? const {}));
  }

  /// ✅ م.11.8c — يغلق المعهدَ العامل ويعيد موعدَ حذفه (`yyyy-mm-dd`). الاسمُ الخاطئ 422 برسالته.
  Future<String?> closeInstitute({required String confirmation, String? reason}) async {
    final body = (await _api.closeInstitute({
      'confirmation': confirmation,
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    }))
        .data;

    return ((body is Map ? body['data'] : null) as Map?)?['purge_after'] as String?;
  }

  // ------------------------------------------------- حسابُ المعهد في نزلاً

  /// ✅ م.11.7 — الحالةُ والحدودُ والميزات — للفريق وحده (`institutes.manage`)، وتُقرأ من الخادم كلَّ مرّة:
  /// قرارٌ على لقطةٍ قديمة قد يُطفئ ما أشعله زميلٌ قبل دقيقة.
  Future<InstitutePlan> loadInstitutePlan(String uuid) async =>
      _plan((await _api.institutePlan(uuid)).data);

  /// الحدُّ `null` بلا حد.
  Future<InstitutePlan> saveInstitutePlan(
    String uuid, {
    required Map<String, int?> limits,
    required Map<String, bool> features,
  }) async =>
      _plan((await _api.updateInstitutePlan(uuid, {'limits': limits, 'features': features})).data);

  /// الإيقافُ يحتاج سبباً: يقرؤه أهلُ المعهد عند الدخول، والخادمُ يرفضه بلا سبب.
  Future<InstitutePlan> setInstituteStatus(String uuid, String status, {String? reason}) async =>
      _plan((await _api.setInstituteStatus(uuid, {'status': status, 'reason': ?reason})).data);

  InstitutePlan _plan(Object? body) => InstitutePlan.fromJson(
        Map<String, dynamic>.from((body is Map ? body['data'] : null) as Map? ?? const {}),
      );

  /// المعاهدُ التي يعمل فيها صاحبُ الحساب — نفسُ نقطةِ مبدّل المعاهد (م.6.1).
  Future<List<InstituteOption>> loadInstitutes() async {
    final response = await _api.institutes();

    return _list(response.data).map(InstituteOption.fromJson).toList();
  }

  // ------------------------------------------------- طلباتُ التسجيل

  /// ما وصل من «سجّل مسجدك» — الأحدثُ أوّلاً، و[status] يصفّيها.
  Future<List<MosqueRegistration>> loadRegistrations({
    RegistrationStatus? status,
  }) async {
    final response = await _api.adminRegistrations(status?.name);

    return _list(response.data).map(MosqueRegistration.fromJson).toList();
  }

  Future<void> setRegistrationStatus(int id, RegistrationStatus status) =>
      _api.updateRegistration(id, {'status': status.name});

  Future<void> deleteRegistration(int id) => _api.deleteRegistration(id);

  // ------------------------------------------------- ما كان في اللوحة وحدها

  /// أمينُ المكتبة: إدارةُ مكتبة المعهد العامل لمشرفٍ بعينه.
  Future<void> setLibrarian(int userId, {required bool grant}) => _api.setLibrarian(userId, {'grant': grant});

  /// كشفُ بيانات الدخول CSV — ملفُّ اللوحة نفسُه.
  Future<Uint8List> exportCredentials({String? role, String? search}) async =>
      Uint8List.fromList((await _api.exportCredentials(role, search)).data);

  /// [range]: `week` · `month`.
  Future<List<InstituteComparison>> loadInstitutesOverview(String range) async =>
      _list((await _api.institutesOverview(range)).data).map(InstituteComparison.fromJson).toList();

  /// [range]: `week` · `month` · `course`.
  Future<List<TeacherAttendanceSummary>> loadTeacherAttendance(String range) async =>
      _list((await _api.teacherAttendance(range)).data).map(TeacherAttendanceSummary.fromJson).toList();

  Future<List<TeacherAttendanceDay>> loadTeacherAttendanceLog(String teacherUuid, String range) async =>
      _list((await _api.teacherAttendanceLog(teacherUuid, range)).data).map(TeacherAttendanceDay.fromJson).toList();

  Future<RemotePage<ContactMessage>> loadContactMessages({ContactMessageStatus? status, int page = 1}) async =>
      RemotePage.fromBody((await _api.contactMessages(status?.value, page)).data, ContactMessage.fromJson);

  Future<void> setContactMessageStatus(int id, ContactMessageStatus status) =>
      _api.updateContactMessage(id, {'status': status.value});

  Future<void> deleteContactMessage(int id) => _api.deleteContactMessage(id);

  Future<RemotePage<SyncedDevice>> loadDevices({int page = 1}) async =>
      RemotePage.fromBody((await _api.systemDevices(page)).data, SyncedDevice.fromJson);

  /// [operation]: `create` · `update` · `delete`، أو الكلّ.
  Future<RemotePage<ChangeLogEntry>> loadChangeLog({String? operation, int page = 1}) async =>
      RemotePage.fromBody((await _api.systemChangeLog(operation, page)).data, ChangeLogEntry.fromJson);

  Future<List<PublishedRelease>> loadAppReleases() async =>
      _list((await _api.systemAppReleases()).data).map(PublishedRelease.fromJson).toList();

  Future<void> publishAppRelease(String uuid, {required bool published}) =>
      _api.publishAppRelease(uuid, {'published': published});

  // ------------------------------------------------- نسخُ قاعدة الخادم

  /// أرشيفاتُ مجلَّد النسخ على الخادم، الأحدثُ أوّلاً — للمبرمج وحده.
  Future<List<ServerBackup>> loadServerBackups() async {
    final response = await _api.serverBackups();

    return _list(response.data).map(ServerBackup.fromJson).toList();
  }

  /// يكتب الخادمُ أرشيفاً جديداً للقاعدة كاملةً ويعيد وصفَه.
  Future<ServerBackup> createServerBackup() async {
    final response = await _api.createServerBackup();
    final data = response.data is Map ? response.data['data'] : null;

    return ServerBackup.fromJson(Map<String, dynamic>.from(data as Map));
  }

  /// بايتاتُ الأرشيف — والحفظُ على الجهاز شأنُ الشاشة (مجلّدُ التنزيلات أو قائمةُ المشاركة).
  Future<List<int>> downloadServerBackup(String name) async {
    final response = await _api.downloadServerBackup(name);

    return response.data;
  }

  /// `{"data": [...]}` — والغلافُ ثابتٌ في كل نقاط `/admin`.
  static List<Map<String, dynamic>> _list(dynamic body) {
    final data = body is Map ? body['data'] : null;

    if (data is! List) {
      return const [];
    }

    return [
      for (final row in data)
        if (row is Map) Map<String, dynamic>.from(row),
    ];
  }
}
