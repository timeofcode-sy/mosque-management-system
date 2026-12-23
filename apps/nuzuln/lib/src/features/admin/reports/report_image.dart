import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:mousqe_installer/mousqe_installer.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:printing/printing.dart';

/// التقريرُ صورةً بجانب PDF — لمن يرسله في واتساب أو يعرضه بلا قارئ PDF.
///
/// **الصورةُ تُرسم من المستند نفسه لا من الشاشة:** صفحاتُ الـPDF تُنقَّط فتطابق المطبوعَ حرفاً بحرف. ولكلّ صفحةٍ
/// صورتُها: صورةٌ واحدة طويلة لصفحاتٍ كثيرة كانت تصغّرها تطبيقاتُ المراسلة إلى أن لا تُقرأ.
abstract final class ReportImage {
  /// دقّةُ الطباعة: 300 نقطةٍ في البوصة تُخرج صفحةَ A4 بـ2480×3508 بكسلاً — أربعةُ أضعاف بكسلات 150 السابقة.
  static const double dpi = 300;

  /// أسماءُ صور التقرير: `التقرير.png` لصفحةٍ واحدة، و`التقرير-1.png`… لأكثر.
  static String pageName(String baseName, int index, int total) =>
      total == 1 ? '$baseName.png' : '$baseName-${index + 1}.png';

  /// اسمُ ملفٍّ يقبله ويندوز وأندرويد: ما لا يصلح في الأسماء شرطة.
  static String safeName(String name) => name
      .replaceAll(RegExp(r'[\\/:*?"<>|\s]+'), '-')
      .replaceAll(RegExp(r'^-+|-+$'), '');

  /// يكتب كلَّ صفحةٍ من [pdf] صورةً في [folder] واحدةً بعد أخرى، فلا تجتمع في الذاكرة إلا صفحة.
  static Future<List<File>> writePages(
    Uint8List pdf, {
    required Directory folder,
    required String baseName,
  }) async {
    final files = <File>[];

    await for (final page in Printing.raster(pdf, dpi: dpi)) {
      final file = File(
        p.join(folder.path, '$baseName-${files.length + 1}.png'),
      );
      await file.writeAsBytes(await page.toPng(), flush: true);
      files.add(file);
    }

    if (files.isEmpty) {
      throw StateError('التقرير بلا صفحات.');
    }

    // صفحةٌ واحدة بلا رقمٍ في اسمها.
    return files.length == 1
        ? [
            await files.single.rename(
              p.join(folder.path, pageName(baseName, 0, 1)),
            ),
          ]
        : files;
  }

  /// يحفظ [pdf] صوراً باسم [baseName]: في مجلّد التنزيلات على ويندوز، وبقائمة المشاركة على أندرويد.
  static Future<void> export(
    ScaffoldMessengerState messenger, {
    required Uint8List pdf,
    required String baseName,
  }) async {
    if (FileSharer.supported) {
      final folder = Directory(
        p.join((await getTemporaryDirectory()).path, 'shared'),
      );
      await folder.create(recursive: true);
      final files = await writePages(pdf, folder: folder, baseName: baseName);

      await const FileSharer().shareAll(
        [for (final file in files) file.path],
        mimeType: 'image/png',
        title: 'حفظ صورة التقرير',
      );

      return;
    }

    final folder =
        await getDownloadsDirectory() ??
        await getApplicationDocumentsDirectory();
    final files = await writePages(pdf, folder: folder, baseName: baseName);

    messenger.showSnackBar(
      SnackBar(
        content: Text(
          files.length == 1
              ? 'حُفظت صورة التقرير: ${files.single.path}'
              : 'حُفظت صفحاتُ التقرير صوراً (${files.length}) في: ${folder.path}',
        ),
        action: Platform.isWindows
            ? SnackBarAction(
                label: 'إظهار',
                onPressed: () =>
                    Process.run('explorer.exe', ['/select,', files.first.path]),
              )
            : null,
      ),
    );
  }
}
