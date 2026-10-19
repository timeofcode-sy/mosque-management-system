import 'package:drift/drift.dart';

import '../api/api_client.dart';
import '../db/database.dart';
import 'circle_repository.dart';
import 'snapshot_store.dart';

/// سبرُ جزءٍ كما يعرضه تبويبُ «الاختبارات» في تطبيق الأستاذ.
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

/// طالبٌ يُختار للسبر — من حلقات الأستاذ في المخزن المحلي، فتُملأ القائمةُ بلا شبكة.
class ExamStudent {
  const ExamStudent({required this.uuid, required this.name, required this.circleName});

  final String uuid;
  final String name;
  final String circleName;
}

/// سجلُّ السبر: يُقرأ ويُكتب بالشبكة (`/teacher/exams`)، ويُحفظ آخرُ ما قُرئ لقطةً تُعرض دون اتصال.
///
/// ولا يمرّ بطابور المزامنة: العلامةُ تعلّم الجزءَ محفوظاً في ملفّ الطالب، ويحسن أن يرى الأستاذُ
/// نجاحَ الحفظ أو رفضَه في لحظته.
class TeacherExamsRepository {
  TeacherExamsRepository({
    required AppDatabase db,
    required ApiClient apiClient,
    required CircleRepository circles,
  })  : _db = db,
        _snapshots = SnapshotStore(db),
        _apiClient = apiClient,
        _circles = circles;

  final AppDatabase _db;
  final SnapshotStore _snapshots;
  final ApiClient _apiClient;
  final CircleRepository _circles;

  /// أحدثُ ما سُبر في حلقات الأستاذ، أو سجلُّ طالبٍ بعينه.
  Future<Snapshot<List<JuzExamEntry>>> exams({String? studentUuid}) {
    return _snapshots.read(
      key: studentUuid == null ? 'teacher_exams' : 'teacher_exams_$studentUuid',
      fetch: () async => (await _apiClient.teacherExams(studentUuid)).data,
      decode: (json) => [
        for (final row in json['data'] as List<dynamic>? ?? const [])
          JuzExamEntry.fromJson((row as Map).cast<String, dynamic>()),
      ],
    );
  }

  Future<JuzExamEntry> record({
    required String studentUuid,
    required int juz,
    required int score,
    DateTime? examinedOn,
    String? notes,
  }) async {
    final response = await _apiClient.storeTeacherExam({
      'student_uuid': studentUuid,
      'juz': juz,
      'score': score,
      if (examinedOn != null) 'examined_on': _isoDate(examinedOn),
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
    });

    return JuzExamEntry.fromJson(
      ((response.data as Map)['data'] as Map).cast<String, dynamic>(),
    );
  }

  /// طلابُ حلقات الأستاذ المسجَّلون الآن، مرتّبين بالاسم.
  Future<List<ExamStudent>> students(String teacherUuid) async {
    final circles = await _circles.loadCircles(teacherUuid);
    final names = {for (final circle in circles) circle.id: circle.circleName};

    if (names.isEmpty) {
      return const [];
    }

    final rows = await (_db.select(_db.enrollments).join([
      innerJoin(_db.students, _db.students.id.equalsExp(_db.enrollments.studentId)),
    ])
          ..where(
            _db.enrollments.courseCircleId.isIn(names.keys) &
                _db.enrollments.status.equals('active') &
                _db.enrollments.leftOn.isNull(),
          ))
        .get();

    final students = [
      for (final row in rows)
        ExamStudent(
          uuid: row.readTable(_db.students).uuid,
          name: [
            row.readTable(_db.students).firstName,
            row.readTable(_db.students).fatherName,
            row.readTable(_db.students).familyName,
          ].where((part) => part.trim().isNotEmpty).join(' '),
          circleName: names[row.readTable(_db.enrollments).courseCircleId] ?? '',
        ),
    ]..sort((a, b) => a.name.compareTo(b.name));

    return students;
  }

  static String _isoDate(DateTime value) =>
      '${value.year.toString().padLeft(4, '0')}-'
      '${value.month.toString().padLeft(2, '0')}-'
      '${value.day.toString().padLeft(2, '0')}';
}
