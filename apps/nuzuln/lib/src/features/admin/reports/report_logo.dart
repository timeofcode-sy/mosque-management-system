import 'dart:async';
import 'dart:typed_data';

import 'package:mousqe_core/mousqe_core.dart';
import 'package:pdf/widgets.dart' as pw;

/// شعارُ المعهد لرأس الورقة — من مخزن الصور على الجهاز ([MediaStore]).
///
/// 🔄 كان يُجلب من الخادم عند كل طباعة، فلا شعارَ بلا شبكة. صار يُقرأ كما تُقرأ الصورُ كلُّها: شعارٌ
/// اختير على هذا الجهاز ولم يُرفع، أو نسخةٌ حُفظت حين عُرض الشعارُ أوّلَ مرّة، وإلا فمن الخادم.
/// وغيابُه **لا يمنع الطباعة**: يعيد `null` فيُكتب اسمُ المعهد نصّاً مكانَه، وهو ما تفعله اللوحةُ
/// لمعهدٍ بلا شعار.
class ReportLogo {
  const ReportLogo._();

  static const Duration _timeout = Duration(seconds: 8);

  /// شعارُ المعهد العامل كما يُعرض الآن — من صفّ drift، وإلا من لقطة `/bootstrap`.
  static Future<pw.ImageProvider?> of(MediaRepository media, Institute? institute) async {
    if (institute == null) {
      return null;
    }

    final path = await media
        .watchImage(MediaTarget.institute, institute.uuid, fallback: institute.logoPath)
        .first;

    return load(path == null ? null : media.store.read(path));
  }

  static Future<pw.ImageProvider?> load(Future<Uint8List?>? bytes) async {
    if (bytes == null) {
      return null;
    }

    try {
      final data = await bytes.timeout(_timeout);

      return data == null || !_isRaster(data) ? null : pw.MemoryImage(data);
    } on TimeoutException {
      return null;
    }
  }

  /// PNG أو JPEG وحدهما — `pdf` لا يرسم غيرَهما.
  static bool _isRaster(Uint8List bytes) =>
      bytes.length > 4 &&
      ((bytes[0] == 0x89 && bytes[1] == 0x50 && bytes[2] == 0x4E && bytes[3] == 0x47) ||
          (bytes[0] == 0xFF && bytes[1] == 0xD8));
}
