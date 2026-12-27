import 'package:mousqe_core/mousqe_core.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;

import 'report_brand.dart';
import 'report_fonts.dart';

// ألوانُ الهوية v3 للورق (tokens.json): الحبر والنحاس وسطوح الضباب والحدّ.
const _ink = PdfColor.fromInt(0xFF0E2420);
const _inkMuted = PdfColor.fromInt(0xFF4D605A);
const _bronze = PdfColor.fromInt(0xFFD6BC9C);
const _mist = PdfColor.fromInt(0xFFF3F5F2);
const _sunken = PdfColor.fromInt(0xFFE6ECE7);
const _line = PdfColor.fromInt(0xFFC9D3CC);

// ألوانُ الحالات (success/danger/warning/info في الهوية v3) — كما تصبغها صفحةُ الطباعة في اللوحة.
const _present = PdfColor.fromInt(0xFF1F6B4F);
const _absent = PdfColor.fromInt(0xFFA33A2A);
const _late = PdfColor.fromInt(0xFF8A5A12);
const _excused = PdfColor.fromInt(0xFF25597F);
const _primary = PdfColor.fromInt(0xFF134236);

/// صفُّ طالبٍ في كشف الحضور المطبوع: ما تعرضه اللوحةُ في الجدول نفسِه.
class DailySheetRow {
  const DailySheetRow({
    required this.name,
    required this.status,
    this.recitations = const [],
    this.points = 0,
    this.note,
  });

  final String name;
  final AttendanceStatus status;

  /// سطرٌ لكل تسميع: «حفظ: النبأ 1–40».
  final List<String> recitations;

  /// مجموعُ نقاط الطالب في اليوم — صفرٌ يُكتب شرطة.
  final double points;

  /// الملاحظة، ودقائقُ التأخّر داخلَها («تأخّر 12 دقيقة · …»).
  final String? note;
}

/// بناءُ مستندَي التقرير — ✅ م.6.6، **من الجهاز لا من الخادم**.
///
/// ### 🔑 لماذا يُبنى المستندُ هنا لا تُطلب صفحةُ طباعةٍ من الخادم؟
///
/// لأن الشرطَ في [APPS-FEATURES.md §4.2](../../../../../docs/APPS-FEATURES.md)
/// البند 7 هو أن يُطبع **والشبكةُ مقطوعة**. واللوحةُ تطبع من الخادم لأنها فيه؛
/// والديسكتوبُ يجلس في مسجدٍ قد لا يكون فيه إنترنت أصلاً، وتقريرُ اليوم يُطلب
/// آخرَ الحصّة لا آخرَ الأسبوع.
///
/// **وأرقامُه أرقامُ اللوحة نفسُها** لأنها تمرّ بـ`AttendanceRate` و
/// `PointsSettings` — لا لأن الشاشةَ حرصت، بل لأن المعادلةَ والقيمَ في موضعٍ
/// واحدٍ لكل سطح ([CHECKPOINT-PHASE-6.6.MD §3](../../../../../docs/checkpoints/CHECKPOINT-PHASE-6.6.MD)).
///
/// **وشكلُه شكلُ صفحة الطباعة في اللوحة:** الترويسةُ (شعارا نزلاً والمعهد بمستوى واحد، والتاريخ تحت الخطّ النحاسي)
/// والجدولُ والتذييلُ — فما يخرج من الهاتف هو ما يخرج من الموقع.
///
/// **ولا ويدجت فلاتر واحدة هنا:** `pw` عالمٌ آخر — فالبناءُ دالّةٌ صرفٌ تأخذ
/// نموذجاً وتعيد بايتات، تُختبَر بلا شجرةٍ ولا نافذة.
class ReportDocuments {
  const ReportDocuments._();

  /// تقريرُ يومٍ واحد لحلقة — نظير `reports/circle-daily` في اللوحة بترتيبه وأعمدته: ترويسةٌ بشعاري النظام والمعهد
  /// بمستوى واحد، ثم العنوانُ والتاريخ، فبياناتُ اليوم، فبطاقاتُ الأعداد، فكشفُ الحضور، فالقوائم والتوقيعان.
  static Future<pw.Document> daily({
    required CircleDailyReport report,
    required ReportFonts fonts,
    required String instituteName,
    List<DailySheetRow> rows = const [],
    pw.ImageProvider? instituteLogo,
    String? institutePhone,
    DateTime? generatedOn,
    String? shiftTime,
  }) async {
    final document = pw.Document(theme: fonts.theme);
    final now = generatedOn ?? DateTime.now();

    document.addPage(
      // `MultiPage`: كشفُ حلقةٍ بأربعين طالباً لا يسع صفحةً، والتذييلُ يتكرّر في كل صفحة كما في الطباعة من اللوحة.
      pw.MultiPage(
        pageFormat: PdfPageFormat.a4,
        // 🔑 الاتجاهُ يُعلَن مرّةً على الصفحة: `pdf` يعيد تشكيل العربية ويعكس
        // ترتيبَ الأسطر بناءً عليه. وبدونه يخرج النصُّ **مقلوباً حرفاً حرفاً**
        // — وهو خطأٌ يُقرأ ولا يُرمى، فلا يكشفه إلا من ينظر في الورقة.
        textDirection: pw.TextDirection.rtl,
        margin: const pw.EdgeInsets.fromLTRB(34, 34, 34, 20),
        footer: (context) => _footer(instituteName: instituteName, institutePhone: institutePhone),
        build: (context) => [
          _header(
            instituteName: instituteName,
            instituteLogo: instituteLogo,
            title: 'تقريرُ التفقّد اليومي',
            // وقتُ الدوام ذلك اليوم — يتبدّل مع المواقيت في الدوام المربوط بالصلاة.
            subtitle: [report.circleName, report.shiftName, ?shiftTime].join(' · '),
            generatedOn: now,
          ),
          pw.SizedBox(height: 10),
          _meta({
            'اليوم': _weekday(report.date),
            'التاريخ': _date(report.date),
            'الهجري': HijriDate.long(report.date),
            'الدورة': report.courseName,
            'الأستاذ': report.teachersLabel,
            'القاعة': report.room,
            'الترتيب اليومي': report.rank?.toString(),
            'الترتيب الكلي': report.overallRank?.toString(),
          }),
          pw.SizedBox(height: 14),
          _statCards(report),
          pw.SizedBox(height: 16),
          if (!report.exists)
            pw.Text(
              'لم تُفتح جلسةُ تفقّدٍ لهذه الحلقة في هذا التاريخ.',
              style: const pw.TextStyle(fontSize: 11, color: _inkMuted),
            )
          else ...[
            pw.Text('كشف الحضور', style: pw.TextStyle(fontSize: 15, fontWeight: pw.FontWeight.bold, color: _ink)),
            pw.SizedBox(height: 6),
            _attendanceTable(rows),
            pw.SizedBox(height: 14),
            // التوقيعان مع ما قبلهما: صفحةٌ ثانية فيها سطرا توقيعٍ وحدهما ورقةٌ ضائعة.
            if (rows.length <= 40)
              pw.Inseparable(
                child: pw.Column(
                  crossAxisAlignment: pw.CrossAxisAlignment.stretch,
                  children: [_namesBoxes(report), pw.SizedBox(height: 20), _signatures()],
                ),
              )
            else ...[_namesBoxes(report), pw.SizedBox(height: 20), _signatures()],
          ],
        ],
      ),
    );

    return document;
  }

  /// تقريرُ نقاطِ حلقةٍ في مدى تواريخ — نظير `BuildCirclePointsReport`.
  static Future<pw.Document> points({
    required PointsReport report,
    required ReportFonts fonts,
    required String instituteName,
    pw.ImageProvider? instituteLogo,
    String? institutePhone,
    DateTime? generatedOn,
  }) async {
    final document = pw.Document(theme: fonts.theme);

    document.addPage(
      // `MultiPage` لا `Page`: حلقةٌ بأربعين طالباً لا تسع صفحةً واحدة، وقصُّ
      // الذيل يعني تقريرَ ترتيبٍ بلا نصفِه الأسفل.
      pw.MultiPage(
        pageFormat: PdfPageFormat.a4,
        textDirection: pw.TextDirection.rtl,
        margin: const pw.EdgeInsets.fromLTRB(34, 34, 34, 20),
        footer: (context) => _footer(instituteName: instituteName, institutePhone: institutePhone),
        build: (context) => [
          _header(
            instituteName: instituteName,
            instituteLogo: instituteLogo,
            title: 'تقريرُ النقاط',
            subtitle: '${report.circleName} · ${report.shiftName} · '
                '${_date(report.from)} ← ${_date(report.to)}',
            generatedOn: generatedOn ?? DateTime.now(),
          ),
          pw.SizedBox(height: 12),
          pw.TableHelper.fromTextArray(
            headerDecoration: const pw.BoxDecoration(color: _sunken),
            border: pw.TableBorder.all(color: _line, width: 0.5),
            headerStyle: pw.TextStyle(fontWeight: pw.FontWeight.bold, fontSize: 10, color: _inkMuted),
            cellStyle: const pw.TextStyle(fontSize: 10),
            cellAlignment: pw.Alignment.center,
            // 🔄 1.1.0 — الأعمدةُ مقلوبة: «#» و«الطالب» من اليمين، والمجموعُ آخرُها من اليسار.
            // م.10.5 — والمكتبةُ مصدرٌ سادس، و✅ م.12.6 الدروسُ الجماعية سابع، فصارت الأعمدةُ عشرة.
            cellAlignments: {8: pw.Alignment.centerRight},
            columnWidths: {
              for (var column = 0; column < 10; column++) column: const pw.FlexColumnWidth(1),
              8: const pw.FlexColumnWidth(2.6),
              9: const pw.FixedColumnWidth(24),
            },
            headers: const [
              '#',
              'الطالب',
              'القرآن',
              'الحديث',
              'المتون',
              'الحضور',
              'يدوية',
              'المكتبة',
              'الدروس',
              'المجموع',
            ].reversed.toList(),
            data: [
              for (final row in report.rows)
                [
                  '${row.rank}',
                  row.studentName,
                  _number(row.quran),
                  _number(row.hadith),
                  _number(row.mutun),
                  _number(row.attendance),
                  _number(row.manual),
                  _number(row.library),
                  _number(row.lessons),
                  _number(row.total),
                ].reversed.toList(),
            ],
          ),
          pw.SizedBox(height: 12),
          pw.Text(
            'مجموعُ الحلقة: ${_number(report.total)}',
            style: pw.TextStyle(fontWeight: pw.FontWeight.bold),
          ),
          pw.SizedBox(height: 8),
          // شرحٌ في الورقة لا في رأس القارئ: من يقرأ عموداً بصفرٍ يجب أن يعرف
          // أهو «لا نقاط» أم «لم يصل بعد».
          pw.Text(
            'نقاطُ التسميع والمناهج كما حسبها الخادم؛ ونقاطُ الحضور محسوبةٌ بقيم '
            'المعهد. وتسميعٌ لم يصل الخادمَ بعد لا نقاطَ له حتى تكتمل المزامنة.',
            style: const pw.TextStyle(fontSize: 8, color: _inkMuted),
          ),
        ],
      ),
    );

    return document;
  }

  /// 🔄 1.1.0 — التقريرُ المخصّص من الخادم: جدولٌ واحد للمعهد كلّه، أو قسمٌ لكل حلقة بعنوانها عند التجميع.
  /// والأعمدةُ أعمدةُ نوعه كما أعادها الخادم، وعمودُ الترتيب آخرُها مظلَّلاً — كصفحة الطباعة في اللوحة.
  static Future<pw.Document> custom({
    required CustomReport report,
    required ReportFonts fonts,
    required String instituteName,
    pw.ImageProvider? instituteLogo,
    String? institutePhone,
    DateTime? generatedOn,
  }) async {
    final document = pw.Document(theme: fonts.theme);
    final type = CustomReportCriteria.types[report.type] ?? report.type;
    final entity = CustomReportCriteria.entities[report.entity] ?? report.entity;
    final sortIndex = report.columns.indexWhere((column) => column.key == report.sortKey);
    final leading = 2 + (report.showsCircle || report.showsShift ? 1 : 0);
    final width = leading + report.columns.length;

    // `TableHelper` يصفّ الأعمدةَ من اليسار ولو كانت الصفحةُ من اليمين، فتُقلب: «#» أوّلُها من اليمين كما يُقرأ،
    // وعمودُ الترتيب آخرُها من اليسار.
    List<String> rtl(List<String> cells) => cells.reversed.toList();
    final sortColumn = width - 1 - (leading + sortIndex);
    final nameColumn = width - 2;

    pw.Widget table(ReportSection section) => pw.TableHelper.fromTextArray(
          headerDecoration: const pw.BoxDecoration(color: _sunken),
          border: pw.TableBorder.all(color: _line, width: 0.5),
          headerStyle: pw.TextStyle(fontWeight: pw.FontWeight.bold, fontSize: 9, color: _inkMuted),
          cellStyle: const pw.TextStyle(fontSize: 9),
          cellAlignment: pw.Alignment.center,
          cellAlignments: {nameColumn: pw.Alignment.centerRight},
          columnWidths: {
            for (var column = 0; column < width; column++) column: const pw.FlexColumnWidth(1),
            nameColumn: const pw.FlexColumnWidth(2.6),
            // الحلقةُ أو الدوامُ اسمٌ لا رقم: عرضُ عمود الأرقام يكسره سطرين أو ثلاثة.
            if (report.showsCircle || report.showsShift) width - 3: const pw.FlexColumnWidth(2),
            width - 1: const pw.FixedColumnWidth(24),
          },
          cellDecoration: (index, data, rowNum) => index == sortColumn && rowNum > 0
              ? const pw.BoxDecoration(color: _sunken)
              : const pw.BoxDecoration(),
          headers: rtl([
            '#',
            report.entity == 'circles' ? 'الحلقة' : 'الطالب',
            if (report.showsCircle) 'الحلقة',
            if (report.showsShift) 'الدوام',
            for (final column in report.columns) column.label,
          ]),
          data: [
            for (final (index, row) in section.rows.indexed)
              rtl([
                '${index + 1}',
                row.name,
                if (report.showsCircle) row.circle ?? '—',
                if (report.showsShift) row.shift ?? '—',
                for (final column in report.columns)
                  '${_trimmed((row.values[column.key] ?? 0).toDouble())}${column.unit}',
              ]),
          ],
        );

    document.addPage(
      pw.MultiPage(
        pageFormat: PdfPageFormat.a4,
        textDirection: pw.TextDirection.rtl,
        margin: const pw.EdgeInsets.fromLTRB(34, 34, 34, 20),
        footer: (context) => _footer(instituteName: instituteName, institutePhone: institutePhone),
        build: (context) => [
          _header(
            instituteName: instituteName,
            instituteLogo: instituteLogo,
            title: 'تقريرُ $type — $entity',
            subtitle: [
              ?report.course,
              '${_date(report.from)} ← ${_date(report.to)}',
              CustomReportCriteria.sorts[report.sort] ?? report.sort,
              CustomReportCriteria.groups[report.group] ?? report.group,
            ].join(' · '),
            generatedOn: generatedOn ?? DateTime.now(),
          ),
          pw.SizedBox(height: 12),
          if (report.isEmpty)
            pw.Text('لا بياناتَ لهذه المعايير.', style: const pw.TextStyle(color: _inkMuted))
          else
            for (final section in report.sections) ...[
              if (report.group == 'circle') ...[
                pw.SizedBox(height: 8),
                pw.Text(
                  section.shift == null ? section.title : '${section.title} · ${section.shift}',
                  style: pw.TextStyle(fontWeight: pw.FontWeight.bold, fontSize: 12),
                ),
                pw.SizedBox(height: 6),
              ],
              table(section),
              pw.SizedBox(height: 8),
            ],
        ],
      ),
    );

    return document;
  }

  // ------------------------------------------------------------ القطع

  /// الورق الرسمي (`letterhead-a4` في الهوية): شعارُ نزلاً يمينَ الرأس وشعارُ المعهد يسارَه بالارتفاع نفسه، ثم خطٌّ
  /// نحاسيّ، ثم العنوانُ بالكوفي (Reem Kufi للعناوين فقط) وتاريخُ الإصدار في الجهة المقابلة — كما في صفحة الطباعة.
  ///
  /// شعارُ المعهد يحمل اسمَه فلا يُكرَّر نصّاً بجانبه؛ ومعهدٌ بلا شعارٍ (أو بلا شبكةٍ تجلبه) يظهر باسمه.
  static pw.Widget _header({
    required String instituteName,
    required String title,
    required String subtitle,
    required DateTime generatedOn,
    pw.ImageProvider? instituteLogo,
  }) {
    const logoHeight = 54.0;
    final hijri = HijriDate.long(generatedOn);

    return pw.Column(
      crossAxisAlignment: pw.CrossAxisAlignment.start,
      children: [
        pw.Row(
          mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
          crossAxisAlignment: pw.CrossAxisAlignment.center,
          children: [
            pw.SvgImage(svg: reportLockupSvg, height: logoHeight),
            if (instituteLogo != null)
              pw.Image(instituteLogo, height: logoHeight, fit: pw.BoxFit.contain)
            else
              pw.Text(
                instituteName,
                style: pw.TextStyle(fontSize: 14, fontWeight: pw.FontWeight.bold, color: _ink),
              ),
          ],
        ),
        pw.SizedBox(height: 8),
        pw.Container(height: 1.5, color: _bronze),
        pw.SizedBox(height: 10),
        pw.Row(
          mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
          crossAxisAlignment: pw.CrossAxisAlignment.start,
          children: [
            pw.Column(
              crossAxisAlignment: pw.CrossAxisAlignment.start,
              children: [
                pw.Text(title, style: pw.TextStyle(fontSize: 21, fontWeight: pw.FontWeight.bold, color: _ink)),
                pw.SizedBox(height: 2),
                pw.Text(subtitle, style: const pw.TextStyle(fontSize: 11, color: _inkMuted)),
              ],
            ),
            pw.Column(
              crossAxisAlignment: pw.CrossAxisAlignment.end,
              children: [
                // الأرقامُ اللاتينية تُكتب يساراً-ليميناً داخل السطر العربي، وإلا انقلب `2026-10-20` إلى `20-10-2026`.
                pw.Row(
                  mainAxisSize: pw.MainAxisSize.min,
                  children: [
                    pw.Text('التاريخ:', style: const pw.TextStyle(fontSize: 9, color: _inkMuted)),
                    pw.SizedBox(width: 3),
                    pw.Text(
                      _date(generatedOn),
                      style: const pw.TextStyle(fontSize: 9, color: _inkMuted),
                      textDirection: pw.TextDirection.ltr,
                    ),
                  ],
                ),
                if (hijri != null) pw.Text(hijri, style: const pw.TextStyle(fontSize: 9, color: _inkMuted)),
              ],
            ),
          ],
        ),
      ],
    );
  }

  /// بياناتُ اليوم: أربعةُ أعمدةٍ في صفّين، والفارغُ شرطة.
  static pw.Widget _meta(Map<String, String?> facts) {
    final entries = facts.entries.toList();

    pw.Widget cell(MapEntry<String, String?> entry) => pw.Expanded(
      child: pw.Column(
        crossAxisAlignment: pw.CrossAxisAlignment.start,
        children: [
          pw.Text(entry.key, style: const pw.TextStyle(fontSize: 8, color: _inkMuted)),
          pw.Text(
            (entry.value == null || entry.value!.isEmpty) ? '—' : entry.value!,
            style: pw.TextStyle(fontSize: 10.5, fontWeight: pw.FontWeight.bold, color: _ink),
          ),
        ],
      ),
    );

    return pw.Column(
      children: [
        for (var start = 0; start < entries.length; start += 4)
          pw.Padding(
            padding: const pw.EdgeInsets.only(bottom: 6),
            child: pw.Row(
              crossAxisAlignment: pw.CrossAxisAlignment.start,
              children: [for (final entry in entries.skip(start).take(4)) cell(entry)],
            ),
          ),
      ],
    );
  }

  /// خمسُ بطاقات: حاضر · غائب · متأخّر · غائب بعذر · النسبة.
  static pw.Widget _statCards(CircleDailyReport report) {
    final breakdown = report.breakdown;

    pw.Widget card(String label, String value, PdfColor tone) => pw.Expanded(
      child: pw.Container(
        margin: const pw.EdgeInsets.symmetric(horizontal: 3),
        padding: const pw.EdgeInsets.symmetric(vertical: 8),
        decoration: pw.BoxDecoration(
          border: pw.Border.all(color: _line, width: 0.6),
          borderRadius: pw.BorderRadius.circular(5),
        ),
        child: pw.Column(
          children: [
            pw.Text(label, style: const pw.TextStyle(fontSize: 8.5, color: _inkMuted)),
            pw.SizedBox(height: 3),
            pw.Text(value, style: pw.TextStyle(fontSize: 17, fontWeight: pw.FontWeight.bold, color: tone)),
          ],
        ),
      ),
    );

    return pw.Row(
      children: [
        card('حاضر', '${breakdown.present}', _present),
        card('غائب', '${breakdown.absent}', _absent),
        card('متأخّر', '${breakdown.late}', _late),
        card('غائب بعذر', '${breakdown.excused}', _excused),
        card('النسبة', _percent(report.rate), _primary),
      ],
    );
  }

  /// كشفُ الحضور: الطالب · الحالة · التسميعات · النقاط · الملاحظة — بالأعمدة نفسِها التي في اللوحة.
  static pw.Widget _attendanceTable(List<DailySheetRow> rows) {
    const bodyStyle = pw.TextStyle(fontSize: 9, color: _ink);

    pw.Widget cell(pw.Widget child) => pw.Container(
      alignment: pw.Alignment.centerRight,
      padding: const pw.EdgeInsets.symmetric(horizontal: 5, vertical: 5),
      child: child,
    );

    pw.Widget head(String text) => cell(
      pw.Text(text, style: pw.TextStyle(fontSize: 9, fontWeight: pw.FontWeight.bold, color: _ink)),
    );

    PdfColor toneOf(AttendanceStatus status) => switch (status) {
      AttendanceStatus.present => _present,
      AttendanceStatus.absent => _absent,
      AttendanceStatus.late => _late,
      AttendanceStatus.excused => _excused,
    };

    final sorted = [...rows]..sort((a, b) => a.name.compareTo(b.name));

    // 🔄 1.1.0 — `pw.Table` يصفّ الأعمدةَ من اليسار ولو كانت الصفحةُ من اليمين، فتُقلب الأعمدةُ وعروضُها: «#» ثم
    // «الطالب» من اليمين كما يُقرأ، والملاحظةُ آخرُها من اليسار.
    const widths = [
      pw.FixedColumnWidth(22),
      pw.FlexColumnWidth(3),
      pw.FixedColumnWidth(52),
      pw.FlexColumnWidth(3),
      pw.FixedColumnWidth(36),
      pw.FlexColumnWidth(2.6),
    ];

    return pw.Table(
      border: pw.TableBorder.all(color: _line, width: 0.5),
      columnWidths: {
        for (var i = 0; i < widths.length; i++) i: widths[widths.length - 1 - i],
      },
      children: [
        pw.TableRow(
          decoration: const pw.BoxDecoration(color: _sunken),
          children: [
            head('#'),
            head('الطالب'),
            head('الحالة'),
            head('التسميعات'),
            head('النقاط'),
            head('ملاحظة'),
          ].reversed.toList(),
        ),
        for (var i = 0; i < sorted.length; i++)
          pw.TableRow(
            verticalAlignment: pw.TableCellVerticalAlignment.middle,
            children: <pw.Widget>[
              cell(pw.Text('${i + 1}', style: bodyStyle)),
              cell(pw.Text(sorted[i].name, style: bodyStyle)),
              cell(
                pw.Text(
                  _statusWord[sorted[i].status]!,
                  style: pw.TextStyle(fontSize: 9, fontWeight: pw.FontWeight.bold, color: toneOf(sorted[i].status)),
                ),
              ),
              cell(
                sorted[i].recitations.isEmpty
                    ? pw.Text('—', style: bodyStyle)
                    : pw.Column(
                        crossAxisAlignment: pw.CrossAxisAlignment.end,
                        children: [
                          for (final line in sorted[i].recitations)
                            pw.Text(line, style: const pw.TextStyle(fontSize: 8.5, color: _ink)),
                        ],
                      ),
              ),
              // يساراً-ليميناً: النقاطُ السالبة «-8» لا «8-».
              cell(
                pw.Text(
                  sorted[i].points == 0 ? '—' : _number(sorted[i].points),
                  style: bodyStyle,
                  textDirection: pw.TextDirection.ltr,
                ),
              ),
              cell(pw.Text((sorted[i].note ?? '').isEmpty ? '—' : sorted[i].note!, style: bodyStyle)),
            ].reversed.toList(),
          ),
      ],
    );
  }

  /// أسماءُ الغائبين والمتأخّرين والغائبين بعذر في صناديق — الصندوقُ الخالي لا يُرسم، كما في اللوحة.
  static pw.Widget _namesBoxes(CircleDailyReport report) {
    final boxes = [
      for (final status in [AttendanceStatus.absent, AttendanceStatus.late, AttendanceStatus.excused])
        if ((report.names[status] ?? const []).isNotEmpty) (status, report.names[status]!),
    ];

    if (boxes.isEmpty) {
      return pw.SizedBox();
    }

    pw.Widget box((AttendanceStatus, List<String>) entry) => pw.Container(
      padding: const pw.EdgeInsets.all(8),
      decoration: pw.BoxDecoration(
        border: pw.Border.all(color: _line, width: 0.6),
        borderRadius: pw.BorderRadius.circular(5),
      ),
      child: pw.Column(
        crossAxisAlignment: pw.CrossAxisAlignment.start,
        children: [
          pw.Text(
            '${statusLabels[entry.$1]} (${entry.$2.length})',
            style: pw.TextStyle(fontSize: 10, fontWeight: pw.FontWeight.bold, color: _ink),
          ),
          pw.SizedBox(height: 2),
          pw.Text(entry.$2.join('، '), style: const pw.TextStyle(fontSize: 9, color: _inkMuted)),
        ],
      ),
    );

    return pw.Wrap(
      spacing: 10,
      runSpacing: 10,
      children: [
        for (final entry in boxes) pw.SizedBox(width: 244, child: box(entry)),
      ],
    );
  }

  static pw.Widget _signatures() {
    pw.Widget line(String label) => pw.Expanded(
      child: pw.Padding(
        padding: const pw.EdgeInsets.symmetric(horizontal: 14),
        child: pw.Column(
          crossAxisAlignment: pw.CrossAxisAlignment.start,
          children: [
            pw.Text(label, style: const pw.TextStyle(fontSize: 10, color: _inkMuted)),
            pw.SizedBox(height: 26),
            pw.Container(height: 0.6, color: _ink),
          ],
        ),
      ),
    );

    return pw.Row(children: [line('توقيع الأستاذ'), line('توقيع المشرف')]);
  }

  /// تذييلُ الورق: شريطٌ بلون الضباب تحت خطٍّ نحاسيّ — اسمُ المعهد وهاتفُه يميناً، واسمُ النظام ونطاقُه يساراً.
  static pw.Widget _footer({required String instituteName, String? institutePhone}) => pw.Container(
    margin: const pw.EdgeInsets.only(top: 8),
    padding: const pw.EdgeInsets.symmetric(horizontal: 8, vertical: 6),
    decoration: const pw.BoxDecoration(
      color: _mist,
      border: pw.Border(top: pw.BorderSide(color: _bronze, width: 1.5)),
    ),
    child: pw.Row(
      mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
      children: [
        pw.Row(
          children: [
            pw.Text(instituteName, style: const pw.TextStyle(fontSize: 8, color: _inkMuted)),
            if (institutePhone != null && institutePhone.isNotEmpty) ...[
              pw.SizedBox(width: 10),
              pw.Text(
                institutePhone,
                style: const pw.TextStyle(fontSize: 8, color: _inkMuted),
                textDirection: pw.TextDirection.ltr,
              ),
            ],
          ],
        ),
        pw.Row(
          children: [
            pw.Text('نزلاً · نظام إدارة الحلقات', style: const pw.TextStyle(fontSize: 8, color: _inkMuted)),
            pw.SizedBox(width: 8),
            pw.Text(
              'nuzuln.com',
              style: const pw.TextStyle(fontSize: 8, color: _inkMuted),
              textDirection: pw.TextDirection.ltr,
            ),
          ],
        ),
      ],
    ),
  );

  static String _percent(double? value) => value == null ? '—' : '${value.toStringAsFixed(1)}%';

  /// «66.7» لا «66.70»، و«4.5» لا «4.50» — أرقامُ التقرير المخصّص كما تعرضها اللوحة.
  static String _trimmed(double value) {
    final fixed = _number(value);

    return fixed.contains('.') ? fixed.replaceFirst(RegExp(r'\.?0+$'), '') : fixed;
  }

  static String _number(double value) =>
      value == value.roundToDouble() ? '${value.round()}' : value.toStringAsFixed(2);

  /// `2026-10-20` — كما تطبعه اللوحة (ISO بأرقامٍ لاتينية).
  static String _date(DateTime value) =>
      '${value.year}-${value.month.toString().padLeft(2, '0')}-'
      '${value.day.toString().padLeft(2, '0')}';

  static const _weekdays = ['الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد'];

  /// `DateTime.weekday` يبدأ بالاثنين = 1.
  static String _weekday(DateTime value) => _weekdays[value.weekday - 1];
}

/// تسمياتُ الحالات جمعاً — في صناديق الأسماء.
const Map<AttendanceStatus, String> statusLabels = {
  AttendanceStatus.present: 'الحاضرون',
  AttendanceStatus.late: 'المتأخّرون',
  AttendanceStatus.absent: 'الغائبون',
  AttendanceStatus.excused: 'الغائبون بعذر',
};

/// حالةُ الطالب كلمةً مفردة — في خلية الجدول.
const Map<AttendanceStatus, String> _statusWord = {
  AttendanceStatus.present: 'حاضر',
  AttendanceStatus.late: 'متأخّر',
  AttendanceStatus.absent: 'غائب',
  AttendanceStatus.excused: 'غائب بعذر',
};
