# نزلاً — التطبيق

الأستاذ ووليّ الأمر والطالب **والإدارة** في تطبيقٍ واحد (`com.timeofcode.nuzuln`)، على أندرويد (Google Play
وAPK من الخادم) وويندوز. 🔄 1.3.0 — كانت الإدارةُ تطبيقاً منفصلاً (`apps/admin_desktop`) حتى 1.2.5:
[docs/UNIFIED-APP-1.3.0.md](../../docs/UNIFIED-APP-1.3.0.md).

## كيف تُحسم الصفة

- الدخولُ واحد. الخادمُ يردّ أدوارَ الحساب مع التوكن (`POST /auth/login`)، و`SessionController` في `mousqe_core`
  يختار منها صفةً بحسب `Surface.roles` (`lib/src/config.dart`):

  | الصفة | أدوارُ الخادم | `app` المرسَلة للخادم |
  |---|---|---|
  | `admin` («الإدارة») | `developer` · `super_admin` · `region_supervisor` · `admin` · `supervisor` | `admin_mobile` على أندرويد · `admin_desktop` على ويندوز |
  | `teacher` | `teacher` | `teacher` |
  | `guardian` | `guardian` | `guardian` |
  | `student` | `student` | `student` |

  وقيمُ `app` هي قيمُ التطبيقات المنفصلة قبل 1.3.0، فلا تتغيّر مؤشّراتُ المزامنة ولا «الأجهزة المزامِنة» على الخادم.
- حسابٌ يحمل أكثرَ من صفة يُسأل «الدخول بصفة…»، وحسابٌ بلا صفةٍ منها يُردّ ويُبطَل توكنُه.
- الصفةُ تُحفظ في `app_state`، وتُمسح عند الخروج: الهاتفُ العائلي لا يورّث صفةَ الأب للابن.

## الحسابات على الجهاز

- **لكلّ حسابٍ مخزنُه** (`mousqe.sqlite` للأوّل، `mousqe_<id>.sqlite` لما بعده) وتوكنُه ومعرّفُ جهازه وطابورُه.
  والتبديلُ (`AccountSwitcher`) يُغلق مخزناً ويفتح آخر، بلا كلمة مرور.
- **كلُّ صفةٍ حسابٌ مستقلّ:** أستاذٌ هو مشرفٌ أيضاً يُحفظ مرّتين — «أستاذ» و«إدارة» — فلا تختلط طوابيرُهما. وحين
  يُضاف اسمُ دخولٍ محفوظ ثانيةً، تأتي في حوار الصفة الصفةُ غيرُ المحفوظة أوّلاً.
- **انتهاءُ الجلسة (`401`) لا يحذف الحساب:** يبقى مخزنُه وطابورُه، ويُعلَّم «يحتاج دخولاً»، ويفتح على شاشة
  الدخول باسمه. الخروجُ المتعمَّد وقفلُ الحساب وحدهما يُزيلانه — أو «إزالة هذا الحساب من الجهاز» بعد تحذيرٍ
  بعدد ما لم يصل الخادم.

## ويندوز

- `windows/`: الملفُّ التنفيذيُّ `nuzuln.exe`، والشركةُ والمنتج `Nuzuln`، فمجلّدُ البيانات
  `%APPDATA%\Nuzuln\Nuzuln` — **هي أسماءُ برنامج الإدارة قبل 1.3.0، ولا تُغيَّر**: عليها يقوم التحديثُ الذاتي
  (يشترط اسمَ الملف التنفيذي) وبقاءُ بيانات من حدّث.
- المخزنُ على ويندوز في مجلّد البيانات لا في «المستندات» (`databaseDirectory()` في `mousqe_core`).
- `di/windows_migration.dart`: أوّلُ إقلاعٍ بعد التحديث يجعل `mousqe_admin.sqlite` ملفَّ الحساب الأوّل، ويكتب
  صفةَ الإدارة إن كانت الجلسةُ قائمة — فيُكمل المشرفُ على جلسته وطابوره.
- **بلا Firebase:** الإشعاراتُ لأندرويد وحده. ووصلةُ `firebase_core` على ويندوز تنزّل Firebase C++ SDK في كل
  بناء، فتُستبدل في البناء ببديلٍ لا يفعل شيئاً (`windows/firebase_core_stub/`، و`add_subdirectory` في
  `windows/CMakeLists.txt`).
- النافذة (`lib/src/window/`): حجمٌ أدنى 1024×700، وتُحفظ بمقاسها وموضعها.

## الواجهة على الشاشة العريضة

من 600px تحلّ القائمةُ الجانبية محلَّ الشريط السفلي (`AdaptiveShell` في `mousqe_ui`)، والمحتوى في عمودٍ
مقروء، ولكلّ لسانٍ ملّاحُه فيبقى ما فُتح منه إلى جانب القائمة. والإدارةُ بهيكلها نفسِه على الحاسوب والهاتف
(`features/admin/shell/`).

## البنية

```text
lib/
  main.dart               الإقلاع: Firebase (أندرويد) · ترحيلُ ويندوز · الحسابات · النافذة · التحديث
  src/
    app.dart              NuzulApp — يوجّه حسب الصفة، ويشغّل مزامنةَ الأستاذ أو الإدارة
    config.dart           AppConfig و Surface
    di/                   NuzulDependencies · AccountSwitcher · windows_migration
    screens/              الدخول وورقة الحسابات
    window/               نافذةُ ويندوز
    features/
      admin/              شاشاتُ الإدارة (كانت apps/admin_desktop)
      teacher/ guardian/ student/
windows/                  مشغّلُ ويندوز (كان apps/admin_desktop/windows)
```

## الإشعارات (Firebase)

لأندرويد وحده (`firebase_messaging` لا يدعم ويندوز). وبلا `google-services.json` يعمل التطبيقُ كاملاً **بلا
إشعارات**؛ ولتفعيلها:

1. أضِف تطبيق أندرويد `com.timeofcode.nuzuln` في مشروع Firebase `mousqe`.
2. من `apps/nuzuln` شغّل `flutterfire configure`، فيكتب `android/app/google-services.json` ويجدّد `lib/firebase_options.dart`.

ما بقي لاكتمال التطبيق خطوةً خطوة: [NEXT-STEPS.md](NEXT-STEPS.md).
