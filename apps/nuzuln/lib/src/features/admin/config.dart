import 'package:flutter/foundation.dart';
import 'package:mousqe_ui/mousqe_ui.dart';

import '../../config.dart';

/// ما يخصّ صفةَ الإدارة في التطبيق الواحد — 🔄 1.3.0: كان `AppConfig` تطبيقِ الإدارة المنفصل.
///
/// إعداداتُ البناء نفسُها (عنوانُ الخادم، اسمُ التطبيق، «حول التطبيق») من [AppConfig]؛ وما هنا ما
/// يتغيّر بالمنصّة داخل شاشات الإدارة.
class AdminConfig {
  const AdminConfig._();

  /// الهاتف (أندرويد): الإدارةُ بهيكلٍ آخر — شريطٌ سفلي لا قائمةٌ جانبية، ولا نافذةَ تُدار.
  static bool get isPhone =>
      defaultTargetPlatform == TargetPlatform.android ||
      defaultTargetPlatform == TargetPlatform.iOS;

  /// يُرسَل في `POST /devices/register` وفي `GET /sync/pull?app=` حين يعمل الحسابُ بصفة الإدارة — نفس
  /// القيمة في الاثنين، وهي ما يظهر في شاشة `system/devices` باللوحة. والهاتفُ يُسجَّل `admin_mobile`
  /// فيميّزه المشرفُ عن حاسوب المكتب، كما كان قبل التطبيق الواحد.
  static String get app => isPhone ? 'admin_mobile' : 'admin_desktop';

  /// اسمُ الصفة كما يظهر لصاحبها — وفي `device_name` الذي يقرؤه المشرف.
  static const String label = 'الإدارة';

  static const AboutAppInfo about = AppConfig.about;
}
