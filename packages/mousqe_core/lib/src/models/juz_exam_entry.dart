/// سبرُ جزءٍ كما يصل من كل نقاط السجلّ (`App\Queries\JuzExamQuery::row`): تبويبُ «الاختبارات»
/// عند الأستاذ، وتحت سجلّ التسميع عند الطالب ووليّ أمره، وفي برنامج الإدارة.
class JuzExamEntry {
  const JuzExamEntry({
    required this.uuid,
    required this.studentUuid,
    required this.studentName,
    required this.juz,
    required this.score,
    required this.examinedOn,
    this.passed,
    this.notes,
    this.teacherName,
    this.circleName,
  });

  factory JuzExamEntry.fromJson(Map<String, dynamic> json) => JuzExamEntry(
        uuid: json['uuid'] as String,
        studentUuid: json['student_uuid'] as String? ?? '',
        studentName: json['student_name'] as String? ?? '',
        juz: (json['juz'] as num).toInt(),
        score: (json['score'] as num).toInt(),
        examinedOn: json['examined_on'] as String? ?? '',
        passed: json['passed'] as bool?,
        notes: json['notes'] as String?,
        teacherName: json['teacher_name'] as String?,
        circleName: json['circle_name'] as String?,
      );

  /// `{"data": [...], "pass_mark": 80}` — والغلافُ نفسُه في كل النقاط.
  static List<JuzExamEntry> listFromJson(Map<String, dynamic> json) => [
        for (final row in json['data'] as List<dynamic>? ?? const [])
          JuzExamEntry.fromJson((row as Map).cast<String, dynamic>()),
      ];

  final String uuid;
  final String studentUuid;
  final String studentName;
  final int juz;

  /// من مئة.
  final int score;

  /// `yyyy-MM-dd`.
  final String examinedOn;

  /// بعلامة النجاح الحالية في المعهد؛ `null` إن لم يُحسم.
  final bool? passed;
  final String? notes;
  final String? teacherName;
  final String? circleName;
}
