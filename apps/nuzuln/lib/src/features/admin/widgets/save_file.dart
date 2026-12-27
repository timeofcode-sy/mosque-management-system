import 'dart:io';

import 'package:flutter/material.dart';
import 'package:mousqe_installer/mousqe_installer.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

/// يحفظ ملفّاً نُزّل من الخادم: في مجلّد التنزيلات على ويندوز، وبقائمة المشاركة على أندرويد —
/// كصورة التقرير (`ReportImage.export`).
Future<void> saveFile(
  ScaffoldMessengerState messenger, {
  required List<int> bytes,
  required String name,
  required String mimeType,
  required String shareTitle,
  required String savedMessage,
}) async {
  if (FileSharer.supported) {
    final folder = Directory(p.join((await getTemporaryDirectory()).path, 'shared'));
    await folder.create(recursive: true);
    final file = File(p.join(folder.path, name));
    await file.writeAsBytes(bytes, flush: true);

    await const FileSharer().share(file.path, mimeType: mimeType, title: shareTitle);

    return;
  }

  final folder = await getDownloadsDirectory() ?? await getApplicationDocumentsDirectory();
  final file = File(p.join(folder.path, name));
  await file.writeAsBytes(bytes, flush: true);

  messenger.showSnackBar(
    SnackBar(
      content: Text('$savedMessage: ${file.path}'),
      action: Platform.isWindows
          ? SnackBarAction(
              label: 'إظهار',
              onPressed: () => Process.run('explorer.exe', ['/select,', file.path]),
            )
          : null,
    ),
  );
}
