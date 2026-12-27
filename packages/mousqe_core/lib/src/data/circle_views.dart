import '../models/enums.dart';
import '../models/student_behavior.dart';
import '../db/database.dart';
import '../support/attendance_rate.dart';
import '../support/curriculum_recitation.dart';
import '../support/quran.dart';
import '../models/prayer_zone.dart';
import '../support/shift_schedule.dart';

/// أستاذٌ مسنَدٌ إلى حلقةٍ في الدورة الجارية — يُعرَض في كشف الحلقات، وهو صفٌّ في
/// كشف **تفقّد الأساتذة** الذي يملكه الديسكتوب وحده (م.6.4).
class TeacherView {
  const TeacherView({
    required this.id,
    required this.uuid,
    required this.fullName,
    required this.role,
  });

  final int id;
  final String uuid;
  final String fullName;

  /// `main` \| `assistant` — كما في `course_circle_teachers.role`.
  final String role;

  String get roleLabel => role == 'assistant' ? 'مساعد' : 'أساسي';
}

/// حلقةٌ في الدورة الجارية، مجموعةً من خمسة جداول
/// (`course_circles` + `circles` + `shifts` + `course_circle_teachers` + `enrollments`).
class CircleView {
  const CircleView({
    required this.id,
    required this.uuid,
    required this.circleName,
    required this.shiftName,
    required this.shiftStartsAt,
    required this.room,
    required this.capacity,
    required this.status,
    required this.studentsCount,
    this.circleUuid,
    this.level,
    this.teachers = const [],
    this.shiftRule,
    this.prayerZone = PrayerZone.damascus,
  });

  final int id;
  final String uuid;

  /// معرّفُ الحلقة نفسِها (هويّتُها عبر الدورات) لا تشغيلِها — به يُطابَق صفُّ الإدارة (1.1.0).
  final String? circleUuid;
  final String circleName;

  /// مستوى الحلقة — من قائمة اللوحة (`Circle::LEVELS`).
  final String? level;
  final String shiftName;

  /// `HH:MM:SS` — عمودُ البداية كما في الصفّ. للدوام المربوط بالصلاة وقتُ يوم الحفظ؛ والمرجعُ الصحيح لكل يوم
  /// [shiftStartsOn].
  final String shiftStartsAt;

  /// قاعدةُ الدوام — `null` في عرضٍ بُني بلا صفّ الدوام، فيبقى [shiftStartsAt] ثابتاً.
  final ShiftRule? shiftRule;

  final PrayerZone prayerZone;

  /// بدايةُ الدوام **ذلك اليوم** `HH:MM` — مرجعُ دقائق التأخير لا زمنُ فتح الجلسة (§0 البند 1).
  String shiftStartsOn(DateTime day) {
    final rule = shiftRule;

    return rule == null ? shiftStartsAt.split(':').take(2).join(':') : ShiftSchedule.startsOn(rule, day, prayerZone);
  }

  /// نهايةُ الدوام ذلك اليوم — `null` في عرضٍ بُني بلا قاعدة الدوام.
  String? shiftEndsOn(DateTime day) {
    final rule = shiftRule;

    return rule == null ? null : ShiftSchedule.endsOn(rule, day, prayerZone);
  }

  /// وقتا الدوام ذلك اليوم: «19:27 – 20:27».
  String shiftTimesOn(DateTime day) {
    final rule = shiftRule;

    return rule == null
        ? shiftStartsOn(day)
        : '${ShiftSchedule.startsOn(rule, day, prayerZone)} – ${ShiftSchedule.endsOn(rule, day, prayerZone)}';
  }

  final String? room;
  final int? capacity;
  final String status;
  final int studentsCount;

  /// أساتذةُ الحلقة — فارغةٌ في كشف الأستاذ (يعرف نفسَه)، ومملوءةٌ في كشف المشرف.
  final List<TeacherView> teachers;

  /// بدايةُ دوام **اليوم** `HH:MM` — تتبدّل مع المواقيت في الدوام المربوط بالصلاة.
  String get shiftStartsAtLabel => shiftStartsOn(DateTime.now());

  String get teachersLabel =>
      teachers.map((teacher) => teacher.fullName).join(' · ');
}

/// من أين جاءت الحالة المعروضة أمام الطالب — تمييزٌ يراه الأستاذ فيعرف ما التزم
/// به الخادمُ فعلاً وما لم يغادر جهازه بعد.
enum AttendanceOrigin {
  /// قيمةٌ اقترحها التطبيق ولم يقلها أحد: «حاضر» افتراضاً، أو «غائب بعذر» لمن يغطّيه
  /// إذنٌ مقبول — نظير ما يزرعه `OpenAttendanceSession` على الخادم.
  suggested,

  /// سجّلها الأستاذ على هذا الجهاز وما زالت في الطابور.
  pending,

  /// وصلت من الخادم في `sync/pull`.
  synced,
}

/// تسميعٌ مسجَّل في الجلسة كما يُعرض ويُصحَّح — متزامناً كان أو مسودّةً محلية.
///
/// [uuid] هو ما يُصحَّح به ويُحذف: يولّده هذا الجهاز عند التسجيل، فيبقى المرجع
/// نفسه قبل المزامنة وبعدها ([API.md §6](../../../../../docs/API.md)).
class RecitationEntry {
  const RecitationEntry({
    required this.uuid,
    required this.type,
    required this.grade,
    required this.fromSurah,
    required this.fromAyah,
    required this.toSurah,
    required this.toAyah,
    required this.juz,
    required this.notes,
    required this.points,
    required this.pending,
    this.curriculumItemId,
    this.item,
  });

  final String uuid;
  final RecitationType type;
  final RecitationGrade? grade;

  /// سورتا المدى القرآني — و`null` لتسميع حديثٍ أو متن، فمداه رقمان داخل [item].
  final int? fromSurah;

  /// أوّلُ آيةٍ — أو أوّلُ حديثٍ أو بيتٍ في تسميع [item].
  final int fromAyah;
  final int? toSurah;
  final int toAyah;
  final int? juz;
  final String? notes;

  /// النقاط كما جمّدها الخادم — و`null` لمسودّةٍ لم تصله بعد، فهو من يحسبها.
  final double? points;

  /// مسودّةٌ في الطابور لم يؤكّدها الخادم.
  final bool pending;

  /// بندُ الحديث أو المتن المسمَّع — و`null` للقرآن.
  final int? curriculumItemId;
  final RecitationItem? item;

  /// قسمُ التسميع: القرآن ما لم يكن له بندُ حديثٍ أو متن.
  RecitationCategory get category => item?.category ?? RecitationCategory.quran;

  /// «الملك 1–30» أو «الملك 20 – القلم 5» أو «الأربعون النبوية (1) 5–9».
  String get rangeLabel {
    if (fromSurah == null) {
      return '${item?.name ?? '—'} $fromAyah–$toAyah';
    }

    return fromSurah == toSurah
        ? '${Quran.name(fromSurah!)} $fromAyah–$toAyah'
        : '${Quran.name(fromSurah!)} $fromAyah – ${Quran.name(toSurah ?? fromSurah!)} $toAyah';
  }
}

/// منحةُ نقاطٍ في الجلسة كما تُعرض وتُصحَّح — نظير [RecitationEntry].
class PointEntry {
  const PointEntry({
    required this.uuid,
    required this.points,
    required this.reason,
    required this.note,
    required this.pending,
  });

  final String uuid;
  final double points;
  final PointsReason reason;
  final String? note;
  final bool pending;
}

/// صفٌّ في كشف التفقّد: الطالب، وحالتُه، ومصدرُ تلك الحالة، وما سُجّل له في الجلسة.
class RosterEntry {
  const RosterEntry({
    required this.studentId,
    required this.studentUuid,
    required this.fullName,
    String? shortName,
    this.photoPath,
    required this.status,
    required this.origin,
    required this.lateMinutes,
    this.lateMinutesOverride,
    required this.note,
    this.notePolarity,
    required this.recordedAt,
    this.recitations = const [],
    this.points = const [],
    this.hasRecentBadge = false,
  }) : shortName = shortName ?? fullName;

  final int studentId;
  final String studentUuid;
  final String fullName;

  /// الاسمُ والكنية بلا اسم الأب — ما يُعرض في كشف التفقّد ([displayNames]).
  final String shortName;

  /// الاسمُ المعروض لكلّ طالبٍ في الكشف: الاسمُ والكنية، إلا من شاركه فيهما غيرُه في
  /// الحلقة نفسها فيُعرض ثلاثياً — فلا يلتبس أخوان أو ابنا عمّ في الكشف.
  static Map<int, String> displayNames(Iterable<RosterEntry> roster) {
    final seen = <String, int>{};
    for (final entry in roster) {
      seen.update(entry.shortName, (count) => count + 1, ifAbsent: () => 1);
    }

    return {
      for (final entry in roster)
        entry.studentId:
            (seen[entry.shortName] ?? 0) > 1 ? entry.fullName : entry.shortName,
    };
  }

  /// مسارُ صورة الطالب على الخادم — `null` فتظهر الأيقونةُ الافتراضية.
  final String? photoPath;

  /// م.10.4 — نال وساماً في الأيام السبعة المنتهية بيوم الجلسة: وسامٌ صغير بجانب اسمه في الكشف.
  final bool hasRecentBadge;
  final AttendanceStatus status;
  final AttendanceOrigin origin;

  /// الرقم المعروض: محسوباً محلياً بـ[LateMinutes]، أو مصحَّحاً بيد الأستاذ.
  /// `null` لحالةٍ غير «متأخر».
  final int? lateMinutes;

  /// الرقم الذي كتبه الأستاذ بيده — و`null` يعني «احسبه أنت».
  ///
  /// التمييز عن [lateMinutes] هو العقد نفسه: `late_minutes` حقلٌ **اختياري
  /// ومقصودٌ تركُه فارغاً** ليحسبه `TakeAttendance` من بداية الدوام، والقيمةُ
  /// المرسَلة صراحةً تغلب المحسوبة ([API.md §6](../../../../../docs/API.md)).
  /// فإرسالُ الرقم المعروض دائماً يعني تجميدَ حسابٍ محليٍّ محلَّ حساب الخادم.
  final int? lateMinutesOverride;

  final String? note;

  /// نوعُ [note]: ثناءٌ أو تنبيه، و`null` لملاحظةٍ مجرّدة — ولا معنى له بلا ملاحظة.
  final NotePolarity? notePolarity;

  final DateTime? recordedAt;

  /// تسميعات الطالب ونقاطه في هذه الجلسة — تُعرض تحت اسمه ويُنقر عليها لتصحيحها.
  final List<RecitationEntry> recitations;

  final List<PointEntry> points;

  /// ما سُجّل للطالب في الجلسة ولا يقع إلا بحضوره — فلا يُعلَّم غائباً قبل حذفه،
  /// كما لا يُسجَّل شيءٌ منه لغائب ([AttendanceStatus.isAbsence]).
  List<String> get presenceRecords => [
    if (note != null) 'الملاحظة',
    if (recitations.isNotEmpty) 'التسميع',
    if (points.isNotEmpty) 'النقاط',
  ];

  RosterEntry copyWith({
    AttendanceStatus? status,
    AttendanceOrigin? origin,
    int? lateMinutes,
    int? lateMinutesOverride,
    bool clearLateMinutes = false,
    String? note,
    NotePolarity? notePolarity,
    bool clearNote = false,
    bool clearNotePolarity = false,
    DateTime? recordedAt,
  }) {
    return RosterEntry(
      studentId: studentId,
      studentUuid: studentUuid,
      fullName: fullName,
      shortName: shortName,
      photoPath: photoPath,
      status: status ?? this.status,
      origin: origin ?? this.origin,
      // `clearLateMinutes` يُسقط القديم، وما مُرّر معه هو الجديد — لا يُمحى معه.
      lateMinutes: clearLateMinutes ? lateMinutes : (lateMinutes ?? this.lateMinutes),
      lateMinutesOverride: clearLateMinutes
          ? lateMinutesOverride
          : (lateMinutesOverride ?? this.lateMinutesOverride),
      note: clearNote ? null : (note ?? this.note),
      notePolarity: clearNote || clearNotePolarity
          ? null
          : (notePolarity ?? this.notePolarity),
      recordedAt: recordedAt ?? this.recordedAt,
      recitations: recitations,
      points: points,
    );
  }
}

/// صفُّ أستاذٍ في كشف تفقّد الأساتذة — نظير [RosterEntry] وأخصرُ منه.
///
/// وأقصرُ بثلاثة أشياء عمداً: لا تسميعَ ولا نقاطَ (هي للطالب)، ولا `recordedAt`
/// يُرسَل (العقدُ لا يحمله فلا حسمَ تعارض)، ولا حالةً «مقترحة» — الأستاذُ الذي لم
/// يُسجَّل حضورُه لا يُفترض حاضراً، بخلاف الطالب: الخادمُ يزرع صفوفَ الطلاب عند
/// فتح الجلسة ولا يزرع صفوفَ الأساتذة.
class TeacherRosterEntry {
  const TeacherRosterEntry({
    required this.teacherId,
    required this.teacherUuid,
    required this.fullName,
    required this.roleLabel,
    required this.status,
    required this.recorded,
    required this.pending,
    this.lateMinutes,
    this.note,
  });

  final int teacherId;
  final String teacherUuid;
  final String fullName;
  final String roleLabel;
  final AttendanceStatus status;

  /// هل سُجّل له حضورٌ فعلاً؟ — و`false` تعني أن [status] قيمةُ نموذجٍ لا حكمٌ وقع.
  final bool recorded;

  /// كتابةٌ على هذا الجهاز لم يؤكّدها الخادم بعد.
  final bool pending;

  final int? lateMinutes;
  final String? note;

  TeacherRosterEntry copyWith({
    AttendanceStatus? status,
    int? lateMinutes,
    bool clearLateMinutes = false,
    String? note,
    bool clearNote = false,
  }) {
    return TeacherRosterEntry(
      teacherId: teacherId,
      teacherUuid: teacherUuid,
      fullName: fullName,
      roleLabel: roleLabel,
      status: status ?? this.status,
      recorded: true,
      pending: true,
      lateMinutes: clearLateMinutes ? lateMinutes : (lateMinutes ?? this.lateMinutes),
      note: clearNote ? null : (note ?? this.note),
    );
  }
}

/// حالةُ جلسةِ يومٍ واحد لحلقة واحدة، مركَّبةً من الصفوف المتزامنة فوقها المسودّة المحلية.
class SessionView {
  const SessionView({
    required this.circle,
    required this.date,
    required this.serverUuid,
    required this.localUuid,
    required this.status,
    required this.roster,
    this.teacherRoster = const [],
  });

  final CircleView circle;
  final DateTime date;

  /// معرّف الجلسة كما يعرفه الخادم — `null` ما لم تصل بعد في `sync/pull`.
  final String? serverUuid;

  /// المعرّف الذي ولّده هذا الجهاز حين فتحها بلا شبكة.
  final String? localUuid;

  /// `draft` \| `completed` \| `locked` \| `null` لجلسةٍ لم تُفتح بعد.
  final String? status;

  final List<RosterEntry> roster;

  /// كشفُ أساتذة الحلقة — فارغٌ في تطبيق الأستاذ، فهو لا يتفقّدهم.
  final List<TeacherRosterEntry> teacherRoster;

  bool get exists => status != null;

  bool get completed => status == 'completed';

  /// المقفلةُ نهائيّةٌ لا يعدّلها أحد — ولا يعيد فتحَها أحد.
  bool get locked => status == 'locked';

  /// هل يقبل هذا الكشفُ تحريراً **من هذا المستخدم**؟
  ///
  /// نقلٌ حرفيّ لِـ`editable()` في شاشة اللوحة، وبنفس الترتيب:
  ///
  /// | الحالة | الحكم |
  /// |---|---|
  /// | مقفلة | **لا** لأحد — القفل قرارٌ نهائي |
  /// | مكتملة | لحاملِ `attendance.amend` وحده |
  /// | مسودّة أو لم تُفتح | نعم |
  ///
  /// 🔄 **م.6.4: صارت تقرأ الصلاحية بدل أن تفترض الأستاذ.** كانت `editable` تحرّم
  /// المكتملةَ على الجميع لأن التطبيق الوحيد كان تطبيقَ الأستاذ وهو لا يملك
  /// `attendance.amend`. والآن الفرقُ بين السطحين **ما يملكه فاتحُهما** لا نسخةُ
  /// البرنامج: المشرفُ يصحّح المكتملةَ من الديسكتوب، والأستاذُ لا — لا لأن شيفرةً
  /// تمنعه بل لأن الصلاحيةَ ليست في لقطته. وهو نفسُ الحكم الذي يطبّقه الخادم في
  /// `SyncPush::assertPermitted`، فما يُصفّ هنا لا يُرفض بعد ساعات
  /// ([SYNC-PROTOCOL.md §6](../../../../../docs/SYNC-PROTOCOL.md)).
  bool editableBy({required bool canAmend}) => switch (status) {
    'locked' => false,
    'completed' => canAmend,
    _ => true,
  };

  /// هل هذا الحفظُ **تصحيحٌ رجعي**؟ — أي: يقع على جلسةٍ أُكملت.
  ///
  /// وهو ما يُرفع في `amend` إلى `sync/push`، فيحرسه الخادمُ بالصلاحية نفسِها.
  bool get isAmendment => completed;

  bool get hasPendingRows =>
      roster.any((entry) => entry.origin == AttendanceOrigin.pending);

  int countOf(AttendanceStatus status) =>
      roster.where((entry) => entry.status == status).length;
}

/// سطرٌ في سجل الجلسات.
class SessionLogEntry {
  const SessionLogEntry({
    required this.uuid,
    required this.circleName,
    required this.date,
    required this.status,
    required this.present,
    required this.absent,
    required this.late,
    required this.excused,
  });

  final String uuid;
  final String circleName;
  final DateTime date;
  final String status;
  final int present;
  final int absent;
  final int late;
  final int excused;

  int get total => present + absent + late + excused;
}

/// ملفّ الطالب كما يبنيه العميل محلياً — الإحصاءات مشتقّة تُحسب هنا لا تُنقل
/// عبر الشبكة ([SYNC-PROTOCOL.md §7](../../../../../docs/SYNC-PROTOCOL.md)).
/// ما يعرفه الأستاذ عن طالبه سوى حضوره وتسميعه — من صفّ الطالب ووليّيه وواصفاته في drift.
class StudentDetails {
  const StudentDetails({
    this.birthDate,
    this.gradeLevel,
    this.phone,
    this.address,
    this.studentJob,
    this.familyMembersCount,
    this.healthStatus,
    this.familyHealthStatus,
    this.notes,
    this.registrationDate,
    this.father,
    this.mother,
    this.memorizedJuz = const [],
    this.currentJuz,
    this.otherMemorized = const [],
    this.customFields = const {},
  });

  final DateTime? birthDate;
  final String? gradeLevel;
  final String? phone;
  final String? address;
  final String? studentJob;
  final int? familyMembersCount;
  final String? healthStatus;
  final String? familyHealthStatus;
  final String? notes;
  final DateTime? registrationDate;
  final ParentInfo? father;
  final ParentInfo? mother;

  /// أرقامُ الأجزاء المحفوظة، تنازلياً كما تُحفظ عادةً (30، 29…).
  final List<int> memorizedJuz;

  /// الجزءُ الذي يُحفظ الآن — الجاري الأكثرُ تقدّماً، أو `null`.
  final int? currentJuz;

  /// محفوظاتٌ من غير القرآن (الأربعون النووية، تحفة الأطفال…).
  final List<String> otherMemorized;

  /// عنوانُ الواصفة ← قيمتُها.
  final Map<String, String> customFields;

  /// عمرُه بالسنوات اليوم.
  int? ageOn(DateTime today) {
    final born = birthDate;

    if (born == null) {
      return null;
    }

    final birthdayPassed =
        today.month > born.month ||
        (today.month == born.month && today.day >= born.day);

    return today.year - born.year - (birthdayPassed ? 0 : 1);
  }
}

/// أحدُ الوالدين كما يراه الأستاذ.
class ParentInfo {
  const ParentInfo({
    required this.name,
    this.phone,
    this.occupation,
    this.isAlive = true,
  });

  final String name;
  final String? phone;
  final String? occupation;
  final bool isAlive;
}

class StudentProfile {
  const StudentProfile({
    required this.studentId,
    required this.uuid,
    required this.fullName,
    this.photoPath,
    required this.registrationNo,
    required this.attendance,
    required this.recitations,
    required this.points,
    this.details = const StudentDetails(),
    this.recitationItems = const {},
    this.behavior = const StudentBehavior(),
  });

  final int studentId;
  final String uuid;
  final String fullName;
  final String? photoPath;
  final String? registrationNo;
  final List<StudentAttendanceEntry> attendance;
  final List<RecitationRow> recitations;

  /// بنودُ الحديث والمتون بمفاتيحها — بها يُقرأ تسميعٌ بلا سورة: «الأربعون النبوية (1) 5–9».
  final Map<int, RecitationItem> recitationItems;

  /// مدى صفٍّ من [recitations] كما يُقرأ — قرآناً أو حديثاً أو متناً، و`null` لصفٍّ بلا مدى.
  String? rangeOf(RecitationRow row) {
    final item = recitationItems[row.curriculumItemId];

    if (row.fromSurah == null && item != null) {
      return '${item.name} ${row.fromAyah ?? ''}–${row.toAyah ?? ''}';
    }

    if (row.fromSurah == null || row.toSurah == null) {
      return null;
    }

    return '${Quran.name(row.fromSurah!)} ${row.fromAyah ?? ''} '
        '← ${Quran.name(row.toSurah!)} ${row.toAyah ?? ''}';
  }
  final List<StudentPointRow> points;

  /// من هو: عمرُه وصفُّه وأهلُه ووضعُه الصحي ومحفوظاتُه — ليعرفه أستاذه.
  final StudentDetails details;

  /// الجانبُ السلوكي بالشكل الذي يقرؤه وليُّ الأمر (`StudentBehavior`).
  final StudentBehavior behavior;

  int countOf(AttendanceStatus status) =>
      attendance.where((entry) => entry.status == status).length;

  double get totalPoints =>
      points.fold<double>(0, (sum, row) => sum + row.points) +
      recitations.fold<double>(0, (sum, row) => sum + row.points);

  /// نسبةُ حضوره — و🔄 **م.6.6: صارت تستدعي [AttendanceRate] بدل نسخةٍ ثانية
  /// من المعادلة**. كانت مكتوبةً هنا بيدها منذ م.5.3، وكانت م.6.6 ستضيف ثلاث
  /// نسخٍ أخرى (الداشبورد وتقريرُ اليوم وترتيبُ الدوام) — وهو نفسُ ما دفع
  /// `App\Support\AttendanceRate` إلى الوجود خادمياً حين بلغت ثلاثةَ مواضع.
  ///
  /// و`null` تبقى هنا حين **لا شيءَ يُقاس** (كشفٌ فارغ، أو كلُّهم غائبون بعذر):
  /// التمييزُ بين ذلك و«قِيس فكان صفراً» يقع عند المستدعي لا في المعادلة.
  double? get attendanceRate {
    if (attendance.length - countOf(AttendanceStatus.excused) <= 0) {
      return null;
    }

    return AttendanceRate.percent(
      present: countOf(AttendanceStatus.present),
      late: countOf(AttendanceStatus.late),
      excused: countOf(AttendanceStatus.excused),
      total: attendance.length,
    );
  }
}

class StudentAttendanceEntry {
  const StudentAttendanceEntry({
    required this.date,
    required this.status,
    required this.lateMinutes,
    required this.note,
  });

  final DateTime date;
  final AttendanceStatus status;
  final int? lateMinutes;
  final String? note;
}
