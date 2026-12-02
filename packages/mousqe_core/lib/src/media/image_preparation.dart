import 'dart:isolate';
import 'dart:typed_data';

import 'package:image/image.dart' as img;

import 'media_operations.dart';

/// صورةٌ جاهزةٌ للطابور: مصغّرةٌ ومضغوطة، وبامتدادها.
class PreparedImage {
  const PreparedImage(this.bytes, this.extension);

  final Uint8List bytes;

  /// `jpg` أو `png` — ممّا يقبله الخادم (`mimes:jpeg,png,webp`).
  final String extension;
}

/// يصغّر الصورةَ الملتقَطة ويضغطها قبل أن تُصفّ — في عزلةٍ مستقلّة، فلا تتجمّد الشاشة.
///
/// صورةُ كاميرا الهاتف بضعةُ ميغابايتات، وسقفُ الخادم ميغابايتان، وكلُّ ما يُعرض منها سداسيٌّ
/// بحجم الإبهام. فالصورةُ الشخصية JPEG بضلعٍ أقصاه 512، والشعارُ بضلعٍ أقصاه 1024 لأنه يُطبع في
/// رأس التقرير — وبصيغة PNG إن كان شفّافاً، فالشعارُ على ورقةٍ ملوّنة لا يُحاط بمربّعٍ أبيض.
/// وتُطبَّق علامةُ الاتجاه (EXIF) قبل أن تُحذف، وإلا ظهرت صورةُ الهاتف العمودية مضطجعة.
///
/// ترمي [FormatException] لملفٍّ لا يُقرأ صورةً.
Future<PreparedImage> prepareImage(Uint8List raw, MediaTarget target) {
  return Isolate.run(() => _prepare(raw, target == MediaTarget.institute));
}

PreparedImage _prepare(Uint8List raw, bool logo) {
  final decoded = img.decodeImage(raw);

  if (decoded == null) {
    throw const FormatException('تعذّرت قراءة الصورة — اختر ملفّ JPEG أو PNG.');
  }

  var image = img.bakeOrientation(decoded);
  final maxSide = logo ? 1024 : 512;

  if (image.width > maxSide || image.height > maxSide) {
    image = image.width >= image.height
        ? img.copyResize(image, width: maxSide, interpolation: img.Interpolation.average)
        : img.copyResize(image, height: maxSide, interpolation: img.Interpolation.average);
  }

  if (logo && image.hasAlpha) {
    return PreparedImage(img.encodePng(image, level: 6), 'png');
  }

  return PreparedImage(img.encodeJpg(image, quality: logo ? 90 : 85), 'jpg');
}

/// الشعارُ بلا هوامشه البيضاء أو الشفّافة — PNG، أو `null` إن لم يكن ما يُقصّ أو لم تُقرأ الصورة.
///
/// شعاراتٌ تُرفع بلوحةٍ واسعةٍ حول الرسم (شعارُ «معهد عمر الفاروق» 2250×1067 والرسمُ في شريطٍ ضيّقٍ وسطها)، فإذا
/// وُضعت كلُّها في صندوق بطاقة الطالب صار الرسمُ ملّيمترين. ولونُ الهامش لونُ الزاوية، بتسامحٍ يبتلع ظلالَ الضغط
/// حول الرسم — كـ TrimmedLogo في اللوحة.
Future<Uint8List?> trimImageMargins(Uint8List raw) => Isolate.run(() => _trim(raw));

Uint8List? _trim(Uint8List raw) {
  final image = img.decodeImage(raw);

  if (image == null) {
    return null;
  }

  final corner = image.getPixel(0, 0);
  final cornerClear = corner.a < 16;

  bool margin(img.Pixel p) {
    if (cornerClear) {
      return p.a < 16 || (p.r > 240 && p.g > 240 && p.b > 240 && p.a < 64);
    }

    return (p.r - corner.r).abs() < 26 && (p.g - corner.g).abs() < 26 && (p.b - corner.b).abs() < 26;
  }

  var top = image.height, left = image.width, bottom = -1, right = -1;

  for (final p in image) {
    if (!margin(p)) {
      if (p.y < top) top = p.y;
      if (p.y > bottom) bottom = p.y;
      if (p.x < left) left = p.x;
      if (p.x > right) right = p.x;
    }
  }

  if (right < 0 || (left == 0 && top == 0 && right == image.width - 1 && bottom == image.height - 1)) {
    return null;
  }

  final cropped = img.copyCrop(image, x: left, y: top, width: right - left + 1, height: bottom - top + 1);

  return img.encodePng(cropped, level: 6);
}
