import 'package:mousqe_core/mousqe_core.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;

import 'report_fonts.dart';

/// بطاقةُ طالبٍ واحدة كما تُطبع.
class StudentCardData {
  const StudentCardData({
    required this.uuid,
    required this.name,
    this.circle,
    this.registrationNo,
    this.birthYear,
    this.photo,
  });

  final String uuid;
  final String name;
  final String? circle;
  final String? registrationNo;

  /// سنةُ التولد فقط، أو `null` إن لم تُسجَّل.
  final int? birthYear;

  /// صورةُ الطالب من مخزن الصور، و`null` لمن لا صورةَ له فيُرسم مكانَها ظِلٌّ بلون المعهد.
  final pw.ImageProvider? photo;
}

/// ✅ م.12.6 — بطاقاتُ الطلاب على وجهين في PDF، بتصميم صفحة اللوحة نفسه (`reports/student-cards.blade.php`):
///
/// - مقاسُ بطاقة الهوية CR80 (85.6×54 ملم)، عشرٌ في صفحة A4 بخطّ قصٍّ منقّط.
/// - الوجهُ: شريطُ المعهد وشعارُه، ثم صورةُ الطالب واسمُه وحلقتُه ورقمه وسنةُ تولّده.
/// - تذييلُ الوجه بلون المعهد الثاني أطول قليلاً نحو الجسم، وفيه البيت.
/// - الظهرُ: شعارُ نزلاً ورمزُ QR والحديث. صفحتُه من اليسار إلى اليمين فينعكس العمودان،
///   فيطابق ظهرُ البطاقة وجهَها عند الطباعة بقلب الورقة على الحافة الطويلة.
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

      final format = PdfPageFormat.a4.copyWith(
        marginLeft: 15 * PdfPageFormat.mm,
        marginRight: 15 * PdfPageFormat.mm,
        marginTop: 7 * PdfPageFormat.mm,
        marginBottom: 7 * PdfPageFormat.mm,
      );

      document.addPage(pw.Page(
        pageFormat: format,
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

      // الظهرُ من اليسار: العمودُ الأيمن في الوجه يصير الأيسر بعد القلب على الحافة الطويلة.
      document.addPage(pw.Page(
        pageFormat: format,
        textDirection: pw.TextDirection.ltr,
        build: (context) => pw.Wrap(
          spacing: 8.8 * PdfPageFormat.mm,
          runSpacing: 3 * PdfPageFormat.mm,
          children: [
            for (final card in page) _back(card, fonts: fonts, primary: primary, secondary: secondary, surface: surface),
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
                        height: 11.5 * mm,
                        constraints: const pw.BoxConstraints(minWidth: 11.5 * mm),
                        padding: const pw.EdgeInsets.all(0.9 * mm),
                        alignment: pw.Alignment.center,
                        decoration: pw.BoxDecoration(
                          color: PdfColors.white,
                          borderRadius: pw.BorderRadius.circular(2 * mm),
                          border: pw.Border.all(color: secondary, width: 1),
                        ),
                        child: logo == null
                            ? pw.Text(instituteName.isEmpty ? '' : instituteName.substring(0, 1),
                                style: pw.TextStyle(font: fonts.bold, color: primary, fontSize: 14))
                            : pw.ConstrainedBox(
                                constraints: const pw.BoxConstraints(maxWidth: 18.2 * mm, maxHeight: 9.7 * mm),
                                child: pw.Image(logo, fit: pw.BoxFit.contain),
                              ),
                      ),
                      pw.SizedBox(width: 2.5 * mm),
                      pw.Expanded(
                        child: pw.Column(
                          mainAxisAlignment: pw.MainAxisAlignment.center,
                          crossAxisAlignment: pw.CrossAxisAlignment.start,
                          children: [
                            pw.Text(instituteName, maxLines: 1, style: pw.TextStyle(font: fonts.bold, color: PdfColors.white, fontSize: 10)),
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
            // الجسم: الصورةُ والاسمُ والحلقةُ والرقمُ وسنةُ التولد.
            pw.Expanded(
              child: pw.Padding(
                padding: const pw.EdgeInsets.fromLTRB(3.5 * mm, 2.2 * mm, 3.5 * mm, 2 * mm),
                child: pw.Row(
                  crossAxisAlignment: pw.CrossAxisAlignment.center,
                  children: [
                    _frame(secondary, card.photo == null ? _noPhoto(primary) : _photo(card.photo!)),
                    pw.SizedBox(width: 3 * mm),
                    pw.Expanded(
                      child: pw.Column(
                        mainAxisAlignment: pw.MainAxisAlignment.center,
                        crossAxisAlignment: pw.CrossAxisAlignment.start,
                        children: [
                          pw.FittedBox(
                            fit: pw.BoxFit.scaleDown,
                            alignment: pw.Alignment.centerRight,
                            child: pw.Text(card.name, maxLines: 1, style: pw.TextStyle(font: fonts.bold, color: primary, fontSize: 13)),
                          ),
                          pw.SizedBox(height: 1.2 * mm),
                          if (card.circle != null) ..._fact('الحلقة', card.circle!, fonts, primary),
                          if (card.registrationNo != null)
                            ..._fact('رقم الطالب', card.registrationNo!, fonts, primary, ltr: true),
                          if (card.birthYear != null) ..._fact('التولد', '${card.birthYear}', fonts, primary, ltr: true),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
            // التذييل أطول قليلاً نحو الجسم حتى يتّسع البيت.
            pw.Container(
              height: 6.6 * mm,
              color: secondary,
              padding: const pw.EdgeInsets.symmetric(horizontal: 4 * mm),
              child: pw.Row(
                mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
                children: [
                  pw.Text('تعلَّمْ فليس المرءُ يُولَدُ عالِماً', style: pw.TextStyle(font: fonts.quote, color: primary, fontSize: 7.5)),
                  pw.Transform.rotateBox(
                    angle: 0.785398,
                    child: pw.Container(width: 1 * mm, height: 1 * mm, color: PdfColor(primary.red, primary.green, primary.blue, 0.55)),
                  ),
                  pw.Text('وما العلمُ إلا بالتعلُّمِ يُدرَكُ', style: pw.TextStyle(font: fonts.quote, color: primary, fontSize: 7.5)),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// ظهرُ البطاقة: شعارُ نزلاً ورمزُ الحضور والحديث. النصُّ عربيّ صراحةً لأن صفحةَ الظهر من اليسار.
  static pw.Widget _back(
    StudentCardData card, {
    required ReportFonts fonts,
    required PdfColor primary,
    required PdfColor secondary,
    required PdfColor surface,
  }) {
    const mm = PdfPageFormat.mm;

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
        child: pw.Padding(
          padding: const pw.EdgeInsets.fromLTRB(4.5 * mm, 3 * mm, 4.5 * mm, 3.2 * mm),
          child: pw.Column(
            mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
            children: [
              pw.Row(
                mainAxisAlignment: pw.MainAxisAlignment.center,
                children: [
                  pw.Text('نزلاً', textDirection: pw.TextDirection.rtl, style: pw.TextStyle(font: fonts.bold, color: primary, fontSize: 11)),
                  pw.SizedBox(width: 2 * mm),
                  pw.SvgImage(svg: _nuzulMarkSvg, height: 8 * mm),
                ],
              ),
              pw.Container(
                width: 24 * mm,
                height: 24 * mm,
                padding: const pw.EdgeInsets.all(1.1 * mm),
                decoration: pw.BoxDecoration(
                  color: PdfColors.white,
                  borderRadius: pw.BorderRadius.circular(2 * mm),
                  border: pw.Border.all(color: secondary, width: 1.4),
                ),
                child: pw.BarcodeWidget(
                  barcode: pw.Barcode.qrCode(),
                  data: studentQrPayload(card.uuid),
                  color: primary,
                ),
              ),
              pw.Text(
                'من غدا إلى المسجد أو راح أعد الله له نزلاً من الجنة كلما غدا أو راح',
                textAlign: pw.TextAlign.center,
                textDirection: pw.TextDirection.rtl,
                style: pw.TextStyle(font: fonts.quote, color: primary, fontSize: 7),
              ),
            ],
          ),
        ),
      ),
    );
  }

  static const double _frameSide = 21 * PdfPageFormat.mm;
  static const double _frameInner = _frameSide - 2 * (1.2 + 0.5) * PdfPageFormat.mm;

  /// إطارُ الصورة ورمزِ QR: أبيضُ بحدٍّ بلون المعهد الثاني.
  static pw.Widget _frame(PdfColor secondary, pw.Widget child) => pw.Container(
        width: _frameSide,
        height: _frameSide,
        padding: const pw.EdgeInsets.all(1.2 * PdfPageFormat.mm),
        decoration: pw.BoxDecoration(
          color: PdfColors.white,
          borderRadius: pw.BorderRadius.circular(2 * PdfPageFormat.mm),
          border: pw.Border.all(color: secondary, width: 1.4),
        ),
        child: child,
      );

  static pw.Widget _photo(pw.ImageProvider photo) => pw.ClipRRect(
        horizontalRadius: 1.1 * PdfPageFormat.mm,
        verticalRadius: 1.1 * PdfPageFormat.mm,
        child: pw.Image(photo, width: _frameInner, height: _frameInner, fit: pw.BoxFit.cover),
      );

  /// طالبٌ بلا صورة: ظِلُّ شخصٍ بلون المعهد على أرضيةٍ منه خفيفة.
  static pw.Widget _noPhoto(PdfColor primary) => pw.Container(
        width: _frameInner,
        height: _frameInner,
        alignment: pw.Alignment.bottomCenter,
        decoration: pw.BoxDecoration(
          color: _mix(primary, 0.09),
          borderRadius: pw.BorderRadius.circular(1.1 * PdfPageFormat.mm),
        ),
        child: pw.SvgImage(
          width: _frameInner * 0.78,
          svg: '<svg viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg" fill="${_hex(_mix(primary, 0.38))}">'
              '<circle cx="20" cy="15" r="8"/><path d="M4 40c0-9 7-15 16-15s16 6 16 15z"/></svg>',
        ),
      );

  static List<pw.Widget> _fact(String label, String value, ReportFonts fonts, PdfColor primary, {bool ltr = false}) => [
        pw.Text(label, style: const pw.TextStyle(fontSize: 5.8, color: PdfColor.fromInt(0xFF6B675E))),
        pw.Text(
          value,
          maxLines: 1,
          textDirection: ltr ? pw.TextDirection.ltr : null,
          style: pw.TextStyle(font: fonts.bold, fontSize: 8, color: primary),
        ),
        pw.SizedBox(height: 1.3 * PdfPageFormat.mm),
      ];

  /// [color] ممزوجاً بالأبيض بنسبة [amount] منه — كـ color-mix في صفحة اللوحة.
  static PdfColor _mix(PdfColor color, double amount) => PdfColor(
        1 - (1 - color.red) * amount,
        1 - (1 - color.green) * amount,
        1 - (1 - color.blue) * amount,
      );

  static String _hex(PdfColor color) => '#${(color.toInt() & 0xFFFFFF).toRadixString(16).padLeft(6, '0')}';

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

/// شعارُ نزلاً المصغّر (`nuzuln-mark-small-night.svg`) لظهر البطاقة.
const String _nuzulMarkSvg =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="512" height="512"><g transform="translate(-245.96 -251.01) scale(0.35014)"><path fill="#0A241F" d="M1424.40,1120.05 L1422.40,1118.65 L1064.00,1369.53 L1064.00,1284.08 L1422.40,1033.20 L1424.40,1034.60 Z M1422.40,1033.20 L1780.80,1284.08 L1780.80,1369.53 L1422.40,1118.65 Z M1335.60,1334.20 L1405.60,1285.20 L1405.60,1789.20 L1335.60,1756.75 Z M1064.00,1577.80 L1134.00,1528.80 L1134.00,1756.75 L1064.00,1789.20 Z M1064.00,1703.75 L1234.80,1823.31 L1234.80,1908.76 L1064.00,1789.20 Z M1232.80,1823.31 L1405.60,1703.75 L1405.60,1789.20 L1234.80,1908.76 L1232.80,1907.36 Z M1199.80,1449.00 L1269.80,1400.00 L1269.80,1718.49 L1234.80,1742.99 L1199.80,1718.49 Z M1780.80,1752.80 L1422.40,2003.68 L1361.37,1960.96 L1780.80,1667.35 Z M1710.80,1622.60 L1780.80,1573.60 L1780.80,1671.35 L1710.80,1720.35 Z M1554.00,1647.80 L1624.00,1598.80 L1624.00,1781.11 L1554.00,1830.11 Z"/><path fill="#0A241F" d="M1484.19,982.91 A66.36,66.36 0 1 1 1412.16,893.15 A57.68,57.68 0 1 0 1484.19,982.91 Z M1814.68,1470.00 C1787.13,1470.00 1745.80,1511.33 1745.80,1538.88 C1745.80,1511.33 1704.47,1470.00 1676.92,1470.00 C1704.47,1470.00 1745.80,1428.67 1745.80,1401.12 C1745.80,1428.67 1787.13,1470.00 1814.68,1470.00 Z M1657.88,1383.20 C1630.33,1383.20 1589.00,1424.53 1589.00,1452.08 C1589.00,1424.53 1547.67,1383.20 1520.12,1383.20 C1547.67,1383.20 1589.00,1341.87 1589.00,1314.32 C1589.00,1341.87 1630.33,1383.20 1657.88,1383.20 Z"/></g></svg>';
