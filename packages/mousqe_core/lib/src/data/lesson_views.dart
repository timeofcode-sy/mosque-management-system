import '../models/enums.dart';

/// ✅ م.12.3 — ما تعرضه شاشاتُ الدروس الجماعية، مبنيّاً من المخزن المحلي ([LessonRepository]).

/// درسٌ جماعيّ بتصنيفه وجمهوره.
class LessonView {
  const LessonView({
    required this.id,
    required this.uuid,
    required this.title,
    required this.forWholeInstitute,
    this.includeUnassigned = true,
    required this.weekly,
    required this.startsOn,
    required this.isActive,
    this.endsOn,
    this.weekdays = const [],
    this.startTime,
    this.endTime,
    this.categoryId,
    this.categoryUuid,
    this.categoryName,
    this.categoryColor,
    this.presenterName,
    this.location,
    this.circleIds = const [],
    this.circleUuids = const [],
    this.circleNames = const [],
    this.points,
  });

  final int id;
  final String uuid;
  final String title;

  /// `audience = institute` — وإلا فالحلقاتُ في [circleIds].
  final bool forWholeInstitute;

  /// درسُ المعهد كلِّه يضمّ الطلابَ بلا حلقةٍ أيضاً.
  final bool includeUnassigned;

  /// `schedule = weekly` — وإلا فهو لمرة واحدة في [startsOn].
  final bool weekly;
  final DateTime startsOn;
  final DateTime? endsOn;

  /// أيامُ الأسبوع بترقيم الخادم (0 = الأحد).
  final List<int> weekdays;
  final String? startTime;
  final String? endTime;
  final bool isActive;
  final int? categoryId;
  final String? categoryUuid;
  final String? categoryName;
  final String? categoryColor;
  final String? presenterName;
  final String? location;
  final List<int> circleIds;
  final List<String> circleUuids;
  final List<String> circleNames;

  /// نقاطُ الدرس الخاصة إن خالف إعدادَ المعهد.
  final Map<String, double>? points;

  /// هل للدرس موعدٌ في ذلك اليوم؟ — نظيرُ `Lesson::occursOn` في الخادم.
  bool occursOn(DateTime date) {
    final day = DateTime(date.year, date.month, date.day);
    final start = DateTime(startsOn.year, startsOn.month, startsOn.day);

    if (!weekly) {
      return day == start;
    }

    if (day.isBefore(start)) {
      return false;
    }

    if (endsOn != null &&
        day.isAfter(DateTime(endsOn!.year, endsOn!.month, endsOn!.day))) {
      return false;
    }

    // DateTime.weekday: الاثنين 1 … الأحد 7، والخادم: الأحد 0.
    return weekdays.contains(day.weekday % 7);
  }

  String get audienceLabel =>
      forWholeInstitute ? 'كل المعهد' : circleNames.join('، ');
}

/// موعدٌ في يومٍ بعينه بأرقامه — بطاقةُ «دروس اليوم».
class LessonDayView {
  const LessonDayView({
    required this.lesson,
    required this.date,
    required this.audience,
    required this.recorded,
    required this.present,
    this.status,
  });

  final LessonView lesson;
  final DateTime date;

  /// `draft` | `completed` | `locked` | `null` (لم يُفتح بعد).
  final String? status;
  final int audience;
  final int recorded;

  /// الحاضرون والمتأخرون.
  final int present;
}

/// طالبٌ في كشف الموعد: من الجمهور أو ضيفٌ سُجّل.
class LessonRosterEntry {
  const LessonRosterEntry({
    required this.studentId,
    required this.studentUuid,
    required this.fullName,
    required this.guest,
    this.registrationNo,
    this.circleName,
    this.status,
    this.lateMinutes,
    this.pending = false,
  });

  final int studentId;
  final String studentUuid;
  final String fullName;
  final String? registrationNo;
  final String? circleName;

  /// من خارج جمهور الدرس.
  final bool guest;

  /// `null` = لم يُسجَّل بعد.
  final AttendanceStatus? status;
  final int? lateMinutes;

  /// كُتب على هذا الجهاز ولم يُحسم على الخادم بعد.
  final bool pending;
}

/// موعدُ درسٍ بكشفه وأرقامه — شاشةُ التسجيل.
class LessonSessionView {
  const LessonSessionView({
    required this.lesson,
    required this.date,
    required this.entries,
    this.sessionUuid,
    this.status,
  });

  final LessonView lesson;
  final DateTime date;
  final String? sessionUuid;

  /// `draft` | `completed` | `locked` | `null`.
  final String? status;
  final List<LessonRosterEntry> entries;

  bool get locked => status == 'locked';

  bool get completed => status == 'completed' || locked;

  int count(AttendanceStatus status) =>
      entries.where((entry) => entry.status == status).length;

  int get unrecorded => entries.where((entry) => entry.status == null).length;

  LessonRosterEntry? entryFor(int studentId) {
    for (final entry in entries) {
      if (entry.studentId == studentId) {
        return entry;
      }
    }

    return null;
  }
}

/// طالبٌ في نتائج البحث.
class LessonStudentHit {
  const LessonStudentHit({
    required this.studentId,
    required this.studentUuid,
    required this.fullName,
    this.registrationNo,
    this.circleName,
  });

  final int studentId;
  final String studentUuid;
  final String fullName;
  final String? registrationNo;
  final String? circleName;
}

/// نتيجةُ تسجيلٍ بالمسح أو البحث — يعرضها الشريطُ السفلي.
class LessonRecordResult {
  const LessonRecordResult({
    required this.fullName,
    required this.status,
    this.lateMinutes,
    this.repeated = false,
    this.guest = false,
  });

  final String fullName;
  final AttendanceStatus status;
  final int? lateMinutes;

  /// سُجّل من قبل في هذا الموعد — لا يتغيّر شيء.
  final bool repeated;
  final bool guest;
}

/// ✅ م.12.6 — تقريرُ حضور الدروس في مدّة — نظيرُ `LessonReportQuery` في الخادم.
class LessonReport {
  const LessonReport({required this.sessions, required this.students});

  final List<LessonReportSession> sessions;
  final List<LessonReportStudent> students;

  int total(AttendanceStatus status) => students.fold(0, (sum, row) => sum + row.count(status));
}

class LessonReportSession {
  const LessonReportSession({required this.date, required this.lesson, required this.counts});

  final DateTime date;
  final String lesson;
  final Map<AttendanceStatus, int> counts;
}

class LessonReportStudent {
  const LessonReportStudent({required this.name, required this.circle, required this.counts});

  final String name;
  final String circle;
  final Map<AttendanceStatus, int> counts;

  int count(AttendanceStatus status) => counts[status] ?? 0;

  int get total => counts.values.fold(0, (sum, value) => sum + value);

  /// الحاضرُ والمتأخّرُ من المجموع، بالمئة.
  int get rate => total == 0 ? 0 : ((count(AttendanceStatus.present) + count(AttendanceStatus.late)) * 100 / total).round();
}
