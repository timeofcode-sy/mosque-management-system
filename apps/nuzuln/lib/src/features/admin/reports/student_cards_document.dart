import 'package:mousqe_core/mousqe_core.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;

import 'report_fonts.dart';

/// بطاقةُ طالبٍ واحدة كما تُطبع.
class StudentCardData {
  const StudentCardData({required this.uuid, required this.name, this.circle, this.registrationNo});

  final String uuid;
  final String name;
  final String? circle;
  final String? registrationNo;
}

/// ✅ م.12.6 — بطاقاتُ الطلاب ذاتُ رمز QR في PDF، بتصميم صفحة اللوحة نفسه (`reports/student-cards.blade.php`):
///
/// - مقاسُ بطاقة الهوية CR80 (85.6×54 ملم)، عشرٌ في صفحة A4 بخطّ قصٍّ منقّط.
/// - شريطٌ بلون المعهد الأساسي فيه شعارُه في مربّعٍ أبيض واسمُه، ونجمةٌ ثمانيةٌ خفيفة.
/// - اسمُ الطالب بخطّ Plex العريض لا بخطّ العرض (Reem Kufi للعناوين من 26 فما فوق، وتتلاصق حروفُه في المقاس الصغير)، وحلقتُه، ورقمُ معرّفه، ورمزُ QR بلون المعهد في إطارٍ بلونه الثاني.
/// - تذييلٌ بلون المعهد الثاني: ﴿وَقُل رَّبِّ زِدْنِي عِلْمًا﴾.
///
/// يُبنى على الجهاز بلا شبكة: الأسماءُ من المخزن، والشعارُ من ذاكرة الصور.
class StudentCardsDocument {
  const StudentCardsDocument._();

  static const double _cardWidth = 85.6 * PdfPageFormat.mm;
  static const double _cardHeight = 54 * PdfPageFormat.mm;

  static Future<pw.Document> build({
    required List<StudentCardData> cards,
    required ReportFonts fonts,
    required String instituteName,
    InstituteTheme? theme,
    pw.ImageProvider? logo,
  }) async {
    final primary = _color(theme?.primary, const PdfColor.fromInt(0xFF0F5132));
    final secondary = _color(theme?.secondary, const PdfColor.fromInt(0xFFC9A227));
    final surface = _color(theme?.surface, const PdfColor.fromInt(0xFFF7F3EA));

    final document = pw.Document(theme: fonts.theme, title: 'بطاقات الطلاب — $instituteName');

    for (var start = 0; start < cards.length; start += 10) {
      final page = cards.sublist(start, (start + 10).clamp(0, cards.length));

      document.addPage(pw.Page(
        pageFormat: PdfPageFormat.a4.copyWith(
          marginLeft: 15 * PdfPageFormat.mm,
          marginRight: 15 * PdfPageFormat.mm,
          marginTop: 7 * PdfPageFormat.mm,
          marginBottom: 7 * PdfPageFormat.mm,
        ),
        textDirection: pw.TextDirection.rtl,
        build: (context) => pw.Wrap(
          spacing: 8.8 * PdfPageFormat.mm,
          runSpacing: 3 * PdfPageFormat.mm,
          children: [
            for (final card in page)
              _card(card, fonts: fonts, instituteName: instituteName, logo: logo, primary: primary, secondary: secondary, surface: surface),
          ],
        ),
      ));
    }

    if (cards.isEmpty) {
      document.addPage(pw.Page(
        textDirection: pw.TextDirection.rtl,
        build: (context) => pw.Center(child: pw.Text('لا طلاب مختارين.')),
      ));
    }

    return document;
  }

  static pw.Widget _card(
    StudentCardData card, {
    required ReportFonts fonts,
    required String instituteName,
    required pw.ImageProvider? logo,
    required PdfColor primary,
    required PdfColor secondary,
    required PdfColor surface,
  }) {
    const mm = PdfPageFormat.mm;
    const muted = PdfColor.fromInt(0xFF6B675E);

    return pw.Container(
      width: _cardWidth,
      height: _cardHeight,
      decoration: pw.BoxDecoration(
        color: surface,
        borderRadius: pw.BorderRadius.circular(3 * mm),
        border: pw.Border.all(color: const PdfColor.fromInt(0xFFC8C3B8), width: 0.4, style: pw.BorderStyle.dashed),
      ),
      child: pw.ClipRRect(
        horizontalRadius: 3 * mm,
        verticalRadius: 3 * mm,
        child: pw.Column(
          children: [
            // الشريطُ العلوي.
            pw.Container(
              height: 15 * mm,
              color: primary,
              padding: const pw.EdgeInsets.symmetric(horizontal: 3.5 * mm),
              child: pw.Stack(
                children: [
                  pw.Positioned(left: 2 * mm, top: 1.5 * mm, child: _star(12 * mm, PdfColors.white)),
                  pw.Row(
                    children: [
                      pw.Container(
                        width: 10.5 * mm,
                        height: 10.5 * mm,
                        alignment: pw.Alignment.center,
                        decoration: pw.BoxDecoration(color: PdfColors.white, borderRadius: pw.BorderRadius.circular(2 * mm)),
                        child: logo == null
                            ? pw.Text(instituteName.isEmpty ? '' : instituteName.substring(0, 1),
                                style: pw.TextStyle(font: fonts.display, color: primary, fontSize: 14))
                            : pw.Image(logo, width: 9 * mm, height: 9 * mm, fit: pw.BoxFit.contain),
                      ),
                      pw.SizedBox(width: 2.5 * mm),
                      pw.Expanded(
                        child: pw.Column(
                          mainAxisAlignment: pw.MainAxisAlignment.center,
                          crossAxisAlignment: pw.CrossAxisAlignment.start,
                          children: [
                            pw.Text(instituteName, maxLines: 1, style: pw.TextStyle(font: fonts.display, color: PdfColors.white, fontSize: 10)),
                            pw.Text('بطاقةُ طالب · حلقاتُ تحفيظ القرآن الكريم',
                                style: const pw.TextStyle(color: PdfColor(1, 1, 1, 0.85), fontSize: 6.5)),
                          ],
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            // الجسم.
            pw.Expanded(
              child: pw.Padding(
                padding: const pw.EdgeInsets.fromLTRB(3.5 * mm, 2.5 * mm, 3.5 * mm, 2 * mm),
                child: pw.Row(
                  children: [
                    pw.Expanded(
                      child: pw.Column(
                        mainAxisAlignment: pw.MainAxisAlignment.center,
                        crossAxisAlignment: pw.CrossAxisAlignment.start,
                        children: [
                          pw.Text('اسم الطالب', style: const pw.TextStyle(color: muted, fontSize: 6)),
                          pw.SizedBox(height: 0.5 * mm),
                          pw.Text(card.name, maxLines: 2, style: pw.TextStyle(font: fonts.bold, color: primary, fontSize: 12.5)),
                          pw.SizedBox(height: 1.6 * mm),
                          if (card.circle != null) _meta('الحلقة', card.circle!, fonts, primary),
                          if (card.registrationNo != null) _meta('رقم المعرّف', card.registrationNo!, fonts, primary),
                        ],
                      ),
                    ),
                    pw.SizedBox(width: 3 * mm),
                    pw.Column(
                      mainAxisAlignment: pw.MainAxisAlignment.center,
                      children: [
                        pw.Container(
                          width: 25 * mm,
                          height: 25 * mm,
                          padding: const pw.EdgeInsets.all(1.4 * mm),
                          decoration: pw.BoxDecoration(
                            color: PdfColors.white,
                            borderRadius: pw.BorderRadius.circular(2 * mm),
                            border: pw.Border.all(color: secondary, width: 1.4),
                          ),
                          child: pw.BarcodeWidget(barcode: pw.Barcode.qrCode(), data: studentQrPayload(card.uuid), color: primary),
                        ),
                        pw.SizedBox(height: 0.6 * mm),
                        pw.Text('امسح للحضور', style: const pw.TextStyle(color: muted, fontSize: 5.5)),
                      ],
                    ),
                  ],
                ),
              ),
            ),
            // التذييل.
            pw.Container(
              height: 4 * mm,
              color: secondary,
              padding: const pw.EdgeInsets.symmetric(horizontal: 3.5 * mm),
              child: pw.Row(
                mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
                children: [
                  pw.Text('﴿ وَقُل رَّبِّ زِدْنِي عِلْمًا ﴾', style: pw.TextStyle(color: primary, fontSize: 5.5)),
                  pw.Text('nuzuln.com', textDirection: pw.TextDirection.ltr, style: pw.TextStyle(color: primary, fontSize: 5.5)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  static pw.Widget _meta(String label, String value, ReportFonts fonts, PdfColor primary) => pw.RichText(
        text: pw.TextSpan(
          style: const pw.TextStyle(fontSize: 7, color: PdfColor.fromInt(0xFF3F3C35)),
          children: [
            pw.TextSpan(text: '$label: '),
            pw.TextSpan(text: value, style: pw.TextStyle(font: fonts.bold, color: primary)),
          ],
        ),
      );

  /// نجمةٌ ثمانيةٌ خفيفة — مربّعان متراكبان أحدُهما مدارٌ بخمسٍ وأربعين درجة.
  static pw.Widget _star(double size, PdfColor color) {
    final faint = PdfColor(color.red, color.green, color.blue, 0.16);

    pw.Widget square() => pw.Container(
          width: size * 0.7,
          height: size * 0.7,
          decoration: pw.BoxDecoration(border: pw.Border.all(color: faint, width: 1)),
        );

    return pw.SizedBox(
      width: size,
      height: size,
      child: pw.Stack(
        alignment: pw.Alignment.center,
        children: [square(), pw.Transform.rotateBox(angle: 0.785398, child: square())],
      ),
    );
  }

  static PdfColor _color(String? hex, PdfColor fallback) {
    final value = int.tryParse((hex ?? '').replaceFirst('#', ''), radix: 16);

    return value == null ? fallback : PdfColor.fromInt(0xFF000000 | value);
  }
}
