import 'package:mousqe_ui/mousqe_ui.dart';

/// إعدادات البناء — تُمرَّر بـ`--dart-define` ولا تُقرأ من ملفٍ في زمن التشغيل.
class AppConfig {
  const AppConfig._();

  /// العنوان الأساسي للـ API ([API.md §1](../../../../docs/API.md)).
  ///
  /// الافتراضي `10.0.2.2` لا `127.0.0.1`: الأخيرُ داخل محاكي أندرويد هو المحاكي
  /// نفسه لا حاسوبُ المطوّر، والأول هو الاسمُ المستعار الذي يوجّهه إلى المضيف.
  static const String baseUrl = String.fromEnvironment(
    'MOUSQE_API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  /// اسمُ التطبيق كما يظهر لصاحبه — على شاشة الدخول، وفي `device_name` الذي
  /// يقرؤه المشرف في `system/devices` (يتبعه السطحُ في حقل `app`).
  static const String label = 'نزلاً';

  /// اسمُ التطبيق على الهاتف — ويُكرَّر في `android:label` بـ AndroidManifest.xml
  /// (لا يقرؤه Dart).
  static const String launcherName = 'نزلاً';

  /// المتجرُ الذي يوزّع هذه النسخة (`--dart-define=NUZULN_STORE=play`)، وفارغٌ للنسخة التي
  /// تُنزَّل من الخادم. نسخةُ Google Play لا تحدّث نفسها: Play يحدّثها، وسياستُه تمنع ما سواه
  /// ([APP-UPDATES.md §6](../../../../docs/APP-UPDATES.md)).
  static const String store = String.fromEnvironment('NUZULN_STORE');

  /// التحديثُ من داخل التطبيق — في النسخة التي تُنزَّل من الخادم وحدها.
  static const bool selfUpdates = store == '';

  /// اختيارُ الخادم (ثلاثُ نقراتٍ على شعار شاشة البدء) — في نسخة الخادم وحدها: نسخةُ المتجر لعامّة
  /// المستخدمين على الخادم الرئيسي، والخادمُ المحلّي للمعاهد التي توزّع الـAPK بنفسها.
  static const bool serverChoice = store == '';

  /// هدفُ التحديث على الخادم (`App\Enums\AppTarget`) — اسمُ هذا التطبيق في `scripts/export-apps.ps1`.
  static const String updateTarget = 'mobile';

  /// «حول التطبيق» — والنظامُ ومطوّرُه مشتركان في `mousqe_ui`.
  static const AboutAppInfo about = AboutAppInfo(
    title: launcherName,
    summary: 'تطبيقُ الهاتف للأستاذ ووليّ الأمر والطالب: دخولٌ واحد، '
        'ولكلٍّ شاشاتُه بحسب حسابه.',
  );
}

/// أسطحُ التطبيق، وكلٌّ منها **اسمُ دورٍ** على الخادم وقيمةُ `app` التي يُسجَّل
/// بها الجهاز — `NotifyGuardians` يرشّح بـ`app = guardian`، و`sync/pull?app=`
/// يقبل `teacher`.
///
/// والترتيبُ ترتيبُ عرضها على حسابٍ يحمل أكثر من دور.
abstract final class Surface {
  static const String teacher = 'teacher';
  static const String guardian = 'guardian';
  static const String student = 'student';

  static const List<String> all = [teacher, guardian, student];

  static String label(String surface) => switch (surface) {
        teacher => 'الأستاذ',
        guardian => 'ولي الأمر',
        student => 'الطالب',
        _ => surface,
      };
}
