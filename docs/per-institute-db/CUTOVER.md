# نقل الإنتاج من MySQL إلى ملف SQLite لكل معهد: خطوات المالك

**المرحلة:** 11.3 ([PHASE-11-STAGES.MD](../phases/PHASE-11-STAGES.MD))
**الأمر:** `php artisan institutes:split`
**آخر تحديث:** 2026-11-23

## الخلاصة

**ما يفعله النقل:**
- ينسخ قاعدة MySQL الحالية إلى ملفات: قاعدة مركزية فيها الحسابات والأدوار وسجل المعاهد، وملف لكل معهد فيه بياناته.
- **لا يكتب في MySQL أبداً**، فيبقى الموقع عليها حتى تغيّر `.env` بيدك. والرجوع قبل فتح الموقع سطر واحد.

**ما يبقى بعد النقل كما هو:**
- **حسابات المستخدمين وتوكناتهم:** لا يخرج أحد من التطبيق.
- **مؤشرات الأجهزة:** لا يعيد جهاز تنزيل معهده.
- **معرّفات الصفوف:** كما هي.

**مدة التوقف المتوقعة:** دقائق للبيانات الحالية (60 MB).

---

## 0. قبل أي شيء

| الشرط | كيف تتحقق |
|---|---|
| الإصدار الذي فيه المرحلة 11.4 (النسخ إلى Telegram) منشور ويعمل على MySQL كما هو | `php artisan list institutes` يعرض `institutes:split`. **لا تنقل قبل 11.4:** النسخ الاحتياطي في الوضع الجديد يحتاجها، وبدونها لا تُنسخ ملفات المعاهد |
| `BACKUP_PASSWORD` وإعدادات Telegram في `shared/.env` | من دليل 11.4 |
| نسخة Hostinger اليومية حديثة | hPanel ← Backups |
| معظم الأجهزة النشطة على إصدار حديث | شاشة `system/devices` |

**لا تحتاج قاعدة جديدة في hPanel.** الملفات تُكتب في القرص داخل `shared/databases/`.

كل الأوامر عبر SSH من `~/domains/nuzuln.com/nuzuln`، واستعمل مسار PHP الذي يعرضه `deploy/hostinger/php.sh`. الأمثلة تكتبه `php`.

---

## 1. بروفة بلا أي مساس بالموقع

الأمر يقرأ MySQL ويكتب في مجلد البروفة وحده:

```bash
php artisan institutes:split --to=$HOME/rehearsal/databases
```

**النجاح يعني** أن يظهر في آخره:

```text
تطابق N جدولاً صفّاً صفّاً في المركزية و M ملفَّ معهد.
```

- **رسالة تبدأ بـ«ترحيلات المصدر غير خط الأساس»:** الإصدار المنشور أحدث من القاعدة. شغّل `php artisan migrate --force` أولاً، أو أرسلها لي.
- **سطر «لا ينتمي إلى معهد — لم يُنقل»:** صفوف يتيمة في القاعدة الحالية لا يراها أحد اليوم. لا توقف النقل، لكن أرسلها لي.
- **أي رسالة أخرى:** أرسلها لي قبل المتابعة.

**يُنصح ببروفتين ناجحتين.** تُعاد البروفة فوق السابقة بـ`--force`. ثم احذف البروفة:

```bash
rm -rf $HOME/rehearsal
```

---

## 2. النقل في نافذة صيانة

اختر وقتاً خارج الحلقات. الأجهزة تعمل بلا نت وتنتظر طوابيرها، فلا يضيع تفقّد.

**2.1** عطّل مهمتي Cron في hPanel (`schedule:run` و`queue:work`).

**2.2** أوقف الموقع وخذ نسخة MySQL الأخيرة:

```bash
php artisan down --retry=60
php artisan mousqe:backup
```

**2.3** انقل إلى المجلد الدائم:

```bash
php artisan institutes:split --to=$HOME/domains/nuzuln.com/shared/databases
```

**توقف هنا إن لم تظهر رسالة «تطابق».** الموقع ما زال على MySQL، فارجع بـ`php artisan up` وأرسل لي الرسالة.

**2.4** اعرف المسار المطلق للمجلد، لأنك ستكتبه في `.env`:

```bash
echo $HOME/domains/nuzuln.com/shared/databases
```

**2.5** عدّل `~/domains/nuzuln.com/shared/.env`:
- علّق أسطر MySQL بـ`#`، ولا تحذفها: هي طريق الرجوع.
- أضف ما يلي، واستبدل `/home/…` بالمسار من 2.4:

```dotenv
# DB_CONNECTION=mysql
# DB_HOST=127.0.0.1
# …بقية أسطر MySQL معلّقة

DB_CONNECTION=sqlite
DB_LAYOUT=per_institute
DB_DATABASE=/home/…/domains/nuzuln.com/shared/databases/central.sqlite
INSTITUTES_DB_PATH=/home/…/domains/nuzuln.com/shared/databases/institutes
DB_JOURNAL_MODE=wal
DB_BUSY_TIMEOUT=5000
DB_SYNCHRONOUS=normal
DB_TRANSACTION_MODE=IMMEDIATE
```

**2.6** طبّق الإعدادات وافحص **قبل** الفتح:

```bash
php artisan optimize
php artisan db:show
php artisan sync:audit
php artisan mousqe:backup
```

| الأمر | ما يجب أن تراه |
|---|---|
| `db:show` | SQLite ومسار `central.sqlite` |
| `sync:audit` | «تيّار المزامنة سليم» لكل معهد |
| `mousqe:backup` | نسخة تصل قناة Telegram |

**2.7** افتح الموقع وأعد تفعيل Cron:

```bash
php artisan up
```

**2.8** جرّب الخطوات التالية:
1. ادخل اللوحة بحساب مدير معهد، وتأكد أن حلقاته وطلابه ظاهرون.
2. ادخل بحساب المبرمج وبدّل بين معهدين.
3. من تطبيق أستاذ تفقّد طالباً، ثم تأكد أن التفقد وصل اللوحة.

---

## 3. المتابعة أول أسبوع

```bash
php artisan sync:audit
```

يومياً لمدة أسبوع، مع مراجعة Sentry وشاشة `system/devices` في كل معهد.

---

## 4. الرجوع

| متى | ما تفعله | الأثر |
|---|---|---|
| قبل `php artisan up` (2.7) | أزل التعليق عن أسطر MySQL في `.env`، واحذف أو علّق الأسطر الجديدة، ثم `php artisan optimize` و`php artisan up` | آمن تماماً: MySQL لم تُمَس |
| بعد فتح الموقع | **لا ترجع إلى MySQL.** كل ما كُتب بعد الفتح موجود في الملفات وحدها. أرسل لي المشكلة لنصلحها على الملفات | الرجوع يفقد كتابات ما بعد الفتح |

---

## 5. التنظيف بعد 30 يوماً

- **قاعدة MySQL (`u683697138_nuzuln`):** أبقها في hPanel 30 يوماً دون مساس، ثم احذفها من Databases ← Management ← ⋮. إن احتجت مرجعاً قديماً فنسخة 2.2 محفوظة.
- **`shared/database.sqlite`** (الملف القديم من قبل MySQL): يُحذف بعد التأكد أنه لم يعد مستعملاً.

---

## 6. ما يتغيّر في النشر بعد النقل

يتعرّف `deploy/hostinger/deploy-release.sh` على `DB_LAYOUT=per_institute` من `.env`، فيفعل ما يلي تلقائياً:
- يتحقق من `shared/databases/central.sqlite` ومجلد `institutes/`.
- يرحّل المركزية بـ`migrate`، ثم كل ملف معهد بـ`institutes:migrate`.
- إن فشل ترحيل أي ملف توقّف النشر، وبقي الموقع على نسخته السابقة.

**لا خطوة جديدة عليك عند النشر.**
