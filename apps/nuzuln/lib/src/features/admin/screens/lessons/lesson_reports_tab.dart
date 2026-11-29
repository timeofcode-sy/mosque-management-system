import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_ui/mousqe_ui.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:printing/printing.dart';

import '../../di/app_scope.dart';
import '../../reports/report_fonts.dart';
import '../../reports/report_image.dart';
import '../../reports/report_logo.dart';

/// ✅ م.12.6 — تقريرُ حضور الدروس الجماعية في مدّة: لدرسٍ أو تصنيفٍ أو للكلّ، بنسبة حضور كلّ طالب — من المخزن،
/// ويُطبع PDF أو يُشارك صورة.
class LessonReportsTab extends StatefulWidget {
  const LessonReportsTab({super.key});

  @override
  State<LessonReportsTab> createState() => _LessonReportsTabState();
}

class _LessonReportsTabState extends State<LessonReportsTab> {
  DateTime _from = DateTime(DateTime.now().year, DateTime.now().month);
  DateTime _to = DateTime.now();
  int? _lessonId;
  int? _categoryId;

  Future<void> _pick({required bool end}) async {
    final picked = await showDatePicker(
      context: context,
      initialDate: end ? _to : _from,
      firstDate: DateTime(2024),
      lastDate: DateTime.now().add(const Duration(days: 365)),
    );

    if (picked != null) {
      setState(() => end ? _to = picked : _from = picked);
    }
  }

  String _scope(List<LessonView> lessons, List<LessonCategoryRow> categories) {
    for (final lesson in lessons) {
      if (lesson.id == _lessonId) return lesson.title;
    }
    for (final category in categories) {
      if (category.id == _categoryId) return 'تصنيف «${category.name}»';
    }
    return 'كل الدروس';
  }

  void _print(LessonReport report, String scope) {
    final deps = AppScope.of(context);

    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => Scaffold(
        appBar: AppBar(title: const Text('تقرير الدروس الجماعية')),
        body: PdfPreview(
          canDebug: false,
          canChangeOrientation: false,
          canChangePageFormat: false,
          pdfFileName: 'lessons-report.pdf',
          actions: [
            PdfPreviewAction(
              icon: const NzIcon(NzIcons.image, semanticLabel: 'حفظ صورة'),
              onPressed: (context, build, format) => ReportImage.export(
                ScaffoldMessenger.of(context),
                pdf: Future.value(build(format)),
                baseName: 'lessons-report',
              ),
            ),
          ],
          build: (format) async {
            final snapshot = deps.session.snapshot;

            return (await _document(
              report: report,
              scope: scope,
              fonts: await ReportFonts.load(),
              instituteName: snapshot?.institute.name ?? 'المعهد',
              logo: await ReportLogo.of(deps.media, snapshot?.institute),
            ))
                .save();
          },
        ),
      ),
    ));
  }

  Future<pw.Document> _document({
    required LessonReport report,
    required String scope,
    required ReportFonts fonts,
    required String instituteName,
    pw.ImageProvider? logo,
  }) async {
    final document = pw.Document(theme: fonts.theme, title: 'تقرير الدروس الجماعية');
    const statuses = [AttendanceStatus.present, AttendanceStatus.late, AttendanceStatus.excused, AttendanceStatus.absent];
    const labels = ['حاضر', 'متأخر', 'معذور', 'غائب'];

    pw.Widget table(List<String> headers, List<List<String>> rows) => pw.TableHelper.fromTextArray(
          headers: headers,
          data: rows,
          headerStyle: pw.TextStyle(font: fonts.bold, fontSize: 9),
          cellStyle: const pw.TextStyle(fontSize: 9),
          headerDecoration: const pw.BoxDecoration(color: PdfColor.fromInt(0xFFF1EEE6)),
          cellAlignment: pw.Alignment.centerRight,
          headerAlignment: pw.Alignment.centerRight,
        );

    document.addPage(pw.MultiPage(
      pageFormat: PdfPageFormat.a4,
      textDirection: pw.TextDirection.rtl,
      margin: const pw.EdgeInsets.all(28),
      header: (context) => pw.Row(
        children: [
          pw.Expanded(
            child: pw.Column(
              crossAxisAlignment: pw.CrossAxisAlignment.start,
              children: [
                pw.Text('تقرير حضور الدروس الجماعية', style: pw.TextStyle(font: fonts.display, fontSize: 18)),
                pw.Text('$scope · ${formatLongDate(_from, withWeekday: false)} — ${formatLongDate(_to, withWeekday: false)}',
                    style: const pw.TextStyle(fontSize: 10)),
              ],
            ),
          ),
          if (logo != null) pw.Image(logo, height: 40) else pw.Text(instituteName),
        ],
      ),
      build: (context) => [
        pw.SizedBox(height: 12),
        pw.Text('المواعيد', style: pw.TextStyle(font: fonts.bold, fontSize: 12)),
        pw.SizedBox(height: 4),
        table(['التاريخ', 'الدرس', ...labels], [
          for (final session in report.sessions)
            [formatLongDate(session.date, withWeekday: false), session.lesson, for (final status in statuses) '${session.counts[status] ?? 0}'],
        ]),
        pw.SizedBox(height: 14),
        pw.Text('الطلاب', style: pw.TextStyle(font: fonts.bold, fontSize: 12)),
        pw.SizedBox(height: 4),
        table(['الطالب', 'الحلقة', ...labels, 'النسبة'], [
          for (final row in report.students)
            [row.name, row.circle, for (final status in statuses) '${row.count(status)}', '${row.rate}%'],
        ]),
      ],
    ));

    return document;
  }

  @override
  Widget build(BuildContext context) {
    final lessons = AppScope.of(context).lessons;

    return StreamBuilder<List<LessonView>>(
      stream: lessons.watchLessons(),
      builder: (context, lessonsSnapshot) => StreamBuilder<List<LessonCategoryRow>>(
        stream: lessons.watchCategories(),
        builder: (context, categoriesSnapshot) {
          final allLessons = lessonsSnapshot.data ?? const <LessonView>[];
          final categories = categoriesSnapshot.data ?? const <LessonCategoryRow>[];

          return FutureBuilder<LessonReport>(
            key: ValueKey('$_from|$_to|$_lessonId|$_categoryId|${allLessons.length}'),
            future: lessons.report(from: _from, to: _to, lessonId: _lessonId, categoryId: _categoryId),
            builder: (context, snapshot) {
              final report = snapshot.data;

              return ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      OutlinedButton(onPressed: () => _pick(end: false), child: Text('من ${formatLongDate(_from, withWeekday: false)}')),
                      OutlinedButton(onPressed: () => _pick(end: true), child: Text('إلى ${formatLongDate(_to, withWeekday: false)}')),
                      DropdownButton<int?>(
                        value: _categoryId,
                        hint: const Text('كل التصنيفات'),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('كل التصنيفات')),
                          for (final category in categories) DropdownMenuItem<int?>(value: category.id, child: Text(category.name)),
                        ],
                        onChanged: (value) => setState(() => _categoryId = value),
                      ),
                      DropdownButton<int?>(
                        value: _lessonId,
                        hint: const Text('كل الدروس'),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('كل الدروس')),
                          for (final lesson in allLessons) DropdownMenuItem<int?>(value: lesson.id, child: Text(lesson.title)),
                        ],
                        onChanged: (value) => setState(() => _lessonId = value),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  if (report == null)
                    const Center(child: CircularProgressIndicator())
                  else if (report.students.isEmpty)
                    Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text('لا حضورَ مسجَّلاً في هذه المدّة.', textAlign: TextAlign.center, style: TextStyle(color: context.nz.inkMuted)),
                    )
                  else ...[
                    Text('${report.sessions.length} موعداً · ${report.students.length} طالباً', style: Theme.of(context).textTheme.titleSmall),
                    const SizedBox(height: 8),
                    for (final row in report.students)
                      Card(
                        child: ListTile(
                          title: Text(row.name),
                          subtitle: Text(
                            '${row.circle} · حاضر ${row.count(AttendanceStatus.present)} · متأخر ${row.count(AttendanceStatus.late)} · '
                            'معذور ${row.count(AttendanceStatus.excused)} · غائب ${row.count(AttendanceStatus.absent)}',
                          ),
                          trailing: Text('${row.rate}%', style: Theme.of(context).textTheme.titleMedium),
                        ),
                      ),
                    const SizedBox(height: 12),
                    FilledButton.icon(
                      onPressed: () => _print(report, _scope(allLessons, categories)),
                      icon: const NzIcon(NzIcons.printer, size: 20),
                      label: const Text('طباعة التقرير'),
                    ),
                  ],
                ],
              );
            },
          );
        },
      ),
    );
  }
}
