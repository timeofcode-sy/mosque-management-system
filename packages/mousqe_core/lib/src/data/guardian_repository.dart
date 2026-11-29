import '../api/api_client.dart';
import '../db/database.dart';
import '../models/absence_excuse.dart';
import '../models/announcement.dart';
import '../models/badges.dart';
import '../models/library.dart';
import '../models/child_attendance.dart';
import '../models/curriculum_progress_entry.dart';
import '../models/guardian_child.dart';
import '../models/guardian_excuse.dart';
import '../models/juz_exam_entry.dart';
import '../models/recitation_log_entry.dart';
import '../models/student_behavior.dart';
import 'lessons_admin_repository.dart';
import 'snapshot_store.dart';

/// ما يقرؤه وليُّ الأمر عن أبنائه — **ومصدرُه REST وحده**.
///
/// ## القرارُ الحاكم: قناةُ القراءة تحدّد المستودع
///
/// وليُّ الأمر خارجَ `sync/pull` كلِّه ([CHECKPOINT-PHASE-7.1.MD §2](../../../../../docs/checkpoints/CHECKPOINT-PHASE-7.1.MD)):
/// التيّارُ يبثّ معهداً كاملاً لكل الأدوار، وذاك على جهاز الأستاذ حِملٌ وعلى
/// جهاز الأب **تسريب** — ولا يحتاجه لأنه لا يكتب في الطابور.
///
/// فما يصل عبر نقطةٍ مخصّصة **لا يسكن جداولَ الدومين**: لا يُستعلَم عليه ولا
/// يُوصَل بغيره، بل يُعرض كما وصل. فمخزنُه `app_state` — نفسُ مخزن لقطة
/// `/bootstrap`، وهو يُمسح في `clearAll()` عند قفل الحساب أو الخروج، فلا تبقى
/// بياناتُ أبناءٍ على جهازٍ خرج صاحبُه منه.
///
/// **ولا `SyncEngine` ولا `SyncController` في تطبيق ولي الأمر**: الطابورُ بنيةٌ
/// لمن يكتب أوف-لاين، وكتابتُه الوحيدة (تقديمُ الإذن) متّصلةٌ بطبعها — من يقدّم
/// إذناً ينتظر جواباً.
///
/// ## وكلُّ قراءةٍ ههنا محاولتان
///
/// الشبكةُ أوّلاً، فإن نجحت كُتبت اللقطةُ وعادت طازجة؛ وإن انقطعت عادت اللقطةُ
/// المحفوظة **ومعها تاريخُها** — فالشاشةُ تقول للأب متى قرأت آخرَ مرّة بدل أن
/// تعرض حضورَ الأسبوع الماضي حاضراً.
class GuardianRepository {
  GuardianRepository({required AppDatabase db, required ApiClient apiClient})
      : _snapshots = SnapshotStore(db),
        _apiClient = apiClient;

  final SnapshotStore _snapshots;
  final ApiClient _apiClient;

  static const String _childrenKey = 'guardian_children';
  static const String _excusesKey = 'guardian_excuses';
  static const String _announcementsKey = 'guardian_announcements';

  /// مفاتيحُ اللقطات المعلَّقة بابنٍ بعينه — لكلِّ ابنٍ لقطتُه، فتبديلُ الابن
  /// المعروض لا يمحو ما قُرئ عن أخيه.
  static String attendanceKey(String childUuid) => 'guardian_attendance:$childUuid';

  static String progressKey(String childUuid) => 'guardian_progress:$childUuid';

  Future<Snapshot<List<GuardianChild>>> children() {
    return _snapshots.read(
      key: _childrenKey,
      fetch: () async => (await _apiClient.guardianChildren()).data,
      decode: (json) => [
        for (final row in json['data'] as List<dynamic>? ?? const [])
          GuardianChild.fromJson((row as Map).cast<String, dynamic>()),
      ],
    );
  }

  Future<Snapshot<ChildAttendance>> attendanceOf(String childUuid) {
    return _snapshots.read(
      key: attendanceKey(childUuid),
      fetch: () async => (await _apiClient.guardianChildAttendance(childUuid)).data,
      decode: ChildAttendance.fromJson,
    );
  }

  Future<Snapshot<CurriculumProgressReport>> progressOf(String childUuid) {
    return _snapshots.read(
      key: progressKey(childUuid),
      fetch: () async => (await _apiClient.guardianChildProgress(childUuid)).data,
      // 🔴 `json['data'] as Map` كان يرمي على الطالب **بلا محفوظات**: خريطةٌ
      // فارغة تخرج من PHP مصفوفةً `[]` لا كائناً `{}`، فيبدّل الحقلُ نوعَه
      // بحسب محتواه. أُصلح العقدُ في الخادم (م.7.4)، ويبقى القارئُ متسامحاً —
      // فعميلٌ يتحدّث خادماً أقدم لا يسقط.
      decode: (json) => CurriculumProgressReport.fromJson(
        json['data'] is Map
            ? (json['data'] as Map).cast<String, dynamic>()
            : const <String, dynamic>{},
      ),
    );
  }

  /// سجلُّ تسميع ابنٍ بعينه — الأحدثُ أولاً، تحت شريط الأجزاء في لسان «الحفظ».
  Future<Snapshot<List<RecitationLogEntry>>> recitationsOf(String childUuid) {
    return _snapshots.read(
      key: 'guardian.child.$childUuid.recitations',
      fetch: () async =>
          (await _apiClient.guardianChildRecitations(childUuid)).data,
      decode: RecitationLogEntry.listFromJson,
    );
  }

  /// سجلُّ سبر ابنٍ بعينه — الأحدثُ أولاً، تحت سجلّ التسميع في لسان «الحفظ».
  Future<Snapshot<List<JuzExamEntry>>> examsOf(String childUuid) {
    return _snapshots.read(
      key: 'guardian.child.$childUuid.exams',
      fetch: () async => (await _apiClient.guardianChildExams(childUuid)).data,
      decode: JuzExamEntry.listFromJson,
    );
  }

  /// الجانبُ السلوكي لابنٍ بعينه — ويبقى آخرُ ما وصل مقروءاً والشبكةُ مقطوعة.
  Future<Snapshot<StudentBehavior>> behaviorOf(String childUuid) {
    return _snapshots.read(
      key: 'guardian.child.$childUuid.behavior',
      fetch: () async =>
          (await _apiClient.guardianChildBehavior(childUuid)).data,
      decode: StudentBehavior.fromJson,
    );
  }

  /// م.10.4 — أوسمةُ الابن وما يقترب منه وجدارُ شرف حلقته.
  Future<Snapshot<BadgeCabinet>> badgesOf(String childUuid) {
    return _snapshots.read(
      key: 'guardian.child.$childUuid.badges',
      fetch: () async => (await _apiClient.guardianChildBadges(childUuid)).data,
      decode: (json) => BadgeCabinet.fromJson(_data(json)),
    );
  }

  /// م.10.4 — ملفُّ الابن القرائي. والمكتبةُ الموقوفة تعيد 404 فيصل خطأً لا لقطةً قديمة.
  /// ✅ م.12.7 — سجلُّ الابن في الدروس الجماعية.
  Future<Snapshot<StudentLessonsRecord>> lessonsOf(String childUuid) {
    return _snapshots.read(
      key: 'guardian.child.$childUuid.lessons',
      fetch: () async => (await _apiClient.guardianChildLessons(childUuid)).data,
      decode: (json) => StudentLessonsRecord.fromJson(_data(json)),
    );
  }

  Future<Snapshot<ReaderProfile>> libraryOf(String childUuid) {
    return _snapshots.read(
      key: 'guardian.child.$childUuid.library',
      fetch: () async => (await _apiClient.guardianChildLibrary(childUuid)).data,
      decode: (json) => ReaderProfile.fromJson(_data(json)),
    );
  }

  static Map<String, dynamic> _data(Map<String, dynamic> json) =>
      (json['data'] as Map?)?.cast<String, dynamic>() ?? const {};

  Future<Snapshot<List<GuardianExcuse>>> excuses() {
    return _snapshots.read(
      key: _excusesKey,
      fetch: () async => (await _apiClient.guardianExcuses()).data,
      decode: (json) => [
        for (final row in json['data'] as List<dynamic>? ?? const [])
          GuardianExcuse.fromJson((row as Map).cast<String, dynamic>()),
      ],
    );
  }

  /// تقديمُ إذن غياب — **الكتابةُ الوحيدة، وهي متّصلة**.
  ///
  /// لا تُبتلع أخطاؤها ولا تدخل طابوراً: من يقدّم إذناً ينتظر جواباً، وطابورٌ
  /// صامتٌ كان سيعِد وليَّ الأمر بأن الطلبَ وصل وهو لم يغادر الجهاز
  /// ([API.md §3.6](../../../../../docs/API.md)).
  ///
  /// ويُمسح مفتاحُ الأعذار بعدها **لا يُحدَّث**: الاستجابةُ حقلان (المعرّفُ
  /// والحالة) لا صفٌّ كامل، وحقنُها في اللقطة كان يضع فيها صفّاً ناقصاً بلا
  /// اسمِ ابنٍ ولا تاريخ. فالقائمةُ تُقرأ من الخادم في الطلب التالي.
  Future<AbsenceExcuse> submitExcuse({
    required String childUuid,
    required String fromDate,
    required String toDate,
    required String reason,
  }) async {
    final response = await _apiClient.submitGuardianExcuse({
      'student_uuid': childUuid,
      'from_date': fromDate,
      'to_date': toDate,
      'reason': reason,
    });

    await _snapshots.invalidate(_excusesKey);

    return AbsenceExcuse.fromJson((response.data as Map).cast<String, dynamic>());
  }


  /// إعلاناتُ المعهد وحلقاتِ أبنائه الموجَّهة إلى أولياء الأمور — **والترشيحُ وقع في الخادم**: إعلانٌ لحلقةٍ ليس
  /// فيها ابنٌ له لا يصل جهازَه أصلاً.
  Future<Snapshot<List<Announcement>>> announcements() {
    return _snapshots.read(
      key: _announcementsKey,
      fetch: () async => (await _apiClient.guardianAnnouncements()).data,
      decode: (json) => [
        for (final row in json['data'] as List<dynamic>? ?? const [])
          Announcement.fromJson((row as Map).cast<String, dynamic>()),
      ],
    );
  }
}
