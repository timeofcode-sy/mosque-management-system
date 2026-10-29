import '../api/api_client.dart';

/// معاييرُ التقرير المخصّص (1.1.0) — بأسماء `ReportQuery` على الخادم نفسِها.
class CustomReportCriteria {
  const CustomReportCriteria({
    this.entity = 'students',
    this.type = 'attendance',
    this.range = 'week',
    this.from,
    this.to,
    this.sort = 'desc',
    this.group = 'institute',
    this.shiftUuid,
    this.courseCircleUuid,
  });

  /// `students` \| `circles`.
  final String entity;

  /// `attendance` \| `points` \| `manners` \| `recitation`.
  final String type;

  /// `week` \| `month` \| `course` \| `custom` (ومعه [from] و[to]).
  final String range;
  final DateTime? from;
  final DateTime? to;

  /// `desc` \| `asc`.
  final String sort;

  /// `institute` \| `circle` — والحلقاتُ صفوفٌ فتُجمع بالمعهد وحده.
  final String group;
  final String? shiftUuid;
  final String? courseCircleUuid;

  static const entities = {'students': 'الطلاب', 'circles': 'الحلقات'};

  static const types = {
    'attendance': 'الحضور',
    'points': 'النقاط',
    'manners': 'الأدب',
    'recitation': 'التسميع',
  };

  static const ranges = {
    'week': 'الأسبوع',
    'month': 'الشهر',
    'course': 'الدورة كاملة',
    'custom': 'مدى مخصّص',
  };

  static const sorts = {'desc': 'تنازلي', 'asc': 'تصاعدي'};

  static const groups = {
    'institute': 'المعهد كلّه',
    'circle': 'كل حلقة على حدة',
  };

  CustomReportCriteria copyWith({
    String? entity,
    String? type,
    String? range,
    DateTime? from,
    DateTime? to,
    String? sort,
    String? group,
  }) {
    return CustomReportCriteria(
      entity: entity ?? this.entity,
      type: type ?? this.type,
      range: range ?? this.range,
      from: from ?? this.from,
      to: to ?? this.to,
      sort: sort ?? this.sort,
      group: group ?? this.group,
      shiftUuid: shiftUuid,
      courseCircleUuid: courseCircleUuid,
    );
  }

  Map<String, dynamic> toQuery() => {
    'entity': entity,
    'type': type,
    'range': range,
    if (range == 'custom' && from != null) 'from': isoDate(from!),
    if (range == 'custom' && to != null) 'to': isoDate(to!),
    'sort': sort,
    'group': group,
    'shift_uuid': ?shiftUuid,
    'course_circle_uuid': ?courseCircleUuid,
  };

  @override
  bool operator ==(Object other) =>
      other is CustomReportCriteria &&
      other.entity == entity &&
      other.type == type &&
      other.range == range &&
      other.from == from &&
      other.to == to &&
      other.sort == sort &&
      other.group == group &&
      other.shiftUuid == shiftUuid &&
      other.courseCircleUuid == courseCircleUuid;

  @override
  int get hashCode => Object.hash(
    entity,
    type,
    range,
    from,
    to,
    sort,
    group,
    shiftUuid,
    courseCircleUuid,
  );

  static String isoDate(DateTime value) =>
      '${value.year.toString().padLeft(4, '0')}-'
      '${value.month.toString().padLeft(2, '0')}-'
      '${value.day.toString().padLeft(2, '0')}';
}

class ReportColumn {
  const ReportColumn({required this.key, required this.label, this.unit = ''});

  final String key;
  final String label;
  final String unit;
}

class ReportRow {
  const ReportRow({
    required this.name,
    required this.values,
    this.circle,
    this.shift,
  });

  final String name;
  final String? circle;
  final String? shift;
  final Map<String, num> values;
}

class ReportSection {
  const ReportSection({required this.title, required this.rows, this.shift});

  final String title;
  final String? shift;
  final List<ReportRow> rows;
}

/// التقريرُ المخصّص كما أعاده الخادم — `GET /admin/reports`.
class CustomReport {
  const CustomReport({
    required this.entity,
    required this.type,
    required this.sort,
    required this.group,
    required this.from,
    required this.to,
    required this.columns,
    required this.sortKey,
    required this.sections,
    this.course,
  });

  factory CustomReport.fromJson(Map<String, dynamic> json) {
    return CustomReport(
      entity: json['entity'] as String? ?? 'students',
      type: json['type'] as String? ?? 'attendance',
      sort: json['sort'] as String? ?? 'desc',
      group: json['group'] as String? ?? 'institute',
      from: DateTime.parse(json['from'] as String),
      to: DateTime.parse(json['to'] as String),
      course: json['course'] as String?,
      sortKey: json['sort_key'] as String? ?? '',
      columns: [
        for (final column in (json['columns'] as List? ?? const []).cast<Map>())
          ReportColumn(
            key: '${column['key']}',
            label: '${column['label']}',
            unit: column['unit'] as String? ?? '',
          ),
      ],
      sections: [
        for (final section in (json['groups'] as List? ?? const []).cast<Map>())
          ReportSection(
            title: '${section['title']}',
            shift: section['shift'] as String?,
            rows: [
              for (final row in (section['rows'] as List? ?? const []).cast<Map>())
                ReportRow(
                  name: '${row['name']}',
                  circle: row['circle'] as String?,
                  shift: row['shift'] as String?,
                  values: {
                    for (final entry in ((row['values'] as Map?) ?? const {}).entries)
                      '${entry.key}': entry.value is num ? entry.value as num : 0,
                  },
                ),
            ],
          ),
      ],
    );
  }

  final String entity;
  final String type;
  final String sort;
  final String group;
  final DateTime from;
  final DateTime to;
  final String? course;
  final List<ReportColumn> columns;
  final String sortKey;
  final List<ReportSection> sections;

  bool get isEmpty => sections.every((section) => section.rows.isEmpty);

  /// عمودُ الحلقة لتقرير الطلاب المجموع بالمعهد، وعمودُ الدوام لتقرير الحلقات — كما في اللوحة.
  bool get showsCircle => entity == 'students' && group == 'institute';
  bool get showsShift => entity == 'circles';
}

/// شاشةُ الإحصائيات من الخادم — `GET /admin/stats`.
class StatsBoard {
  const StatsBoard({
    required this.from,
    required this.to,
    required this.unit,
    required this.rows,
    required this.breakdown,
    required this.trend,
  });

  factory StatsBoard.fromJson(Map<String, dynamic> json) {
    final breakdown = (json['breakdown'] as Map?) ?? const {};

    return StatsBoard(
      from: DateTime.parse(json['from'] as String),
      to: DateTime.parse(json['to'] as String),
      unit: json['unit'] as String? ?? '',
      rows: [
        for (final row in (json['rows'] as List? ?? const []).cast<Map>())
          (name: '${row['name']}', value: (row['value'] as num?)?.toDouble() ?? 0),
      ],
      breakdown: {
        for (final key in const ['present', 'late', 'excused', 'absent'])
          key: (breakdown[key] as num?)?.toInt() ?? 0,
      },
      trend: [
        for (final point in (json['trend'] as List? ?? const []).cast<Map>())
          (
            date: '${point['date']}',
            // يومٌ بلا جلسة لم يُقَس، لا صفر — فلا يهبط المنحنى إلى القاع في كل عطلة.
            rate: ((point['sessions'] as num?) ?? 0) == 0
                ? null
                : (point['rate'] as num?)?.toDouble(),
            sessions: (point['sessions'] as num?)?.toInt() ?? 0,
          ),
      ],
    );
  }

  final DateTime from;
  final DateTime to;

  /// `%` أو `سطر` أو `نقطة` أو فارغ.
  final String unit;

  /// الترتيبُ كاملاً بالاتجاه المطلوب.
  final List<({String name, double value})> rows;

  /// أعدادُ حالات التفقّد في المدى.
  final Map<String, int> breakdown;
  /// بشكل `TrendDay` في `mousqe_ui` نفسِه، فيُرسم بمنحنى الحضور كما هو.
  final List<({String date, double? rate, int sessions})> trend;
}

/// 🔄 1.1.0 — التقاريرُ والإحصائياتُ من الخادم: محرّكُ اللوحة نفسُه، فلا يختلف رقمُ البرنامج عن رقمها. وتحتاج
/// اتصالاً؛ وكشفُ اليوم ونقاطُ الحلقة يبقيان من الجهاز في [StatsRepository].
class ServerReportsRepository {
  ServerReportsRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<CustomReport> loadCustomReport(CustomReportCriteria criteria) async {
    final response = await _api.adminReport(criteria.toQuery());

    return CustomReport.fromJson(_data(response.data));
  }

  Future<StatsBoard> loadStats({
    required String entity,
    required String metric,
    required String range,
    String sort = 'desc',
    DateTime? from,
    DateTime? to,
  }) async {
    final response = await _api.adminStats({
      'entity': entity,
      'metric': metric,
      'range': range,
      'sort': sort,
      if (range == 'custom' && from != null) 'from': CustomReportCriteria.isoDate(from),
      if (range == 'custom' && to != null) 'to': CustomReportCriteria.isoDate(to),
    });

    return StatsBoard.fromJson(_data(response.data));
  }

  static Map<String, dynamic> _data(Object? body) => Map<String, dynamic>.from(
    (body is Map ? body['data'] : null) as Map? ?? const {},
  );
}
