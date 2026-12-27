import 'dart:convert';
import 'dart:io';

import 'package:mousqe_core/mousqe_core.dart';

/// صلاحياتُ الأدوار كما تبذرها `RolesAndPermissionsSeeder` على الخادم.
///
/// نسخةُ اختبارٍ لا نسخةُ إنتاج: التطبيق يقرأ الصلاحيات من `/bootstrap` ولا
/// يعرف كتالوجاً — وهو القرار 3 في [PHASE-6-STAGES.MD §0]. وما هنا **حمولةُ
/// خادمٍ مصطنعة** ليُختبَر بها الترشيح، فلو افترقت عن البذرة لسقط الاختبار الذي
/// يقارن أبوابَ المشرف بأبواب مدير المعهد لا الواقعُ.
class SeededRoles {
  const SeededRoles._();

  static const List<String> all = [
    'institutes.view', 'institutes.manage', 'institutes.overview',
    'courses.view', 'courses.manage',
    'shifts.manage',
    'circles.view', 'circles.manage',
    'students.view', 'students.manage',
    'teachers.view', 'teachers.manage',
    'guardians.view', 'guardians.manage',
    'enrollments.manage', 'transfers.manage',
    'attendance.view', 'attendance.take', 'attendance.amend', 'attendance.lock',
    'excuses.submit', 'excuses.review',
    'curricula.manage', 'progress.view', 'progress.manage',
    'exams.conduct', 'recitations.hadith', 'recitations.mutun',
    'evaluations.view', 'evaluations.manage',
    'reports.view', 'reports.export',
    'customfields.manage', 'tags.manage',
    'announcements.view', 'announcements.manage',
    'badges.manage', 'badges.award', 'library.manage',
    'lessons.manage', 'lessons.attendance', 'student_cards.print',
    'settings.manage', 'users.view', 'users.manage', 'users.invite',
    'institute.import', 'institute.export', 'institute.close',
    'credentials.export', 'credentials.manage',
    'sync.pull', 'sync.push', 'conflicts.review',
    'system.debug',
  ];

  /// المبرمج يملك كل شيء.
  static const List<String> developer = all;

  /// المشرفُ الأعلى مثلُه عدا أدوات النظام التقنية (`system.debug`).
  static final List<String> superAdmin = [
    for (final permission in all)
      if (permission != 'system.debug') permission,
  ];

  /// مديرُ المعهد مثلَه داخل معهده وحده: لا ينشئ معهداً ولا يبدّل بين المعاهد.
  static final List<String> admin = [
    for (final permission in all)
      if (!const {'system.debug', 'institutes.manage', 'institutes.overview'}.contains(permission))
        permission,
  ];

  static const List<String> supervisor = [
    'institutes.view', 'courses.view', 'circles.view', 'students.view',
    'students.manage', 'teachers.view', 'guardians.view', 'enrollments.manage',
    'transfers.manage', 'attendance.view', 'attendance.take',
    'attendance.amend', 'attendance.lock', 'excuses.review', 'progress.view',
    'progress.manage', 'exams.conduct', 'recitations.hadith', 'recitations.mutun',
    'evaluations.view', 'evaluations.manage', 'reports.view',
    'reports.export', 'announcements.view', 'announcements.manage',
    'credentials.export', 'credentials.manage',
    'sync.pull', 'sync.push', 'conflicts.review',
    'users.view', 'badges.award',
    'lessons.attendance', 'student_cards.print',
  ];

  static const List<String> teacher = [
    'circles.view', 'students.view', 'attendance.view', 'attendance.take',
    'progress.view', 'progress.manage', 'evaluations.view',
    'evaluations.manage', 'excuses.review', 'reports.view',
    'announcements.view', 'sync.pull', 'sync.push', 'badges.award',
  ];
}

Map<String, dynamic> bootstrapBody({
  required List<String> permissions,
  String role = 'supervisor',
  String instituteUuid = 'ins-1',
  String instituteName = 'معهد النور',
  // ✅ م.6.6 — ثوابتُ حساب النقاط. `institutes.settings` جدولٌ لا يُزامَن،
  // فقيمُه تصل في اللقطة وحدها ويحسب بها الجهازُ أعمدةَ الحضور في تقرير النقاط.
  Map<String, dynamic>? points,
  // م.10.5 — المكتبةُ مفعّلةٌ في المعهد التجريبي، فيظهر بابُها لمن يملك صلاحيتها.
  bool libraryEnabled = true,
}) => {
      'user': {
        'name': 'سعيد بن أحمد',
        'roles': [role],
        'permissions': permissions,
        'teacher_uuid': null,
      },
      'institute': {
        'uuid': instituteUuid,
        'name': instituteName,
        'logo_path': null,
        'theme': {
          'primary': '#0F5132',
          'secondary': '#C9A227',
          'surface': '#F7F3EA',
        },
        'attendance': {'late_grace_minutes': 5},
        'points': ?points,
        'library': {'enabled': libraryEnabled, 'count_in_total': true},
      },
      'course': {'uuid': 'crs-1', 'name': 'دورة 1447'},
      'circles': <Map<String, dynamic>>[],
    };

BootstrapSnapshot snapshotOf(List<String> permissions, {bool libraryEnabled = true}) =>
    BootstrapSnapshot.fromJson(bootstrapBody(permissions: permissions, libraryEnabled: libraryEnabled));

String encodedSnapshot(List<String> permissions) =>
    jsonEncode(bootstrapBody(permissions: permissions));

/// صورُ الاختبار: مخزنٌ في مجلّدٍ مؤقّت ولا خادمَ يُجلب منه — فالسداسيّاتُ تعرض أيقونتَها.
MediaRepository testMedia(AppDatabase db, SyncEngine engine) => MediaRepository(
      db: db,
      syncEngine: engine,
      store: MediaStore(
        root: () async => Directory.systemTemp.createTemp('nuzuln_media_'),
        urlOf: (_) => null,
      ),
    );
