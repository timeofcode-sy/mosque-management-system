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
