import '../api/api_client.dart';

/// ✅ م.12.4 — إدارةُ الدروس الجماعية من برنامج الإدارة: عبر REST كالمكتبة (`/admin/lessons`)، والصفوفُ تعود
/// إلى الجهاز بالسحب فتظهر في [LessonRepository]. والمعرّفاتُ uuid.
class LessonsAdminRepository {
  LessonsAdminRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  /// نقاطُ حالات الحضور في إعداد المعهد، والتصنيفاتُ بعدد دروسها.
  Future<LessonsAdminOverview> overview() async {
    final data = _data(await _api.lessonsOverview());

    return LessonsAdminOverview(
      points: _points(data['settings']),
      categories: [
        for (final row in (data['categories'] as List<dynamic>? ?? const []))
          LessonCategoryRef.fromJson((row as Map).cast<String, dynamic>()),
      ],
    );
  }

  Future<Map<String, double>> savePoints(Map<String, double> points) async =>
      _points(_data(await _api.updateLessonSettings({'points': points})));

  Future<void> saveCategory({String? uuid, required String name, String? color}) async {
    final body = <String, dynamic>{'name': name, 'color': ?color};

    await (uuid == null ? _api.storeLessonCategory(body) : _api.updateLessonCategory(uuid, body));
  }

  Future<void> deleteCategory(String uuid) => _api.deleteLessonCategory(uuid);

  /// يحفظ الدرس. [form] بمفاتيح `/admin/lessons` نفسها (`title`، `category_uuid`، `audience`، `circle_uuids`،
  /// `schedule`، `starts_on`، `ends_on`، `weekdays`، `start_time`، `end_time`، `points`، `is_active`…).
  Future<void> saveLesson({String? uuid, required Map<String, dynamic> form}) async {
    await (uuid == null ? _api.storeLesson(form) : _api.updateLesson(uuid, form));
  }

  Future<void> deleteLesson(String uuid) => _api.deleteLesson(uuid);

  static Map<String, double> _points(dynamic settings) {
    final points = settings is Map ? settings['points'] : null;

    return {
      for (final status in const ['present', 'late', 'excused', 'absent'])
        status: points is Map && points[status] is num ? (points[status] as num).toDouble() : 0,
    };
  }

  static Map<String, dynamic> _data(dynamic response) {
    final body = response is Map ? response : (response as dynamic).data;
    final data = body is Map ? body['data'] : null;

    return data is Map ? data.cast<String, dynamic>() : const {};
  }
}

class LessonsAdminOverview {
  const LessonsAdminOverview({required this.points, required this.categories});

  final Map<String, double> points;
  final List<LessonCategoryRef> categories;
}

class LessonCategoryRef {
  const LessonCategoryRef({required this.uuid, required this.name, this.color, this.lessonsCount = 0});

  factory LessonCategoryRef.fromJson(Map<String, dynamic> json) => LessonCategoryRef(
        uuid: json['uuid'] as String,
        name: json['name'] as String? ?? '',
        color: json['color'] as String?,
        lessonsCount: (json['lessons_count'] as num?)?.toInt() ?? 0,
      );

  final String uuid;
  final String name;
  final String? color;
  final int lessonsCount;
}

/// ✅ م.12.4 — سجلُّ الطالب في الدروس الجماعية كما يقرؤه هو ووليُّ أمره (`/student/me/lessons`).
class StudentLessonsRecord {
  const StudentLessonsRecord({required this.summary, required this.points, required this.records});

  factory StudentLessonsRecord.fromJson(Map<String, dynamic> json) => StudentLessonsRecord(
        summary: {
          for (final entry in ((json['summary'] as Map?) ?? const {}).entries)
            entry.key as String: (entry.value as num).toInt(),
        },
        points: (json['points'] as num?)?.toDouble() ?? 0,
        records: [
          for (final row in (json['records'] as List<dynamic>? ?? const []))
            StudentLessonEntry.fromJson((row as Map).cast<String, dynamic>()),
        ],
      );

  final Map<String, int> summary;
  final double points;
  final List<StudentLessonEntry> records;
}

class StudentLessonEntry {
  const StudentLessonEntry({
    required this.date,
    required this.lesson,
    required this.status,
    this.category,
    this.presenter,
    this.lateMinutes,
    this.points = 0,
  });

  factory StudentLessonEntry.fromJson(Map<String, dynamic> json) => StudentLessonEntry(
        date: DateTime.tryParse(json['date'] as String? ?? '') ?? DateTime(1970),
        lesson: json['lesson'] as String? ?? '—',
        category: json['category'] as String?,
        presenter: json['presenter'] as String?,
        status: json['status'] as String? ?? 'present',
        lateMinutes: (json['late_minutes'] as num?)?.toInt(),
        points: (json['points'] as num?)?.toDouble() ?? 0,
      );

  final DateTime date;
  final String lesson;
  final String? category;
  final String? presenter;

  /// `present` | `late` | `excused` | `absent`
  final String status;
  final int? lateMinutes;
  final double points;
}
