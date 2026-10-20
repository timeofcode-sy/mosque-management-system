import 'dart:io';
import 'dart:typed_data';

import 'package:pdf/widgets.dart' as pw;

/// شعارُ المعهد لرأس الورقة — يُجلب من الخادم مرّةً ويُحفظ في الذاكرة.
///
/// الشعارُ ملفٌّ مرفوعٌ على الخادم لا صفٌّ في قاعدة الجهاز، فلا مصدرَ له بلا شبكة. وانقطاعُها أو غيابُ الشعار
/// **لا يمنع الطباعة**: يعيد `null` فيُكتب اسمُ المعهد نصّاً مكانَه، وهو ما تفعله اللوحةُ لمعهدٍ بلا شعار.
class ReportLogo {
  const ReportLogo._();

  static const Duration _timeout = Duration(seconds: 8);

  static final Map<String, Uint8List> _cache = {};

  static Future<pw.ImageProvider?> load(String? url) async {
    if (url == null || url.isEmpty) {
      return null;
    }

    var bytes = _cache[url];

    if (bytes == null) {
      bytes = await _download(url);

      if (bytes == null || !_isRaster(bytes)) {
        return null;
      }

      _cache[url] = bytes;
    }

    return pw.MemoryImage(bytes);
  }

  static Future<Uint8List?> _download(String url) async {
    final client = HttpClient()..connectionTimeout = _timeout;

    try {
      final request = await client.getUrl(Uri.parse(url)).timeout(_timeout);
      final response = await request.close().timeout(_timeout);

      if (response.statusCode != HttpStatus.ok) {
        return null;
      }

      final builder = BytesBuilder(copy: false);

      await for (final chunk in response.timeout(_timeout)) {
        builder.add(chunk);
      }

      return builder.takeBytes();
    } on Exception {
      // انقطاعُ شبكة، أو مهلة، أو عنوانٌ معطوب — كلُّها «لا شعار» لا فشلُ طباعة.
      return null;
    } finally {
      client.close(force: true);
    }
  }

  /// PNG أو JPEG وحدهما — `pdf` لا يرسم غيرَهما، وصفحةُ خطأ HTML بحالة 200 لا تصير صورة.
  static bool _isRaster(Uint8List bytes) =>
      bytes.length > 4 &&
      ((bytes[0] == 0x89 && bytes[1] == 0x50 && bytes[2] == 0x4E && bytes[3] == 0x47) ||
          (bytes[0] == 0xFF && bytes[1] == 0xD8));
}
