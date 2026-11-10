import 'dart:io';

import 'package:flutter/material.dart';
import 'package:mousqe_core/mousqe_core.dart';
import 'package:mousqe_installer/mousqe_installer.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import 'windows_file_dialog.dart';

/// يختار صورةً لـ[target] ويجهّزها للطابور ([prepareImage]) — أو `null` إن أُلغي الاختيار.
///
/// على الهاتف يسأل أولاً: الكاميرا أم المعرض؛ وعلى ويندوز حوارُ «فتح ملف». والتجهيزُ هنا لا عند
/// الحفظ: ملفٌّ لا يُقرأ صورةً يُرفض لحظةَ اختياره ([FormatException])، والمعاينةُ تعرض الصورةَ
/// كما ستُرفع — مصغّرةً ومعدولةَ الاتجاه.
///
/// و[dialogTitle] عنوانُ حوار ويندوز لصورةٍ ليست شخصيةً ولا شعاراً (صورةُ الإعلان).
Future<PreparedImage?> pickImage(BuildContext context, MediaTarget target, {String? dialogTitle}) async {
  final String? path;

  if (DeviceImagePicker.supported) {
    final source = await showModalBottomSheet<DeviceImageSource>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('التقط صورة بالكاميرا'),
              onTap: () => Navigator.of(sheetContext).pop(DeviceImageSource.camera),
            ),
            ListTile(
              leading: const NzIcon(NzIcons.image),
              title: const Text('اختر من المعرض'),
              onTap: () => Navigator.of(sheetContext).pop(DeviceImageSource.gallery),
            ),
          ],
        ),
      ),
    );

    if (source == null) {
      return null;
    }

    path = await const DeviceImagePicker().pick(source);
  } else if (Platform.isWindows) {
    path = await openImageFileDialog(
      title: dialogTitle ?? (target == MediaTarget.institute ? 'اختر شعار المعهد' : 'اختر الصورة'),
    );
  } else {
    throw UnsupportedError('اختيارُ الصور على أندرويد وويندوز وحدهما.');
  }

  if (path == null) {
    return null;
  }

  final file = File(path);
  final raw = await file.readAsBytes();

  // نسخةُ الكاميرا والمعرض في ذاكرة التطبيق المؤقتة لا تلزم بعد قراءتها — وملفُّ ويندوز لصاحبه.
  if (DeviceImagePicker.supported) {
    await file.delete().catchError((Object _) => file);
  }

  return prepareImage(raw, target);
}
