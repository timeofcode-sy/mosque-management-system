import 'dart:io';
import 'dart:math' as math;
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:mousqe_installer/mousqe_installer.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:printing/printing.dart';

/// التقريرُ صورةً بجانب PDF — لمن يرسله في واتساب أو يعرضه بلا قارئ PDF.
///
/// **الصورةُ تُرسم من المستند نفسه لا من الشاشة:** صفحاتُ الـPDF تُنقَّط ثم تُرصف
/// الواحدةُ تحت الأخرى في صورةٍ واحدة، فتطابق المطبوعَ حرفاً بحرف.
abstract final class ReportImage {
  /// دقّةُ التنقيط: 150 نقطةً في البوصة تُخرج صفحةَ A4 بعرض 1240 بكسلاً — تُقرأ على الهاتف ولا تثقل.
  static const double dpi = 150;

  /// صفحاتُ [pdf] كلُّها في صورة PNG واحدة.
  static Future<List<int>> toPng(List<int> pdf) async {
    final pages = <ui.Image>[];

    await for (final page in Printing.raster(
      pdf is Uint8List ? pdf : Uint8List.fromList(pdf),
      dpi: dpi,
    )) {
      pages.add(await page.toImage());
    }

    if (pages.isEmpty) {
      throw StateError('التقرير بلا صفحات.');
    }

    final width = pages.map((page) => page.width).reduce(math.max);
    final height = pages.fold<int>(0, (sum, page) => sum + page.height);

    final recorder = ui.PictureRecorder();
    final canvas = Canvas(recorder)
      ..drawRect(
        Rect.fromLTWH(0, 0, width.toDouble(), height.toDouble()),
        Paint()..color = Colors.white,
      );

    var top = 0.0;
    for (final page in pages) {
      canvas.drawImage(page, Offset(0, top), Paint());
      top += page.height;
      page.dispose();
    }

    final image = await recorder.endRecording().toImage(width, height);
    final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
    image.dispose();

    return bytes!.buffer.asUint8List();
  }

  /// يحفظ [pdf] صورةً باسم [baseName]: في مجلّد التنزيلات على ويندوز، وبقائمة المشاركة على أندرويد.
  static Future<void> export(
    ScaffoldMessengerState messenger, {
    required Future<List<int>> pdf,
    required String baseName,
  }) async {
    try {
      final png = await toPng(await pdf);
      final name = '$baseName.png';

      if (FileSharer.supported) {
        final folder = Directory(
          p.join((await getTemporaryDirectory()).path, 'shared'),
        );
        await folder.create(recursive: true);
        final file = File(p.join(folder.path, name));
        await file.writeAsBytes(png, flush: true);

        await const FileSharer().share(
          file.path,
          mimeType: 'image/png',
          title: 'حفظ صورة التقرير',
        );

        return;
      }

      final folder =
          await getDownloadsDirectory() ??
          await getApplicationDocumentsDirectory();
      final file = File(p.join(folder.path, name));
      await file.writeAsBytes(png, flush: true);

      messenger.showSnackBar(
        SnackBar(
          content: Text('حُفظت صورة التقرير: ${file.path}'),
          action: Platform.isWindows
              ? SnackBarAction(
                  label: 'إظهار',
                  onPressed: () =>
                      Process.run('explorer.exe', ['/select,', file.path]),
                )
              : null,
        ),
      );
    } on Object catch (error) {
      messenger.showSnackBar(
        SnackBar(content: Text('تعذّر حفظ الصورة: $error')),
      );
    }
  }
}
