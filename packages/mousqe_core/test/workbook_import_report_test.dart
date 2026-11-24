import 'package:flutter_test/flutter_test.dart';
import 'package:mousqe_core/mousqe_core.dart';

/// ✅ م.11.8b — تقريرُ المصنّف كما يعيده `POST /admin/institute/workbook/import`: المرفوضُ تقريرٌ بأخطائه لا استثناء.
void main() {
  test('a checked workbook reads its counts and is valid', () {
    final report = WorkbookImportReport.fromJson({
      'errors': <String>[],
      'warnings': ['الطالب «قيصر» بلا وليّ أمر.'],
      'counts': [
        {'label': 'الحلقات', 'count': 3},
        {'label': 'الطلاب', 'count': 4},
      ],
      'imported': false,
    });

    expect(report.isValid, isTrue);
    expect(report.imported, isFalse);
    expect(report.counts.map((row) => '${row.label}=${row.count}'), ['الحلقات=3', 'الطلاب=4']);
    expect(report.warnings, hasLength(1));
  });

  test('a refused workbook lists every error and imported nothing', () {
    final report = WorkbookImportReport.fromJson({
      'errors': ['الحلقة «الإمام النووي» موجودةٌ أصلاً.', 'الطلاب سطر 3: الاسم مطلوب.'],
      'imported': false,
    });

    expect(report.isValid, isFalse);
    expect(report.errors, hasLength(2));
    expect(report.counts, isEmpty);
  });
}
