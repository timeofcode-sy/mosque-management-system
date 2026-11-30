# تشغيل نزلاً: محلياً للتجربة وعلى الخادم الرئيسي

يغطي هذا الملف طريقتين لتشغيل الموقع (اللوحة + الـ API)، وكيف يتصل به تطبيقا نزلاً (الهاتف والإدارة) في كل منهما.

| | متى | الخادم | الاتصال |
|---|---|---|---|
| **أ. محلي** | تجربة، أو مسجد بلا إنترنت | حاسوب في الشبكة نفسها (أو نقطة اتصال منه) | `http://<IP>:8000` |
| **ب. الرئيسي** | الإنتاج | Hostinger Cloud على `nuzuln.com` | `https://nuzuln.com` |

التطبيقات تُبنى بعنوان افتراضي (`https://nuzuln.com/api/v1`)، ويُبدَّل من **شاشة البدء بثلاث نقرات على الشعار**: الخادم الرئيسي أو «خادم محلّي» (انظر §أ.4). فنسخة واحدة من التطبيق تصلح للطريقتين.

---

## أ. تشغيل محلي على شبكة مشتركة

### أ.1 المتطلبات على الحاسوب الذي يعمل خادماً (ويندوز)

PHP 8.3 أو أحدث (يُفضَّل 8.4) مع إضافات `pdo_sqlite` و`mbstring` و`openssl` و`curl` و`fileinfo` و`intl`، وComposer، وNode 20 أو أحدث.

### أ.2 تجهيز الباك إند (مرة واحدة)

```powershell
cd backend
composer install
npm ci
npm run build                     # يبني CSS والخطوط في public/build
copy .env.example .env
php artisan key:generate
php artisan migrate --seed        # قاعدة SQLite ومعهد تجريبي كامل
php artisan storage:link
```

- إن كانت القاعدة مبذورة من قبل فالبذر يتخطى المعهد التجريبي ويكتب تنبيهاً، ولا يسقط. ولقاعدة **نظيفة** (تمسح كل بياناتها) شغّل `php artisan migrate:fresh --seed`.
- إن ظهر «The [public/storage] link already exists» فهو سليم: الرابط موجود.
- إن ظهر تحذير «The lock file is not up to date» فقد صُحّح في المستودع (`composer update --lock`)؛ اسحب آخر نسخة.

في `.env` ضع عنوان الحاسوب بدل `localhost` (يظهر في الروابط والتنبيهات): `APP_URL=http://192.168.1.10:8000`.

### أ.3 التشغيل

```powershell
php artisan serve --host=0.0.0.0 --port=8000
php artisan queue:listen          # نافذة ثانية: الطابور (database)
```

`--host=0.0.0.0` هو ما يجعل الخادم مرئياً من الشبكة؛ بدونه يُقبل `localhost` وحده.

**بعد كل تحديثٍ للشيفرة** شغّل `php artisan view:cache` قبل `serve`. خادمُ `artisan serve` على ويندوز يخدم طلباً
واحداً في كل مرة، وحدُّ الثلاثين ثانية فيه وقتُ ساعةٍ لا وقتُ معالج: أولُ زيارةٍ بعد التحديث كانت تترجم قوالبَ اللوحة كلَّها
(Flux) فيتأخّر ما بعدها، وقد يسقط طلبٌ منتظِرٌ بـ«Maximum execution time of 30 seconds exceeded» في سطرٍ لا ذنب له
(`flux/sidebar/collapse.blade.php` مثلاً). والقوالبُ المترجمةُ سلفاً تُزيل ذلك.

1. اعرف عنوان الحاسوب: `ipconfig` ثم عنوان IPv4 للمحوّل الفعّال (مثل `192.168.1.10`).
2. افتح المنفذ في جدار ويندوز (PowerShell كمدير):

   ```powershell
   New-NetFirewallRule -DisplayName "Nuzuln dev 8000" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow -Profile Private
   ```

   وتأكد أن الشبكة معرَّفة «خاصة» (Private)، فقاعدة الجدار أعلاه لا تسري على الشبكات العامة.
3. جرّب من هاتف على الشبكة نفسها: افتح `http://192.168.1.10:8000` في المتصفح. تظهر الصفحة الرئيسية للموقع.
4. **لا إنترنت؟** فعّل نقطة اتصال (Mobile Hotspot) من إعدادات ويندوز وصِل الهواتف بها. عنوان الحاسوب عليها غالباً `192.168.137.1`، فاستعمله بدل عنوان الشبكة.

حسابات التجربة (من `DemoInstituteSeeder`، وكلمة المرور `password` للجميع):

| الدور | اسم المستخدم |
|---|---|
| مشرف المعهد | `admin1000` (أو `admin@mousqe.test`) |
| مشرف أعلى | `sadmin1000` |
| مبرمج | `dev1000` |

حسابات الأستاذ والطالب وولي الأمر مولَّدة في قاعدة البيانات؛ اعرضها من اللوحة (**بيانات الدخول**) أو من شاشة «بيانات الدخول» في برنامج المكتب.

### أ.4 ربط التطبيقات بالخادم المحلي

في أي تطبيق (الأستاذ، ولي الأمر، الطالب، المكتب):

1. افتح التطبيق، وعلى شاشة البدء **انقر الشعار ثلاث نقرات متتابعة**.
2. اختر **خادم محلّي**، واكتب العنوان بلا بروتوكول: `192.168.1.10:8000` (إن حذفتَ المنفذ فالمفترض `8000`).
3. اضغط **حفظ**. يتحقق التطبيق أن العنوان خادم نزلاً فعلاً (يسأل `GET /auth/me`) ويعرض سبب الرفض إن فشل.
4. تبديل الخادم **يُخرجك من حسابك ويمسح بيانات الجهاز المحلية**، لأن الرموز والمعرّفات من خادم لا يعرفه الآخر. فلا تبدّل والعمل غير مزامَن.

يسمح أندرويد بالاتصال غير المشفّر (`usesCleartextTraffic`) في تطبيقات الهاتف الأربعة؛ ويفعل برنامج المكتب في ويندوز ذلك دون إعداد.

### أ.5 مشاكل شائعة

- **الهاتف لا يصل:** غالباً الجدار أو شبكة «عامة» أو الهاتف على شبكة غير الحاسوب. اختبر بالمتصفح أولاً.
- **تغيّر عنوان الحاسوب:** يمنحه الراوتر عنواناً جديداً أحياناً. ثبّته من الراوتر (حجز DHCP) أو أعد إدخاله في التطبيق.
- **صفحات بلا تنسيق:** لم يُنفَّذ `npm run build`.

---

## ب. الخادم الرئيسي على Hostinger Cloud

> أسماء القوائم في hPanel تتغيّر بين الخطط والإصدارات؛ الخطوات أدناه على نمط Hostinger عموماً ولم تُجرَّب على حسابك. تحقّق منها في لوحتك.

### ب.0 القرار باختصار

| السؤال | الجواب |
|---|---|
| ماذا يوضع على السيرفر؟ | **مجلّد `backend/` وحده.** التطبيقات (`apps/` و`packages/`) تُبنى على جهازك وتوزَّع ملفّاتٍ (APK وويندوز)، ولا مكان لها على السيرفر، ولا لـ`dist/` و`design/` و«temp data». |
| كيف يرتبط بـ git؟ | **استنساخٌ جزئي (sparse checkout) عبر SSH:** المستودع كلّه في git، لكنّ السيرفر يسحب مجلّد `backend/` وحده، ويحدَّث بعدها بـ`git pull`. |
| خيار «Deploy from Git» في معالج Hostinger؟ | **لا تستعمله.** ينسخ المستودع كاملاً إلى `public_html`، فيصير كلّ ملفٍّ فيه على الويب، ويكون جذرُ الموقع جذرَ المستودع لا `backend/public`. اختر **Set up manually** (أو موقعاً فارغاً بلا منشئ مواقع) ثم اتبع الخطوات أدناه. |
| أيّ قاعدة بيانات؟ | **SQLite عند الإطلاق** وهي ملفّ واحد: المحرّكُ نفسه الذي تمرّ عليه اختبارات النظام كلّها، وتنتقل به بياناتك الحالية كما هي (المعهد والطلاب والحسابات وكلمات السرّ المولّدة). وبإعدادات WAL في ب.6 يحتمل معهداً أو بضعة معاهد. أمّا MySQL فلاحقاً، بعد تجربة النظام عليه (ب.11). |

الشكل النهائي على السيرفر:

```text
~/nuzuln/                       ← المستودع (استنساخ جزئي)
└── backend/                    ← تطبيق Laravel
    ├── .env                    ← يُكتب على السيرفر، ليس في git
    ├── database/database.sqlite
    ├── storage/app/public/     ← الشعارات وصور الطلاب
    └── public/                 ← وحدَه يراه الويب
~/domains/nuzuln.com/public_html → ~/nuzuln/backend/public   (رابط رمزي)
```

### ب.1 ما يلزم في الخطة

- **PHP 8.4** (أو 8.3)، من hPanel: Websites ← Advanced ← PHP Configuration، مع إضافات `pdo_sqlite` و`sqlite3` و`mbstring` و`openssl` و`curl` و`fileinfo` و`intl` و`zip`.
- **وصول SSH:** من Advanced ← SSH Access فعّله، وسجّل الأمر الذي تعرضه اللوحة، وهو عادةً `ssh -p 65002 u123456789@<IP>`.
- **Cron Jobs** وشهادة **SSL** للنطاق `nuzuln.com`.

ادخل السيرفر من PowerShell على جهازك بأمر SSH الذي سجّلته، ثم تحقّق من الأدوات:

```bash
php -v          # يجب أن يكون 8.3 أو أحدث
composer -V
git --version   # 2.25 أو أحدث للاستنساخ الجزئي
```

إن ظهرت نسخة PHP أقدم في السطر مع أنّ اللوحة على 8.4، فاسأل دعم Hostinger عن مسار php 8.4 في SSH.

### ب.2 ربط السيرفر بالمستودع (مرّة واحدة)

المستودع خاصّ، فيحتاج السيرفر مفتاحاً يقرأ به المستودع وحده، ولا يستطيع الكتابة فيه (Deploy key):

```bash
ssh-keygen -t ed25519 -C "nuzuln-server" -f ~/.ssh/nuzuln_deploy -N ""
cat ~/.ssh/nuzuln_deploy.pub        # انسخ السطر كاملاً
```

في GitHub: المستودع ← **Settings ← Deploy keys ← Add deploy key**، والصق السطر، **واترك «Allow write access» مطفأً**.

ثم عرّف المفتاح لـ git على السيرفر، واستنسخ مجلّد `backend` وحده:

```bash
cat >> ~/.ssh/config <<'EOF'
Host github.com
  IdentityFile ~/.ssh/nuzuln_deploy
  IdentitiesOnly yes
EOF
chmod 600 ~/.ssh/config

cd ~
git clone --filter=blob:none --sparse git@github.com:timeofcode-sy/mosque-management-system.git nuzuln
cd nuzuln
git sparse-checkout set backend
ls backend/artisan                  # إن ظهر الملف فالاستنساخ سليم
```

### ب.3 تثبيت المكتبات

```bash
cd ~/nuzuln/backend
composer install --no-dev --optimize-autoloader
```

### ب.4 ما لا يأتي من git: ابنِه وانقله من جهازك

ثلاثة أشياء ليست في المستودع عمداً:

- **ملفّات الواجهة المبنية** (`public/build`)؛
- **البيانات:** القاعدة وصور الطلاب وشعار المعهد؛
- **مفتاح التطبيق** `APP_KEY`.

**1) أوقف العمل محلياً أولاً.** أغلق `php artisan serve` و`queue:listen`. وإن كانت أجهزةٌ مرتبطةً بالخادم المحلّي فزامنها قبل ذلك: تبديلُ الخادم في التطبيق يمسح ما لم يُزامَن (§أ.4).

**2) على جهازك، داخل `backend` في PowerShell:**

```powershell
npm ci
npm run build
php artisan mousqe:backup --path=..\dist\to-server     # لقطةٌ متّسقة: database.sqlite + uploads/ في zip واحد
Compress-Archive -Path public\build -DestinationPath ..\dist\to-server\build.zip -Force
```

لا تنسخ `database.sqlite` نسخاً مباشراً: أمرُ النسخ الاحتياطي يأخذ لقطةً سليمة ولو كانت القاعدة تُكتب لحظتها، ثم يتحقّق من سلامتها.

**3) ارفع الملفّين** إلى السيرفر بـ`scp` (موجودٌ في ويندوز)، أو من File Manager في hPanel:

```powershell
scp -P 65002 ..\dist\to-server\*.zip u123456789@<IP>:~/
```

**4) على السيرفر:**

```bash
cd ~/nuzuln/backend
unzip -o ~/build.zip -d public/                   # يُنشئ public/build
mkdir -p ~/restore && unzip -o ~/mousqe-*.zip -d ~/restore
cp ~/restore/database.sqlite database/database.sqlite
mkdir -p storage/app/public && cp -r ~/restore/uploads/. storage/app/public/
rm -rf ~/restore ~/mousqe-*.zip ~/build.zip
```

`dist/` غير متتبَّع في git، فلا يدخل المستودعَ شيءٌ من هذه الملفّات.

### ب.5 جذر الموقع

جذرُ الويب يجب أن يكون `backend/public` وحده. هكذا لا يُطلب من المتصفّح `.env` ولا القاعدة.

```bash
cd ~/domains/nuzuln.com
mv public_html public_html.old                    # احتفظ بالقديم حتى تتأكّد
ln -s ~/nuzuln/backend/public public_html
```

إن كان مسار النطاق عندك غير `~/domains/nuzuln.com`، فهو المجلّد الذي فيه `public_html` في File Manager.

### ب.6 ملفّ البيئة `.env` على السيرفر

```bash
cd ~/nuzuln/backend
cp .env.example .env
nano .env
```

عدّل الأسطر التالية. **انسخ `APP_KEY` من `backend/.env` على جهازك حرفاً بحرف، ولا تشغّل `key:generate`**: كلماتُ السرّ المولّدة (صفحة بيانات الدخول) مشفّرةٌ بهذا المفتاح، والمفتاحُ الجديد يجعلها غير مقروءة.

```ini
APP_NAME=نزلاً
APP_ENV=production
APP_KEY=base64:…                      # من جهازك
APP_DEBUG=false
APP_URL=https://nuzuln.com
APP_TIMEZONE=Asia/Damascus
APP_LOCALE=ar
APP_FALLBACK_LOCALE=ar

DB_CONNECTION=sqlite                  # ولا تكتب DB_DATABASE: المسار الافتراضي database/database.sqlite
DB_JOURNAL_MODE=wal                   # القارئ لا يوقف الكاتب
DB_BUSY_TIMEOUT=5000                  # ينتظر 5 ثوانٍ بدل أن يسقط بـ«database is locked»
DB_SYNCHRONOUS=normal
DB_TRANSACTION_MODE=IMMEDIATE         # المعاملة تنتظر قفل الكتابة بدل أن تسقط بـ«database is locked»

# الجلسات والكاش (ومعه عدّادات السقوف) في ملفّات لا في القاعدة: SQLite كاتبٌ واحد في اللحظة،
# وكانا يكتبان فيها مع كل طلب. قيس الفرق في docs/load-test (1% أخطاء عند 100 مستخدم ← صفر حتى 500).
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=database

LOG_LEVEL=warning

# بريد حقيقي بدل log (استعادة كلمة المرور): بيانات SMTP من hPanel
MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=<البريد>
MAIL_PASSWORD=<كلمة المرور>
MAIL_FROM_ADDRESS=<البريد>

# تنبيهات ولي الأمر (Firebase): مسار ملف حساب الخدمة، خارج المجلد العام
FIREBASE_CREDENTIALS=/home/<مستخدم>/nuzuln-secrets/firebase-credentials.json

# النسخ الاحتياطي الليلي: خارج المجلد العام
BACKUP_PATH=/home/<مستخدم>/nuzuln-backups
BACKUP_KEEP_DAYS=14

# أرشيف سجلّ التغييرات: ملفٌّ مضغوطٌ لكل يوم (mousqe:archive-change-log كل ليلة)، خارج المجلد العام
CHANGE_LOG_ARCHIVE_PATH=/home/<مستخدم>/nuzuln-change-log
CHANGE_LOG_KEEP_DAYS=30                # النسخُ الأقدم التي حلّت محلَّها أحدث تخرج من القاعدة إلى الأرشيف

# بيانات التواصل في الصفحة الرئيسية (اختيارية؛ ما لم يُضبط لا يُعرض)
NUZULN_PHONE=
NUZULN_EMAIL=
```

### ب.7 أول تشغيل

```bash
cd ~/nuzuln/backend
chmod -R 775 storage bootstrap/cache database   # SQLite يكتب ملفّاتٍ بجانب القاعدة (-wal و-shm)
php artisan migrate --force                     # يطبّق ما استجدّ على القاعدة المنقولة ولا يمسح شيئاً
php artisan storage:link
php artisan optimize                            # config وroute وview مخزَّنة سلفاً
```

**لا تشغّل `db:seed` ولا `key:generate`.** القاعدة المنقولة فيها الأدوار والمناهج والصفات والمعهد. والبذرُ الكامل يضيف معهداً تجريبياً وحساباتٍ بكلمة السرّ `password`.

**تحقّق** من أنّ النقل سليم:

1. افتح `https://nuzuln.com` وسجّل الدخول.
2. افتح صفحة حلقة: يجب أن تظهر صور الطلاب.
3. افتح **بيانات الدخول**: تظهر كلمات السرّ المولّدة إن كان `APP_KEY` صحيحاً.

ثم احذف `public_html.old`.

**بدّل كلمتَي السرّ الافتراضيتين فوراً:** في القاعدة حسابان كلمةُ سرّهما `password`، هما `sadmin1000` و`dev1000`. ادخل بكلٍّ منهما وغيّرها من **الإعدادات الشخصية**، أو احذف ما لا تحتاجه منهما من **المستخدمون**.

### ب.8 المهام المجدولة والطابور (إلزامية)

لارافيل لا يوقظ نفسه. من hPanel ← Advanced ← **Cron Jobs** أضف مهمتين:

| التكرار | الأمر |
|---|---|
| كل دقيقة | `cd ~/nuzuln/backend && php artisan schedule:run >> /dev/null 2>&1` |
| كل دقيقة | `cd ~/nuzuln/backend && php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1` |

المهمة الأولى تشغّل **النسخ الاحتياطي الليلي** في الثانية صباحاً، وبدونها لا تُكتب نسخ ولا يظهر خطأ. والثانية تعالج الطابور بدل عاملٍ دائم، وهو غير متاحٍ عادةً في هذه الخطط.

**تنزيلُ نسخةٍ من غير SSH** 🆕 1.0.5: شاشةُ **النسخ الاحتياطية** في اللوحة (`/system/backups`) وبابُها في برنامج الإدارة،
للمبرمج وحده. زرُّ «صدِّر نسخةً الآن» يكتب أرشيفاً جديداً (القاعدة ورفوعات المعاهد، كالنسخة الليلية تماماً) في
`BACKUP_PATH` ثم يُنزّله، وتحته قائمةُ النسخ الليلية للتنزيل. وعلى MySQL يحتاج `mysqldump` على السيرفر كالنسخة الليلية.

### ب.8.1 سجلّ التغييرات وأرشيفه

`change_log` هو ما تتزامن به الأجهزة، فلا يخرج من القاعدة كلُّه: الجهازُ الجديد يبني بياناته منه، والغائبُ يسحب منه ما فاته.
ما يجري كلَّ ليلة في الواحدة والنصف:

1. **أرشفة:** قيودُ كل يومٍ مضى في ملف `CHANGE_LOG_ARCHIVE_PATH/2026/10/change-log-2026-10-21.jsonl.gz` (سطرٌ لكل قيد: الوقت والجدول والعملية ومن غيّر ومن أيّ جهاز والحمولة كاملة). تُنزَّل من **سجل التغييرات ← الأرشيف اليومي**.
2. **ضغط:** يخرج من القاعدة كلُّ قيدٍ أقدم من `CHANGE_LOG_KEEP_DAYS` يوماً حلّت محلَّه نسخةٌ أحدث للسجلّ نفسه، بعد أن يكون في الأرشيف. ويبقى آخرُ حالٍ لكل سجلّ، وهو ما تحتاجه الأجهزة.

انسخ مجلّد الأرشيف دورياً مع النسخ الاحتياطية: هو التاريخُ الكامل للمراجعة.

### ب.8.2 محو التجربة قبل الإطلاق (مرّة واحدة)

الإطلاق كان عند مغرب 2026-10-20. يمحو هذا جلساتِ التفقّد وحضورها وتفقّد الأساتذة والتسميع والنقاط والسبر وأعذار الغياب قبل تلك اللحظة، والأجهزةَ التي لم تتصل بعدها والتعارضات. ويُبقي الطلاب والحلقات والإعلانات والصفات والحفظ السابق المستورد. تصل الأجهزةَ عمليّاتُ الحذف في مزامنتها التالية.

```bash
cd ~/nuzuln/backend
php artisan mousqe:backup                                                   # نسخةٌ قبل أيّ محو
php artisan mousqe:purge-activity --before=2026-10-20 --sunset --dry-run   # الأعداد فقط: راجعها
php artisan mousqe:purge-activity --before=2026-10-20 --sunset --force     # المحو
```

بلا SSH: ضع الأوامر الثلاثة في مهمّة Cron مؤقّتة كما في أوّل تشغيل، مع `>> storage/logs/deploy.log 2>&1`، واقرأ السجلّ ثم احذف المهمّة.

### ب.9 التحديث لاحقاً: من GitHub

منذ 2026-10-22 لا يُحدَّث السيرفر يدوياً. الكود في مجلّدات إصدارات، والبيانات في `shared/` لا يمسّها التحديث:

```text
~/domains/nuzuln.com/
  public_html  →  nuzuln/public
  nuzuln       →  releases/<الإصدار الحالي>
  releases/    آخرُ 5 إصدارات (للرجوع)
  shared/      .env · database.sqlite · storage/ · logs/deploy.log · previous-release
```

**النشر:** 🔄 **منذ 1.0.8 يجري وحده مع كل إصدار:** حين يُدفع وسم `apps-v<الإصدار>` ويُخرج **Release apps** إصدارَه،
يُطلق **Deploy Hostinger** على **الوسم نفسه** باسم `v<الإصدار>-web` — فيرتبط كلُّ نشرٍ في صفحة Deployments بإصداره
لا بـ `main`. والبيتا وإعادةُ بناء وسمٍ قديم لا تنشران.

ولنشرٍ يدويّ (تصحيحٌ للموقع بين إصدارين): GitHub ← Actions ← **Deploy Hostinger** ← Run workflow، و**اختر الوسم في
«Use workflow from»** لا `main`، واسمُ الإصدار `v<الإصدار>-web`. ثم يجري وحده:

1. **الاختبارات وفحص التنسيق.** إن فشل اختبارٌ واحد توقّف كلُّ شيء ولم يُرفع شيء.
2. **بناء نسخة الإنتاج:** `composer --no-dev` و`npm run build`، ورفعُها إلى `releases/<الاسم>/` (بلا `.env` ولا القاعدة ولا `storage`).
3. **على السيرفر** (`deploy/hostinger/deploy-release.sh`): ربطُ `shared` ← **نسخةٌ احتياطية** ← الترحيل ← `optimize` ← تبديلُ `nuzuln` إلى الجديد بخطوةٍ واحدة ← حذفُ ما زاد على 5 (لا تُحذف الحاليةُ ولا السابقة أبداً).
4. **طلبُ الموقع فعلاً** (`/up` و`/login`). إن لم يُجب **عاد إلى النسخة السابقة وحده**.

أيُّ خطأ قبل التبديل يُبقي الموقعَ على نسخته كما هو. والمخرجاتُ في سجلّ Actions وفي `shared/logs/deploy.log`.

**الرجوع يدوياً** إلى النسخة السابقة، أو إلى نسخةٍ بعينها:

```bash
bash ~/domains/nuzuln.com/nuzuln/deploy/hostinger/rollback.sh
bash ~/domains/nuzuln.com/nuzuln/deploy/hostinger/rollback.sh v1.0.0-beta.10-web
```

يرجع الكود وحده؛ الترحيلاتُ إضافةٌ لا حذف فتبقى، والقاعدةُ قبلها في النسخة الاحتياطية التي أخذها النشر.

**الأسرار** (GitHub ← Settings ← Secrets and variables ← Actions):

| السرّ | القيمة |
|---|---|
| `HOSTINGER_HOST` | عنوان السيرفر من hPanel ← SSH Access |
| `HOSTINGER_PORT` | منفذ SSH (`65002`) |
| `HOSTINGER_USER` | اسم مستخدم SSH |
| `HOSTINGER_SSH_KEY` | المفتاح **الخاص** لمفتاح النشر (لا مفتاحك الشخصي) |
| `HOSTINGER_KNOWN_HOSTS` | بصمة السيرفر: ناتج `ssh-keyscan -p 65002 <العنوان>` |

**مهامّ Cron** تشير إلى `domains/nuzuln.com/nuzuln/…` (الرابط) لا إلى `releases/…`، فتتبع كلَّ نسخةٍ جديدة وحدها.

لا تنقل القاعدة إلى السيرفر مرّةً ثانية: هو مصدرُ البيانات، والقاعدة المحلية للتجربة فقط.

### ب.9.1 محرّكات البحث (منذ 1.0.7)

الموقعُ العام يكتب رابطَه القانونيّ وخريطتَه وبطاقاتِ المشاركة من **`APP_URL`** لا من الطلب، فيجب أن يكون في
`shared/.env` بالضبط `APP_URL=https://nuzuln.com` (بلا `www` ولا شرطةٍ أخيرة). ومنه أيضاً يُحال `www.nuzuln.com`
بـ 301 إلى `nuzuln.com` (`App\Http\Middleware\CanonicalHost`)، فلا حاجة إلى تحويلٍ في hPanel.

| الرابط | ما فيه |
|---|---|
| `/sitemap.xml` | صفحاتُ `config/site.php` بعناوينها الرسمية — صفحةٌ عامة جديدة تُضاف هناك |
| `/robots.txt` | ملفٌّ ثابت في `public/`، وفيه رابطُ الخريطة |
| `/brand/og/nuzuln-og.png` | صورةُ المشاركة؛ تُعاد من `scripts/og-image.html` (الأمرُ في رأسه) |
| `/indexnow.txt` | مفتاحُ [IndexNow](https://www.indexnow.org/): بعد كل نشرٍ يُبلغ Deploy Hostinger محرّكاتِ Bing وYandex بصفحات الخريطة فتزورها من جديد. المفتاحُ عامٌّ لا سرّ |

**بعد أول نشرٍ لـ 1.0.7 (مرّةً واحدة):** أضِف `nuzuln.com` إلى Google Search Console وإلى Bing Webmaster Tools (يستورد من Google بنقرة) وأرسِل `https://nuzuln.com/sitemap.xml`،
وجرّب صفحةً في [Rich Results Test](https://search.google.com/test/rich-results) (الأسئلةُ الشائعة والمسار)، ثم أعِد فحص Seobility.

### ب.10 التطبيقات

لا إعداد إضافي: العنوان الافتراضي المبني فيها هو `https://nuzuln.com/api/v1`. ولتجربة النسخة الجديدة على خادم آخر من دون إعادة بناء، استعمل ثلاث نقرات على الشعار (§أ.4).

### ب.11 الانتقال إلى MySQL

جاهزٌ منذ 1.2.4، وخطواتُه الكاملة وخطةُ الرجوع في [docs/mysql-migration/REPORT.md](mysql-migration/REPORT.md). أمرُ النقل
`mousqe:move-database` يحفظ المعرّفات ويطابق كلَّ جدولٍ بعدده وبصمته، و`deploy-release.sh` يعمل على المحرّكين.

تولّد الحسابات أرقامَها بعبارة SQL كُتبت لتعمل على المحرّكين.

**بعد استعادة نسخةٍ قديمة على الخادم، أيّاً كان المحرّك،** ارفع `SYNC_EPOCH` في `.env` ثم `php artisan optimize`، فتعيد الأجهزةُ
بناء مخزنها وتُبقي طوابيرها، وإلا فاتتها صفوفٌ بصمت.

> نُفّذ الانتقال إلى MySQL في 2026-11-21، ثم قرّر المالك في 2026-11-23 الانتقال إلى ملف لكل معهد (ب.12).

### ب.12 ملف SQLite لكل معهد (المرحلة 11)

**الشكل:**
- مركزية في `shared/databases/central.sqlite`.
- ملف لكل معهد في `shared/databases/institutes/{uuid}.sqlite`.
- يُختار بـ`DB_LAYOUT=per_institute` في `.env`. الافتراض `single`، أي قاعدة واحدة كما كان.
- الأسباب والبنية في [PHASE-11-STAGES.MD](phases/PHASE-11-STAGES.MD).

**النقل من MySQL:** خطوات المالك في [per-institute-db/CUTOVER.md](per-institute-db/CUTOVER.md) (`institutes:split`).

**بعد النقل:**
- `deploy-release.sh` يرحّل المركزية ثم كل ملف (`institutes:migrate`)، ويرفض الإصدار إن فشل ملف.
- الأوامر الليلية تمر على كل ملف.

### ب.13 النسخ الاحتياطية إلى Telegram (المرحلة 11.4)

كل ليلة الساعة 02:00 يكتب `mousqe:backup` أرشيفاً مشفّراً بـAES-256 ويرسله إلى قناة Telegram خاصة. **الخادم يحتفظ بآخر نسخة وحدها**، والقديم في القناة.

| التخطيط | ما يُنسخ |
|---|---|
| `single` (اليوم على MySQL) | أرشيف واحد: القاعدة كاملة والرفوعات |
| `per_institute` | أرشيف للمركزية كل ليلة، وأرشيف لكل ملف معهد **تغيّر** منذ آخر نسخة، أو مضى عليه 7 أيام. فيه لقطة الملف، والصور والمرفقات التي تشير إليها صفوفه، و`manifest.json` |

**قواعد الإرسال:**
- لا يُرسل شيء بلا `BACKUP_PASSWORD`: الأمر يرفض ويفشل، فالبيانات فيها أسماء قاصرين وأرقام أهاليهم.
- الأرشيف الأكبر من 45 MB يُرسل أجزاءً (`….zip.001` و`….zip.002`…). 7-Zip يجمعها بفتح الجزء الأول.
- إرسال فاشل لا يحذف أي نسخة محلية، ويُبلَّغ عنه عبر Sentry.
- كل إرسال مسجّل في جدول `backup_uploads` في القاعدة المركزية: التاريخ، والمعهد، ومعرّف الرسالة، والبصمة.

**الإعداد، مرة واحدة:**
1. في Telegram افتح @BotFather، وأرسل `/newbot`، واحفظ الرمز (token).
2. أنشئ **قناة خاصة**، وأضف البوت إليها **مشرفاً** له صلاحية النشر.
3. اعرف معرّف القناة: أرسل فيها أي رسالة، ثم افتح `https://api.telegram.org/bot<الرمز>/getUpdates` من متصفحك. المعرّف رقم سالب يبدأ بـ`-100`.
4. في `shared/.env`:

   ```dotenv
   BACKUP_PASSWORD=<كلمة طويلة تحفظها خارج الخادم — فقدُها فقدُ النسخ>
   BACKUP_TELEGRAM_BOT_TOKEN=<الرمز>
   BACKUP_TELEGRAM_CHAT_ID=-100…
   ```

5. `php artisan optimize`، ثم جرّب:

   ```bash
   php artisan mousqe:backup --telegram-test   # رسالة تجريبية في القناة
   php artisan mousqe:backup                   # نسخة حقيقية الآن
   ```

**الاستعادة:**

| الحالة | الخطوات |
|---|---|
| معهد واحد (`per_institute`) | **1.** نزّل أرشيفه من القناة، وإن كان أجزاءً فاجمعها بـ7-Zip أولاً. **2.** ارفعه إلى الخادم. **3.** شغّل `php artisan institutes:restore <uuid المعهد> --file=<المسار>.zip`. **ماذا يحدث:** الملف الحالي يُنقل جانباً (`….before-restore-<الوقت>`) ولا يُحذف. اللقطة تُرحَّل إلى المخطط الحالي. الصور الناقصة تعود. وحقبة أجهزة ذلك المعهد وحده تُرفع (`sync_epoch`)، فتعيد بناء مخزنها وتحتفظ بطوابيرها. **ولا يرجع معهد آخر إلى الوراء.** الأمر يرفض أرشيف معهد آخر |
| القاعدة كاملة (`single`) | افتح الأرشيف بـ7-Zip وكلمة `BACKUP_PASSWORD`، واستعد التفريغ كما في ب.11، ثم ارفع `SYNC_EPOCH` |

**تنبيه:** Telegram ليس خدمة نسخ مضمونة. النسخ اليومية التي تأخذها Hostinger نفسها، وموقعها فرنسا، تبقى طبقة ثانية.

---

### ب.14 السعة والمعاهد الخاملة والتسجيل الذاتي (المرحلة 11.5–11.9)

**إعدادات `shared/.env`:**

| المتغير | الافتراض | الغرض |
|---|---|---|
| `TENANCY_SIGNUP_ENABLED` | `true` | «أنشئ معهدك» في الموقع و`POST /api/v1/signup`. `false` يطفئه وتعود الصفحة تدعو إلى «سجّل مسجدك» |
| `TURNSTILE_SITE_KEY` و`TURNSTILE_SECRET_KEY` | فارغان | حماية Cloudflare Turnstile لصفحة التسجيل (يُنصح بها قبل فتح التسجيل) |
| `TENANCY_MAX_STUDENTS` و`_TEACHERS` و`_CIRCLES` و`_ADMINS` | 1000 و100 و100 و10 | حدود المعهد الذي يسجّل نفسه، ويعدّلها الفريق لكل معهد |
| `TENANCY_ARCHIVE_GRACE_DAYS` | 30 | مهلة المعهد الذي أغلقه مديره قبل حذفه |
| `TENANCY_DISK_QUOTA_GB` و`TENANCY_INODE_QUOTA` | فارغان | **حصّة الاستضافة من hPanel** (100 و2000000 في Startup). PHP لا يراها، فبدونها يُعرض قرصُ الخادم المشترك كلُّه **ولا يُنبَّه به** |
| `TENANCY_USAGE_PATH` | `$HOME` | المجلّد الذي يُقاس مقابل الحصّة |
| `FIREBASE_CREDENTIALS` | فارغ | **مسارُ مفتاح خدمة Firebase** (مشروع `mousqe`)، خارج مجلد الويب: `…/shared/firebase-credentials.json` بصلاحية 600. بدونه لا يُرسل إشعارٌ أبداً (`NullPushNotifier`) |
| `TENANCY_INACTIVE_WARN_DAYS` و`_ARCHIVE_DAYS` و`_PURGE_DAYS` | 30 و60 و120 | الخمول: تنبيه، ثم أرشفة وحذف آليّان لمعهد سجّل نفسه ولم يبدأ قط |

**الأوامر الليلية:**

| الوقت | الأمر | عمله |
|---|---|---|
| 05:00 | `institutes:usage` | يحدّث آخر نشاط لكل معهد، ويقيس السعة، وينبّه في Telegram عند 60% و80%. التقرير في «لوحة المعاهد» |
| 05:20 | `institutes:prune-inactive` | ينبّه على الخامل، ويؤرشف ما سجّل نفسه ولم يبدأ، ويحذف ما حانت مهلته بعد نسخة أخيرة إلى Telegram. تجربة بلا أثر: `--dry-run` |
| كل 5 دقائق | `announcements:notify-due` | الإعلانُ المجدول يُشعَر جمهورُه (الطلاب، أولياء الأمور، الأساتذة) حين يحين. والمنشورُ فوراً يُرسل عند نشره، ومرّةً واحدة لكل إعلان |

**الحذف النهائي في `per_institute` وحده.** على MySQL يرفض ويُبلّغ، فلا يُحذف شيء قبل النقل (CUTOVER.md).

## ج. نسخة العرض (`demo.nuzuln.com`)

نسخةٌ ثانية مستقلّة من النظام، بقاعدتها الخاصة وبياناتٍ وهمية كاملة، تُعرض بها اللوحة على المساجد والمعاهد. لا رابطَ إليها من الموقع الرئيسي: تصل إليها بالرابط وحده، ولا تفهرسها محرّكات البحث (`X-Robots-Tag: noindex`).

**ما فيها:** ثلاثة معاهد وهمية (النور والفرقان والسلام) يشرف عليها «مشرف معاهد»، و151 طالباً بأوليائهم، وتفقّد أربعة أسابيع بملاحظاته الإيجابية والسلبية، وأعذار غياب بحالاتها الثلاث، وتسميعات ونقاط وسبر أجزاء، ودورات (سابقة وجارية وقادمة)، ودوام بعد العشاء بمواقيت الصلاة، وصفات وواصفات مخصّصة وإعلانات، وأجهزة مزامِنة وتعارضات وتحديثات تطبيقات وسجلّ تغييرات. لا اسمَ معهدٍ حقيقي ولا رقمَ هاتف.

**الدخول:** صفحة الدخول في نسخة العرض وحدها تعرض بطاقة لكل دور (المبرمج، المشرف الأعلى، مشرف المعاهد، مدير المعهد، المشرف، الأستاذ، ولي الأمر، الطالب) تدخل بنقرة. كلمة المرور لكلها `NUZULN_DEMO_PASSWORD` (`demo1234` إن لم تُضبط). حسابات العرض لا تُبدَّل كلماتُها ولا تُقفل ولا تُحذف، وما سوى ذلك يجرّبه الزائر بحرّية: **تعود النسخة كلَّ ليلة في الرابعة إلى بياناتها الأولى** (`demo:reset` في الجدولة).

### ج.1 التجهيز على Hostinger (مرّة واحدة)

نسخة العرض بجانب الموقع على السيرفر نفسه، بترتيبه نفسه (`shared/` و`releases/`) وقاعدتها ومفتاحها الخاصّين:

```text
~/domains/demo.nuzuln.com/
  public_html  →  nuzuln/public
  nuzuln       →  releases/<الإصدار نفسه الذي على الموقع>
  releases/    آخرُ 3
  shared/      .env (NUZULN_DEMO=true) · database.sqlite · storage/
```

1. **hPanel ← Websites ← Add website**، واختر النطاق `demo.nuzuln.com`. لا تنشئه من **Subdomains** داخل `nuzuln.com`،
   فذاك يضعه في `public_html/demo` الذي صار جزءاً من نسخة الموقع ويُمحى مع أوّل نشر (السكربت يرفضه).
   ثم فعّل **SSL** للنطاق الجديد، وانتظر حتى يفتح `https://demo.nuzuln.com` صفحةَ Hostinger الافتراضية.
2. عبر SSH:

   ```bash
   bash ~/domains/nuzuln.com/nuzuln/deploy/hostinger/setup-demo.sh
   ```

   ينشئ `shared/` بمفتاحٍ جديد و`NUZULN_DEMO=true`، وينسخ كود الموقع الحيّ، ويفعّله، ويملؤه بالبيانات الوهمية (نحو دقيقتين)،
   ويجعل جذر الويب للنطاق رابطاً إليه. ولكلمة مرور غير `demo1234`: `DEMO_PASSWORD=كلمتك bash …/setup-demo.sh`.
3. **hPanel ← Advanced ← Cron Jobs**، كلَّ دقيقة (تعيد البيانات كلَّ ليلة في الرابعة):

   ```text
   bash /home/u683697138/domains/demo.nuzuln.com/nuzuln/deploy/hostinger/artisan.sh schedule:run
   ```

بعدها **يحدّثها كلُّ نشرٍ من GitHub مع الموقع** (§ب.9): الكودُ نفسه، بعد نجاح الموقع، وفشلُها لا يمسّه.

### ج.2 إعادتها يدوياً

```bash
cd ~/domains/demo.nuzuln.com/nuzuln && php artisan demo:reset
```

🔴 **`NUZULN_DEMO=true` لا يُكتب أبداً في `.env` الخادم الرئيسي.** `demo:reset` يمسح القاعدة كلَّها، ويرفض العمل حيث لا يكون هذا المتغيّر مفعّلاً — فهو الحارسُ الوحيد بين الأمر وبيانات المعاهد.

---

## تصدير التطبيقات

```powershell
.\scripts\export-apps.ps1 -DryRun                       # ما الإصدار التالي؟
.\scripts\export-apps.ps1                               # بيتا جديدة لكل التطبيقات في dist/beta/<الإصدار>/
.\scripts\export-apps.ps1 -Channel release              # إصدار نهائي (من commit نظيف)
.\scripts\export-apps.ps1 -BaseUrl http://192.168.1.10:8000/api/v1   # يخبز عنواناً محلياً افتراضياً
.\scripts\export-apps.ps1 -SkipPubGet                   # حين يتعذر الوصول إلى pub.dev
```

> إن منع ويندوز تشغيل السكربت («running scripts is disabled») فشغّله بسياقٍ مؤقت لهذه النافذة فقط: `Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass` ثم الأمر. ولتمرير ملاحظات عربية استعمل المتغيّر: `$notes = 'ملاحظة 1','ملاحظة 2'; .\scripts\export-apps.ps1 -Notes $notes`.
> يمرّ التصدير باختبارات كل تطبيق قبل بنائه، ولا يكتب في `VERSION.md` إن فشل أيّ بناء. أنشئ ملفات السجلّ خارج المستودع (أو التزم قبل التصدير) وإلا عُدَّ المستودع «غير نظيف».

الناتج في `dist/<القناة>/<الإصدار>/` (مثل `dist/beta/1.0.0-beta.5/`) فلا تتراكم الملفاتُ في `dist/`: حزمةُ APK لتطبيق «نزلاً» (`mobile`)، وحزمةُ Google Play (`mobile_play`)، ومجلدُ ويندوز مضغوطاً (`windows`) — كلُّها من `apps/nuzuln` بكل صفاته (🔄 1.3.0)، فتُشغَّل اختباراتُه مرّةً واحدة. ويُسجَّل كل تصدير ناجح في [`VERSION.md`](VERSION.md). يلزم لبناء APK حزمة Android SDK (`flutter doctor`)، ولبناء ويندوز Visual Studio بحمل «Desktop development with C++».

**تثبيت APK على الهاتف:** انسخ الملف وافتحه (فعّل «تثبيت من مصادر غير معروفة» لتطبيق الملفات). التوقيع حالياً بمفتاح التصحيح (debug)؛ نشر المتجر يحتاج مفتاح توقيع خاصاً.
