import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

/// مثبّتُ أندرويد: يسلّم ملفَّ APK نزّله التطبيقُ إلى مثبّت النظام.
///
/// التطبيقُ المثبَّت من خارج المتجر لا يحدّث نفسَه صامتاً: يعرض أندرويد تأكيدَه، ويسأل قبلها
/// مرّةً عن إذن «تثبيت التطبيقات غير المعروفة» لهذا التطبيق ([canInstall]، [openInstallSettings]).
/// وعلى غير أندرويد كلُّها لا تفعل شيئاً — ويندوز يُحدَّث بنصٍّ في التطبيق نفسه.
class ApkInstaller {
  const ApkInstaller();

  @visibleForTesting
  static const MethodChannel channel = MethodChannel(
    'com.timeofcode.nuzuln/installer',
  );

  static bool get _supported => !kIsWeb && Platform.isAndroid;

  /// هل يحقّ للتطبيق أن يطلب تثبيتَ حزمة؟ (أندرويد 8 فما فوق يسأل لكل تطبيق.)
  Future<bool> canInstall() async {
    if (!_supported) {
      return false;
    }

    return await channel.invokeMethod<bool>('canInstall') ?? false;
  }

  /// يفتح إعدادَ «تثبيت التطبيقات غير المعروفة» لهذا التطبيق.
  Future<bool> openInstallSettings() async {
    if (!_supported) {
      return false;
    }

    return await channel.invokeMethod<bool>('openInstallSettings') ?? false;
  }

  /// يفتح مثبّتَ النظام على [path] — ملفٌّ في مجلّد `updates/` داخل ذاكرة التطبيق المؤقتة
  /// (`getTemporaryDirectory()`)، وهو وحده ما يشاركه مزوّدُ الملفات.
  Future<void> install(String path) async {
    if (!_supported) {
      throw UnsupportedError('التثبيت من داخل التطبيق على أندرويد وحده.');
    }

    await channel.invokeMethod<bool>('install', {'path': path});
  }
}

/// مشاركةُ ملفٍّ صدّره التطبيقُ على أندرويد (حفظٌ في الملفات، واتساب…) — عبر مزوّد ملفات الحزمة نفسه.
///
/// الملفُّ يُكتب أولاً في مجلّد `shared/` داخل ذاكرة التطبيق المؤقتة (`getTemporaryDirectory()`)،
/// وهو وحده مع `updates/` ما يشاركه المزوّد.
class FileSharer {
  const FileSharer();

  static bool get supported => !kIsWeb && Platform.isAndroid;

  /// يفتح قائمةَ المشاركة على [path] بنوع [mimeType]، ويعيد `false` إن لم يجد تطبيقاً يستقبله.
  Future<bool> share(String path, {required String mimeType, String? title}) async {
    if (!supported) {
      throw UnsupportedError('المشاركة من داخل التطبيق على أندرويد وحده.');
    }

    return await ApkInstaller.channel.invokeMethod<bool>('share', {
          'path': path,
          'mimeType': mimeType,
          'title': title,
        }) ??
        false;
  }

  /// ملفاتٌ عدّة من نوعٍ واحد معاً (صفحاتُ تقريرٍ صوراً) — وملفٌّ واحد كـ[share].
  Future<bool> shareAll(List<String> paths, {required String mimeType, String? title}) async {
    if (paths.length == 1) {
      return share(paths.single, mimeType: mimeType, title: title);
    }

    if (!supported) {
      throw UnsupportedError('المشاركة من داخل التطبيق على أندرويد وحده.');
    }

    return await ApkInstaller.channel.invokeMethod<bool>('shareAll', {
          'paths': paths,
          'mimeType': mimeType,
          'title': title,
        }) ??
        false;
  }
}

/// مصدرُ الصورة على أندرويد.
enum DeviceImageSource { camera, gallery }

/// يلتقط صورةً بالكاميرا أو يختارها من المعرض على أندرويد — عبر مزوّد ملفات الحزمة نفسه. المعرضُ
/// منتقي الصور في النظام بلا إذن، والكاميرا تطبيقُها يكتب في مجلّد `picked/` الذي يشاركه المزوّد؛
/// غير أنّ التطبيقَ إن صرّح بإذن الكاميرا (ماسحُ QR يصرّح به) طُلب الإذنُ قبل فتحها، ورفضُه
/// [PlatformException] برمز `CAMERA_DENIED`.
class DeviceImagePicker {
  const DeviceImagePicker();

  static bool get supported => !kIsWeb && Platform.isAndroid;

  /// مسارُ نسخةٍ من الصورة في ذاكرة التطبيق المؤقتة، أو `null` إن ألغى صاحبُ الجهاز.
  Future<String?> pick(DeviceImageSource source) async {
    if (!supported) {
      throw UnsupportedError('التقاطُ الصورة بهذه الحزمة على أندرويد وحده.');
    }

    return ApkInstaller.channel.invokeMethod<String>('pickImage', {'source': source.name});
  }
}
