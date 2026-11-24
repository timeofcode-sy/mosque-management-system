/// ✅ م.11.8b — تقريرُ مصنّفٍ رفعه المديرُ إلى معهده: ما سيُضاف (أو أُضيف)، وأخطاؤه إن رُفض، وتنبيهاتُه.
///
/// المصنّفُ المرفوض تقريرٌ لا استثناء: الخادم يعيده بـ200 وأخطائه، فتعرضها الشاشةُ كلَّها بمواضعها.
class WorkbookImportReport {
  const WorkbookImportReport({
    required this.errors,
    required this.warnings,
    required this.counts,
    required this.imported,
  });

  factory WorkbookImportReport.fromJson(Map<String, dynamic> json) => WorkbookImportReport(
        errors: [for (final error in (json['errors'] as List? ?? const [])) '$error'],
        warnings: [for (final warning in (json['warnings'] as List? ?? const [])) '$warning'],
        counts: [
          for (final row in (json['counts'] as List? ?? const []))
            if (row is Map) (label: '${row['label']}', count: (row['count'] as num?)?.toInt() ?? 0),
        ],
        imported: json['imported'] == true,
      );

  final List<String> errors;
  final List<String> warnings;
  final List<({String label, int count})> counts;

  /// كُتب فعلاً — لا في التحقّق، ولا حين رُفض.
  final bool imported;

  bool get isValid => errors.isEmpty;
}
