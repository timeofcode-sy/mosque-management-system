import 'package:flutter/foundation.dart';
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

  /// مُرّر عنوانُ الخادم عند البناء؟ — **ثابتاً لا في دالّة**: `bool.hasEnvironment` لا يُضمن إلا في سياقٍ
  /// ثابت، وخارجه يعيد `false` في البناء المترجَم، فكانت نسخةُ ويندوز تكلّم `127.0.0.1` مهما مُرّر.
  static const bool _baseUrlGiven = bool.hasEnvironment('MOUSQE_API_BASE_URL');

  /// عنوانُ الإقلاع الأول: [baseUrl] إن مُرّر، وإلا الخادمُ المحلّي على الحاسوب نفسه في نسخة ويندوز
  /// التطويرية — فهي لا تعمل داخل محاكٍ.
  static String get startUrl => _baseUrlGiven || !isDesktop ? baseUrl : 'http://127.0.0.1:8000/api/v1';

  /// 🔄 1.3.0 — التطبيقُ نفسُه على ويندوز: نافذةٌ تُدار، وتحديثٌ بمجلّدٍ مضغوط، وبلا إشعارات.
  static bool get isDesktop => defaultTargetPlatform == TargetPlatform.windows;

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

  /// هدفُ التحديث على الخادم (`App\Enums\AppTarget`) — اسمُ النسخة في `scripts/export-apps.ps1`:
  /// APK على أندرويد، ومجلّدُ ويندوز مضغوطاً على الحاسوب.
  static String get updateTarget => isDesktop ? 'windows' : 'mobile';

  /// «حول التطبيق» — والنظامُ ومطوّرُه مشتركان في `mousqe_ui`.
  static const AboutAppInfo about = AboutAppInfo(
    title: launcherName,
    summary: 'تطبيقُ «نزلاً» للأستاذ ووليّ الأمر والطالب والإدارة، على الهاتف والحاسوب: '
        'دخولٌ واحد، ولكلٍّ شاشاتُه بحسب حسابه، ويعمل دون اتصال ويتزامن حين يعود.',
  );
}

/// أسطحُ التطبيق (صفاتُ الدخول)، والترتيبُ ترتيبُ عرضها على حسابٍ يحمل أكثر من دور.
///
/// الأستاذُ ووليُّ الأمر والطالب كلٌّ منها **اسمُ دورٍ** على الخادم وقيمةُ `app` التي يُسجَّل بها
/// الجهاز — `NotifyGuardians` يرشّح بـ`app = guardian`. 🔄 1.3.0 — والإدارةُ صفةٌ واحدة لخمسة أدوار
/// ([roles])، تُسجَّل بقيمة تطبيق الإدارة القديم ([appId]) فلا يتغيّر شيءٌ على الخادم.
abstract final class Surface {
  static const String teacher = 'teacher';
  static const String guardian = 'guardian';
  static const String student = 'student';
  static const String admin = 'admin';

  static const List<String> all = [admin, teacher, guardian, student];

  /// أدوارُ الخادم التي تفتح كلَّ صفة (`RolesAndPermissionsSeeder::ROLES`).
  static const Map<String, Set<String>> roles = {
    admin: {'developer', 'super_admin', 'region_supervisor', 'admin', 'supervisor'},
    teacher: {teacher},
    guardian: {guardian},
    student: {student},
  };

  /// قيمةُ `app` في `devices/register` و`sync/pull?app=` — والإدارةُ بقيمتها قبل التطبيق الواحد.
  static String appId(String surface) => switch (surface) {
        admin => defaultTargetPlatform == TargetPlatform.windows ? 'admin_desktop' : 'admin_mobile',
        _ => surface,
      };

  static String label(String surface) => switch (surface) {
        admin => 'الإدارة',
        teacher => 'الأستاذ',
        guardian => 'ولي الأمر',
        student => 'الطالب',
        _ => surface,
      };
}
