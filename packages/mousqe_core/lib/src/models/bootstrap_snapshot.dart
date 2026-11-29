import 'dart:convert';

import 'institute.dart';
import 'course_circle.dart';

/// لقطة `GET /bootstrap` ([API.md §3.4](../../../../../docs/API.md)) محفوظةً كما
/// وصلت، فيقلع التطبيق بهويّة معهده وثيمه **قبل** أن تفتح الشبكة.
///
/// تُخزَّن نصّاً خاماً في `app_state`: إعادةُ ترميزها إلى أعمدة تعني هجرةَ مخطّطٍ
/// كلّما أضاف الخادمُ حقلاً، وهو حرّ في ذلك ([API.md §7](../../../../../docs/API.md)).
///
/// 🔄 م.6.3 — رُفعت من `apps/teacher/` إلى الحزمة حين احتاجها الديسكتوب، ومعها
/// [permissions]: عليها يبني الديسكتوبُ أبوابَه، لأن الفرق بين المشرف ومديرِ
/// المعهد **صلاحياتٌ لا نسخةُ برنامج** ([APPS-FEATURES.md §4.1]).
class BootstrapSnapshot {
  const BootstrapSnapshot({
    this.userId,
    this.dailyPointsLimit,
    required this.userName,
    required this.roles,
    required this.permissions,
    required this.teacherUuid,
    this.managesGlobalTraits = false,
    required this.institute,
    required this.courseUuid,
    required this.courseName,
    required this.circles,
    this.libraryEnabled = false,
    this.libraryCountsInTotal = true,
    this.lessonsEnabled = false,
    this.lessonPoints = const {'present': 2.0, 'late': 1.0, 'excused': 0.0, 'absent': 0.0},
  });

  /// مفتاحُه في `AppDatabase.readAppState`.
  static const String storageKey = 'bootstrap';

  /// مفتاحُ حسابه — به يعرف الجهازُ منحَه في `student_points.awarded_by`.
  final int? userId;

  /// حدُّه اليومي من النقاط، و`null` لمن لا حدَّ عليه — يقرّره الخادم لا اسمُ الدور هنا.
  final int? dailyPointsLimit;

  final String userName;
  final List<String> roles;

  /// صلاحياتُ المستخدم **داخل المعهد العامل** — لا أسماءُ أدواره.
  ///
  /// يحسبها `ApiScope::permissions()` بـ`can()` لكل صلاحية، فتشمل ما تمنحه
  /// الأدوارُ العابرة عبر `Gate::before` ولا يظهر في إسنادات المعهد.
  final List<String> permissions;

  /// معرّف صفّ الأستاذ — به وحده يرشّح العميل «حلقاتي» من مخزنه المحلي، لأن
  /// السحب معهدٌ كامل ([SYNC-PROTOCOL.md §8](../../../../../docs/SYNC-PROTOCOL.md) البند 7).
  final String? teacherUuid;

  /// يكتب الصفاتِ العامّة المشتركة بين المعاهد؟ (المشرف الأعلى والمبرمج ومشرف المعاهد)
  final bool managesGlobalTraits;

  final Institute institute;
  final String? courseUuid;
  final String? courseName;

  /// حلقاتُ صاحب الحساب كما رآها الخادم لحظةَ اللقطة — حلقاتُ الأستاذ، أو حلقاتُ
  /// الدورة كلُّها لمن يملك `circles.view`. تُعرَض حتى قبل أن يكتمل أوّلُ سحب.
  final List<CourseCircle> circles;

  /// م.10.4 — أمفعّلةٌ مكتبةُ المعهد؟ عليها تظهر «مكتبتي» وبابُ المكتبة أو تُخفى.
  final bool libraryEnabled;

  /// أتدخل نقاطُ المكتبة مجموعَ الطالب؟ — ليطابق تقريرُ النقاط المحليّ رقمَ الخادم.
  final bool libraryCountsInTotal;

  /// ✅ م.12.3 — أمفعّلةٌ الدروسُ الجماعية في المعهد؟ عليها يظهر بابُها.
  final bool lessonsEnabled;

  /// نقاطُ حالات حضور الدروس في إعداد المعهد — ليحسب الجهازُ نقاطَ الطالب محلياً.
  final Map<String, double> lessonPoints;

  bool get isTeacher => roles.contains('teacher');

  bool get hasCurrentCourse => courseUuid != null;

  int get lateGraceMinutes => institute.attendance.lateGraceMinutes;

  /// هل يملك المستخدم هذه الصلاحية في معهده العامل؟
  bool can(String permission) => permissions.contains(permission);

  /// هل يملك **واحدةً** من هذه الصلاحيات؟ — بابٌ يُفتح بأيٍّ منها.
  bool canAny(Iterable<String> candidates) => candidates.any(can);

  factory BootstrapSnapshot.fromJson(Map<String, dynamic> json) {
    final user = (json['user'] as Map?)?.cast<String, dynamic>() ?? const {};
    final library = ((json['institute'] as Map?)?['library'] as Map?)?.cast<String, dynamic>() ?? const {};
    final course = (json['course'] as Map?)?.cast<String, dynamic>();
    final lessons = ((json['institute'] as Map?)?['lessons'] as Map?)?.cast<String, dynamic>() ?? const {};
    final lessonPoints = (lessons['points'] as Map?)?.cast<String, dynamic>() ?? const {};

    return BootstrapSnapshot(
      userId: (user['id'] as num?)?.toInt(),
      dailyPointsLimit: (user['daily_points_limit'] as num?)?.toInt(),
      userName: user['name'] as String? ?? '',
      roles: (user['roles'] as List<dynamic>? ?? const []).cast<String>(),
      // خادمٌ أقدم من م.6.1 لا يبعث الحقل — قائمةٌ فارغة تعني «بلا بابٍ» لا
      // «بكل الأبواب»: الواجهةُ تُخفي ما لا تتيقّن منه.
      permissions:
          (user['permissions'] as List<dynamic>? ?? const []).cast<String>(),
      teacherUuid: user['teacher_uuid'] as String?,
      managesGlobalTraits: user['manages_global_traits'] as bool? ?? false,
      institute: Institute.fromJson(
        (json['institute'] as Map).cast<String, dynamic>(),
      ),
      courseUuid: course?['uuid'] as String?,
      courseName: course?['name'] as String?,
      circles: [
        for (final circle in json['circles'] as List<dynamic>? ?? const [])
          CourseCircle.fromJson((circle as Map).cast<String, dynamic>()),
      ],
      // خادمٌ أقدم من 1.2.0 لا يبعث المفتاح — مكتبةٌ موقوفة.
      libraryEnabled: library['enabled'] as bool? ?? false,
      libraryCountsInTotal: library['count_in_total'] as bool? ?? true,
      // خادمٌ أقدم من 1.5.0 لا يبعث المفتاح — لا دروس.
      lessonsEnabled: lessons['enabled'] as bool? ?? false,
      lessonPoints: {
        for (final status in const ['present', 'late', 'excused', 'absent'])
          status: (lessonPoints[status] as num?)?.toDouble() ?? const {'present': 2.0, 'late': 1.0}[status] ?? 0,
      },
    );
  }

  static BootstrapSnapshot? decode(String? raw) {
    if (raw == null) {
      return null;
    }

    try {
      return BootstrapSnapshot.fromJson(
        jsonDecode(raw) as Map<String, dynamic>,
      );
    } on Object {
      // لقطةٌ من إصدارٍ أقدم لم يعد شكلُها مقروءاً — تُهمَل ويُعاد جلبُها.
      //
      // وكلُّ خطأ لا `FormatException` وحدها: نصٌّ مشوّه يرميها، لكن لقطةً كاملةَ
      // التركيب ينقصها `institute` ترمي `TypeError` — وهي الحالةُ الأرجح، لأن
      // الخادم حرٌّ في تغيير شكل حقوله ([API.md §7]). ولقطةٌ لا تُقرأ ليست عطباً
      // يُوقف الإقلاع: الجهاز يعمل بلا لقطة حتى يعود أوّلُ `/bootstrap` ناجحاً.
      return null;
    }
  }
}
