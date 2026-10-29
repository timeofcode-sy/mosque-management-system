import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

/// 🔄 1.1.0 — التقريرُ المخصّص والإحصائياتُ كما يعيدهما الخادم (`ReportQuery` و`StatsQuery`).
void main() {
  test('a custom report reads its columns, sections and rows', () {
    final report = CustomReport.fromJson({
      'entity': 'students',
      'type': 'attendance',
      'sort': 'asc',
      'group': 'circle',
      'from': '2026-10-24',
      'to': '2026-10-30',
      'course': 'دورة 1447',
      'sort_key': 'rate',
      'columns': [
        {'key': 'present', 'label': 'حاضر'},
        {'key': 'rate', 'label': 'نسبة الحضور', 'unit': '%'},
      ],
      'groups': [
        {
          'title': 'حلقة الفاروق',
          'shift': 'الصباحي',
          'rows': [
            {
              'name': 'أحمد',
              'circle': 'حلقة الفاروق',
              'shift': 'الصباحي',
              'values': {'present': 3, 'rate': 75.5},
            },
          ],
        },
      ],
    });

    expect(report.columns.last.unit, '%');
    expect(report.sections.single.title, 'حلقة الفاروق');
    expect(report.sections.single.rows.single.values['rate'], 75.5);
    expect(report.showsCircle, isFalse, reason: 'المجموعُ بالحلقة يحمل الحلقةَ في عنوانه');
    expect(report.isEmpty, isFalse);
  });

  test('the criteria send a custom range only with its dates', () {
    const week = CustomReportCriteria();
    expect(week.toQuery().containsKey('from'), isFalse);

    final custom = week.copyWith(
      range: 'custom',
      from: DateTime(2026, 10, 1),
      to: DateTime(2026, 10, 9),
    );
    expect(custom.toQuery()['from'], '2026-10-01');
    expect(custom.toQuery()['to'], '2026-10-09');
    expect(custom == week.copyWith(range: 'custom', from: DateTime(2026, 10, 1), to: DateTime(2026, 10, 9)), isTrue);
  });

  test('a day without a session is unmeasured on the stats curve, not zero', () {
    final board = StatsBoard.fromJson({
      'from': '2026-10-24',
      'to': '2026-10-30',
      'unit': '%',
      'rows': [
        {'name': 'حلقة الفاروق', 'value': 90},
      ],
      'breakdown': {'present': 4, 'late': 1},
      'trend': [
        {'date': '2026-10-29', 'rate': 80.0, 'sessions': 2},
        {'date': '2026-10-30', 'rate': 0.0, 'sessions': 0},
      ],
    });

    expect(board.rows.single.value, 90.0);
    expect(board.breakdown['absent'], 0);
    expect(board.trend.first.rate, 80.0);
    expect(board.trend.last.rate, isNull);
  });
}
