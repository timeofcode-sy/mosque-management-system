# اختبار الحمل (k6)

كم مستخدماً يعمل في نزلاً في الوقت نفسه قبل أن يبطؤ؟ هذا المجلد يجيب بالقياس على **نسخة العرض** (`NUZULN_DEMO=true`)،
لا على خادم المعاهد: الاختبار يُنشئ مئات الحسابات ويُغرق الخادم بالطلبات.

آخر تقرير: [docs/load-test/index.html](../docs/load-test/index.html).

| الملف | عمله |
|---|---|
| `prepare.php` | يُنشئ حسابات اللوحة ورموز التطبيقات لكل دور ويكتبها في JSON. يرفض العمل خارج نسخة العرض |
| `scenario.js` | المستخدم الافتراضي: 20% لوحة، 20% أساتذة، 30% أولياء أمور، 20% طلاب، 10% برنامج الإدارة |
| `run.ps1` | المستويات واحداً بعد الآخر (100، 200، 500، 1000 …) مع مراقبة المعالج والذاكرة، ويتوقّف عند أوّل انهيار |
| `report.py` | التقرير: صفحة HTML واحدة بمخططاتها وجداولها |

## التشغيل محلياً

```powershell
# 1. نسخة عرض محلية بإعدادات الإنتاج (.env كما في docs/DEPLOYMENT.md §ب.6 مع NUZULN_DEMO=true)
php artisan demo:reset
php artisan optimize

# 2. الحسابات والرموز
php loadtest/prepare.php backend $env:TEMP\users.json

# 3. المستويات، ثم التقرير
.\loadtest\run.ps1 -Users $env:TEMP\users.json -Label after
python loadtest/report.py --out docs/load-test/index.html "بعد=loadtest/results/<المجلد>"
```

يُفضَّل خادمٌ متعدّد العمليات (Apache أو Nginx مع PHP-FPM) مع OPcache، لا `php artisan serve`: الأخير يخدم طلباً واحداً في المرّة فيقيس نفسَه لا النظام.

## على السيرفر

بعد نشر نسخة العرض (docs/DEPLOYMENT.md §ج):

```powershell
.\loadtest\run.ps1 -Users users.json -BaseUrl https://demo.nuzuln.com -Levels 50,100,200,300 -Label server -NoMonitor
```

ابدأ بمستويات صغيرة: الاستضافة المشتركة تحدّ عدد العمليات، وشبكة CDN قد تعدّ الإغراق هجوماً فتحجب عنوانك. و`prepare.php` يُشغَّل على السيرفر نفسه (أو تُنقل قاعدة نسخة العرض المحلية بعد تجهيزها).

## تعريف «يتحمّل»

مستوى ناجح حين يبقى زمن p95 لكل الطلبات دون **ثانية** والطلبات الفاشلة دون **1%**. وكل مستخدم افتراضي يقرأ الشاشة 2–6 ثوانٍ فقط قبل التالية — أقسى من الواقع — فالرقم حدٌّ أدنى.
