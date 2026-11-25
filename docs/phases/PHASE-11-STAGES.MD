# المرحلة 11: نزلاً SaaS · قاعدة SQLite لكل معهد وتسجيل ذاتي · مقسَّمة إحدى عشرة

الحالة: **2026-11-24**. وافق المالك على الخطة، ونُفّذت 11.0 حتى 11.9 على الفرع `feat/phase-11-saas`.

| المرحلة | النطاق | الحالة |
|---|---|---|
| **11.0** | التوثيق والقرارات | ✅ `acf4320` |
| **11.1** | طبقة البيانات بتخطيطين (`single` / `per_institute`) دون أي تغيير في السلوك | ✅ `94a43d2` · [CHECKPOINT-PHASE-11.1.MD](../checkpoints/CHECKPOINT-PHASE-11.1.MD) |
| **11.2** | العمليات على كل معهد، مقسَّمة أربعة: | ✅ |
| ↳ 11.2a | تقسيم المخطّط (`central.sql` / `institute.sql`)، والترحيلات بعد خط الأساس، و`institutes:migrate`، وإنشاء ملف المعهد | ✅ `8c9ef74` · [CHECKPOINT-PHASE-11.2a.MD](../checkpoints/CHECKPOINT-PHASE-11.2a.MD) |
| ↳ 11.2b | مسارات الطلب في `per_institute`: الدخول، و`bootstrap`، والمزامنة، واللوحة، والاستيراد | ✅ `48c28db` · [CHECKPOINT-PHASE-11.2b.MD](../checkpoints/CHECKPOINT-PHASE-11.2b.MD) |
| ↳ 11.2c | الأوامر المجدولة على المعاهد، والكتالوج العام، ومقارنة المعاهد من ملفاتها | ✅ `f0d1a50` · [CHECKPOINT-PHASE-11.2c.MD](../checkpoints/CHECKPOINT-PHASE-11.2c.MD) |
| ↳ 11.2d | مسار CI بتخطيط `per_institute` | ✅ [CHECKPOINT-PHASE-11.2d.MD](../checkpoints/CHECKPOINT-PHASE-11.2d.MD) |
| **11.3** | أمر النقل `institutes:split`، سكربتات النشر، دليل نقل الإنتاج من MySQL | ✅ `ad8d8c1` · [CHECKPOINT-PHASE-11.3.MD](../checkpoints/CHECKPOINT-PHASE-11.3.MD) · [CUTOVER.md](../per-institute-db/CUTOVER.md) |
| **11.4** | النسخ الاحتياطية المشفّرة إلى Telegram، واستعادة معهد واحد | ✅ `477fd74` · [CHECKPOINT-PHASE-11.4.MD](../checkpoints/CHECKPOINT-PHASE-11.4.MD) |
| **11.5** | حالة المعهد وحدوده وميزاته، ولوحة الفريق | ✅ `3212c74` · `712f283` · `53f7f9b` · `23998e0` · [CHECKPOINT-PHASE-11.5.MD](../checkpoints/CHECKPOINT-PHASE-11.5.MD) |
| **11.6** | التسجيل الذاتي: الخادم والموقع | ✅ `2c85297` · `b40fb9c` · [CHECKPOINT-PHASE-11.6.MD](../checkpoints/CHECKPOINT-PHASE-11.6.MD) |
| **11.7** | التسجيل الذاتي: التطبيق (إصدار 1.4.0) | ✅ `2af4de9` · [CHECKPOINT-PHASE-11.7.MD](../checkpoints/CHECKPOINT-PHASE-11.7.MD) — الإصدار ينتظر الدمج |
| **11.8** | تجربة المدير الجديد: «ابدأ هنا»، الاستيراد، التصدير، الإغلاق | ✅ `5dcd0ad` · `f65f969` · `58ebe14` · [CHECKPOINT-PHASE-11.8.MD](../checkpoints/CHECKPOINT-PHASE-11.8.MD) |
| **11.9** | التشغيل حتى 100 معهد: المراقبة، المعاهد الخاملة، اختبار الحمل | ✅ `7b376ba` · `5942ffe` · [CHECKPOINT-PHASE-11.9.MD](../checkpoints/CHECKPOINT-PHASE-11.9.MD) — القياس على الخادم خطوة المالك |
| **11.10** | حتى 500 معهد: ترقية الخطة، ثم خلية ثانية عند الحاجة | ⏳ عند بلوغ المؤشرات |

> نظائر هذا الملف: [PHASE-10-STAGES.MD](PHASE-10-STAGES.MD).
> وكل مرحلة فرعية تُغلق بنقطة تفتيش `docs/checkpoints/CHECKPOINT-PHASE-11.N.MD`، ويُحدَّث هذا الجدول بحالتها ورقم الـcommit.

---

## 0. لماذا هذه المرحلة

**قبلها:**
- لا يُنشئ معهداً إلا المبرمج أو المشرف الأعلى (`institutes.manage`).
- الزائر يملأ «سجّل مسجدك» (`MosqueRegistrationController` ← `mosque_registrations`)، ثم يتواصل معه الفريق على واتساب.
- بعدها يُنشئ الفريق المعهد (`CreateInstitute`) وحساب مديره (`InviteUser`) يدوياً.

**بعدها:** مدير المعهد يُنشئ معهده وحسابه بنفسه من الموقع أو التطبيق، دون الرجوع إلى الإدارة. الغاية أن يصل البرنامج إلى أكبر شريحة من المعاهد (مبدأ SaaS).

الهدف بالتدريج: **50 ثم 100 ثم 500 معهد**.

### 0.1 القرارات المحسومة مع المالك (2026-11-23)

| # | البند | القرار |
|---|---|---|
| 1 | التسعير | **مجاني بالكامل**: لا باقات ولا دفع |
| 2 | التحقق من الهوية | **بلا تحقق.** يبدأ المعهد بحدود كاملة، ويعدّل الفريق حدود كل معهد وميزاته |
| 3 | مكان التسجيل | **الموقع والتطبيق معاً**، بنقطة API واحدة |
| 4 | الاستضافة | **تبقى Hostinger Cloud Startup**: 4 أنوية، 4 GB ذاكرة، 100 GB قرص، 100 عامل PHP، 1024 IOPS |
| 5 | قاعدة البيانات | **ملف SQLite لكل معهد، وقاعدة SQLite مركزية.** الإنتاج على MySQL منذ 2026-11-21 (60 MB) وينتقل منها |
| 6 | النسخ الاحتياطية | **مشفّرة إلى قناة Telegram خاصة**، ويحتفظ الخادم بآخر نسخة فقط |

### 0.2 لماذا ملف لكل معهد لا قاعدة MySQL واحدة

**MySQL تكفي تقنياً**، لكن الاستضافة تحدّها:
- سقف لحجم القاعدة الواحدة على Hostinger Cloud، نحو 6 GB.
- عند تجاوزه تُمنع الكتابة في القاعدة، أي يتوقف التفقّد.
- وحدّ لاتصالات MySQL لكل مستخدم.

**تقدير الحجم:** 500 معهد × 200 طالب ≈ 50 GB في السنة. هذا يتجاوز السقف في أشهر.

**ملف لكل معهد يناسب هذا المشروع خصوصاً:**

| العامل | الأثر |
|---|---|
| المزامنة | الأجهزة تقرأ من قاعدتها المحلية. الخادم يتلقى دفعات كتابة وسحباً تزايدياً كل دقيقتين (`sync_controller.dart`)، لا طلباً لكل شاشة |
| الكتّاب قليلون | نحو 20 أستاذاً ومشرفاً لكل معهد. قفل «database is locked» في اختبار الحمل (2026-10-21) كان لأن كل المعاهد في ملف واحد |
| قيود الاستضافة | لا سقف لحجم القاعدة ولا للاتصالات. الملفات تُحسب من القرص (100 GB) وحده |
| العزل | مع التسجيل بلا تحقق يصير العزل **فيزيائياً**: مدير معهد لا يبلغ بيانات غيره ولو أخطأ الكود |
| التشغيل | تصدير المعهد أو حذفه أو نقله أو استعادته = عملية على ملف واحد، ولا ترجع استعادةُ معهد غيرَه إلى الوراء |
| الكود | لا `join` ولا `DB::table` ولا `whereHas('user')` في `app/` و`resources/`، فالعلاقات بين الاتصالين تُحمَّل باستعلامات منفصلة |

**الثمن:**
- طبقة بيانات باتصالين، وتبديل الاتصال في كل طلب ومهمة وأمر مجدول.
- ترحيل كل ملف عند كل نشر.
- تقارير المقارنة بين المعاهد تُجمع ليلاً في القاعدة المركزية.
- مجموعة الاختبارات تعمل بالتخطيطين.

### 0.3 السعة على الخطة الحالية

**الاستهلاك المقيس في hPanel** (30 يوماً حتى 2026-11-23):
- المعالج: 4% في المتوسط و11% في الذروة.
- الذاكرة: 236 MB في المتوسط.
- عمّال PHP: 7 في الذروة.
- العمليات: 60 في الذروة.

**الافتراض:** معهد فيه 200 طالب و20 كاتباً، وسحب كل دقيقتين لكل جهاز مفتوح، ونحو 100 MB من البيانات لكل معهد في السنة.

| عدد المعاهد | الطلبات في الذروة المسائية | البيانات في السنة | الحكم |
|---|---|---|---|
| 50 | ~10–15 في الثانية | ~5 GB | ✅ Startup يكفي بارتياح |
| 100 | ~20–30 في الثانية | ~10 GB | ✅ يكفي، مع مراقبة المعالج |
| 500 | ~100+ في الثانية | ~50 GB + النسخ | ⚠️ ترقية خطة Cloud، ثم خلية ثانية عند الحاجة (11.10) |

- على حاسوب التطوير (10 أنوية) خدم الخادم 100 طلب في الثانية والمعالج عند 38%.
- **عند 500 معهد يصير عنق الزجاجة معالج PHP**، أياً كانت القاعدة.

---

## 1. البنية الجديدة

```text
shared/databases/central.sqlite              ← قاعدة مركزية واحدة
shared/databases/institutes/{uuid}.sqlite    ← ملف لكل معهد
```

**الاتصال (قرار 11.1):** اتصال واحد لا اتصالان.
- حين يُحسم المعهد العامل يصير ملفه القاعدة الرئيسة للاتصال الافتراضي.
- تُلحق المركزية به باسم `central` (`ATTACH DATABASE`).
- اسم الجدول غير المؤهَّل يجد ملفه وحده، فلا Trait على النماذج، وتبقى `unique:users` واستعلامات Spatie و`join` تعمل كما هي.
- التفاصيل في [CHECKPOINT-PHASE-11.1.MD](../checkpoints/CHECKPOINT-PHASE-11.1.MD) §2.

**المركزية:**
- `users`، `personal_access_tokens`، `password_reset_tokens`.
- `roles`، `permissions`، `model_has_roles`، `model_has_permissions` (فريق Spatie = `institute_id` كما اليوم).
- `institutes` (السجل)، `mosque_registrations`، `contact_messages`.
- `app_releases`، `app_installs`، `devices` (FCM).
- `jobs`، `failed_jobs`.
- جديد: `institute_stats`، `institute_events`، `backup_uploads`.

**ملف المعهد:**
- كل جداول الدومين: الدورات، الدوامات، الحلقات، الطلاب، الأساتذة، أولياء الأمور، الحضور، التسميع، النقاط، الشارات، المكتبة، الحقول المخصّصة، الإعدادات.
- `change_log`، `sync_sequences`، `sync_conflicts`، `sync_failures`، `sync_devices`، `report_exports`.
- **الكتالوج العام** (المناهج والصفات حيث `institute_id IS NULL`): يُنسخ إلى كل ملف عند إنشائه، فيبقى `SyncRecorder::recordSharedCatalogFor` يعمل كما هو.

**ربط الحساب بمعهده:**
- كل حساب أستاذ أو وليّ أمر أو طالب يحمل دوره في `model_has_roles` مع `institute_id`، لأن `GenerateAccount` يستدعي `AssignUserRole::system`.
- لذلك يُعرف المعهد من القاعدة المركزية وحدها.

**`DB_LAYOUT`:**
- `single` (الافتراضي): كل شيء على `DB_CONNECTION` كما اليوم. يبقى للإنتاج حتى نقله، ولنسخة «الخادم المحلي» في المعهد.
- `per_institute`: التخطيط الجديد.

---

## 2. المراحل الفرعية

### 11.1 طبقة البيانات بتخطيطين ✅

> **نُفّذت بملحقة (ATTACH)** بدل اتصالين وTrait. ما أُجّل:
> - `create()` والترحيلات الخاصة بالمعهد: إلى 11.2.
> - Job middleware: لا مهام مؤجلة في الكود اليوم.
>
> التفاصيل في [CHECKPOINT-PHASE-11.1.MD](../checkpoints/CHECKPOINT-PHASE-11.1.MD). وما يلي هو الخطة الأصلية كما وُوفق عليها.

**التغييرات:**
- `config/database.php`: اتصالا `central` و`institute`. في `single` يكونان نسختين من الاتصال الافتراضي.
- **`App\Support\InstituteDatabase`:**
  - `use(Institute)` يضبط المسار ويستدعي `DB::purge`.
  - `run(Institute, Closure)` يبدّل ثم يعيد.
  - `create(Institute)` ينشئ الملف ويرحّله وينسخ الكتالوج.
  - `path(Institute)` يعيد `{INSTITUTES_DB_PATH}/{uuid}.sqlite`.
  - كلها بلا أثر في `single`.
- **Trait `App\Concerns\UsesInstituteDatabase`** على نماذج الدومين. النماذج المركزية تأخذ `central`.
- **`User::instituteIds()` و`homeInstituteId()`:** تقرأ `model_has_roles` وحده.
- **التبديل في نقاط الدخول:**
  - `SetApiInstituteScope` و`SetPanelInstituteScope` بعد حسم `ApiScope`/`PanelScope`.
  - Job middleware يحمل `institute_id`.

**تم حين:** المجموعة كاملة تنجح في `single`، والإنتاج ينشر بلا أي فرق.

### 11.2 العمليات على كل معهد

- **الترحيلات:**
  - مجلد `database/migrations/institute/`.
  - أمر `institutes:migrate`: لكل ملف معاملة DDL، ويسجّل الفشل ويكمل.
- **الأوامر المجدولة** في `routes/console.php` تمر على المعاهد: الشارات الدورية، الإحصاءات، `sync:audit`، أرشفة `change_log`، تنظيف `sync_failures`.
- **الكتالوج العام:** تعديل المبرمج يُوزَّع بأمر `institutes:sync-catalog`.
- **`institute_stats`:** تُحسب ليلياً، وتغذي `institutes.overview`.
- **الاختبارات:**
  - `TestCase` يعمل بالتخطيطين، ومسار CI بـ`DB_LAYOUT=per_institute`.
  - `CrossInstituteIsolationTest` يتحقق أن تبديل المعهد يبدّل الملف، وأن الاستعلام بلا معهد مضبوط يفشل صراحة.

**تم حين:** المجموعة تنجح في التخطيطين.

### 11.3 أمر النقل وفصل الإنتاج

- **`institutes:split`** على نمط `MoveDatabaseCommand`:
  - المصدر هو الاتصال الحالي، MySQL في الإنتاج.
  - `--to=<مجلد>` يكتب `central.sqlite` و`institutes/{uuid}.sqlite`.
  - `--verify` يطابق صفاً صفاً.
  - `change_log` و`scope_seq` يُنسخان كما هما، فتبقى مؤشرات الأجهزة صالحة بلا إعادة سحب.
  - **لا يكتب في المصدر أبداً.**
- **`backend/deploy/hostinger/deploy-release.sh`** وفحص الصحة يعرفان `per_institute`:
  - مجلد القواعد في `shared/databases/`.
  - `institutes:migrate` بعد `migrate` المركزي.
  - يرفضان الإصدار إن فشل ملف.
- **`docs/per-institute-db/CUTOVER.md`:** دليل المالك بالخطوات أدناه، يُكتب في هذه المرحلة.

**خطوات المالك لنقل الإنتاج من MySQL إلى SQLite** (بعد نشر 11.1–11.4):

| # | الخطوة | الأوامر والتفاصيل |
|---|---|---|
| 0 | التحضير | الإصدار منشور ويعمل على MySQL كما هو (`DB_LAYOUT=single`). `BACKUP_PASSWORD` وإعدادات Telegram (11.4) في `shared/.env` |
| 1 | بروفة بلا مساس بالموقع | عبر SSH من `~/domains/nuzuln.com/nuzuln`: `php artisan institutes:split --to=$HOME/rehearsal/databases` ثم `--verify`. النجاح: «تطابق N جدولاً لكل معهد». يُنصح ببروفتين |
| 2 | نافذة صيانة خارج أوقات الحلقات | عطّل مهمتَي Cron في hPanel، ثم `php artisan down --retry=60` ثم `php artisan mousqe:backup` |
| 3 | الفصل | `php artisan institutes:split --to=$HOME/domains/nuzuln.com/shared/databases --force` ثم `--verify`. **توقف إن لم تظهر رسالة التطابق**، وارجع بـ`php artisan up` |
| 4 | تعديل `shared/.env` | `DB_LAYOUT=per_institute` و`DB_CONNECTION=sqlite` و`DB_DATABASE=…/shared/databases/central.sqlite` و`INSTITUTES_DB_PATH=…/shared/databases/institutes`. تبقى أسطر MySQL معلّقة بـ`#` |
| 5 | الفحص قبل الفتح | `php artisan optimize` ثم `db:show` (يجب أن يعرض SQLite) ثم `sync:audit` ثم `mousqe:backup` |
| 6 | الفتح | `php artisan up`، وأعد تفعيل Cron. جرّب اللوحة وتفقّد طالب من تطبيق أستاذ |
| 7 | المتابعة | `php artisan sync:audit` يومياً لمدة أسبوع |
| 8 | التنظيف | أبقِ قاعدة MySQL في hPanel 30 يوماً، ثم احذفها |

**الرجوع:**
- **قبل `up`:** إعادة أسطر MySQL في `.env`، ثم `optimize` و`up`. آمن، لم يُكتب شيء جديد.
- **بعد `up`:** لا رجوع إلى MySQL. يُصلَح على SQLite.

**تم حين:** بروفة على نسخة من الإنتاج تنجح بالمطابقة و`sync:audit`، وجهاز في المحاكي يكمل المزامنة بعد الفصل.

### 11.4 النسخ الاحتياطية إلى Telegram

**`mousqe:backup` يصير:**
1. **نسخة متسقة:** لكل معهد تغيّر ملفه منذ آخر نسخة، عبر `VACUUM INTO`. والمركزي كل ليلة.
2. **التشفير:** أرشيف AES-256 بـ`BACKUP_PASSWORD`. لا يخرج من الخادم ملف غير مشفّر، فالبيانات تشمل قاصرين.
3. **الحزم:** لا تتجاوز الحزمة 45 MB، لأن حد Bot API لرفع الملف 50 MB.
4. **الإرسال:** `sendDocument` إلى قناة خاصة.
   - العنوان المرفق: التاريخ، والمعاهد في الحزمة، والبصمة sha256.
   - رسالة كل 3 ثوانٍ.
5. **السجل:** `backup_uploads` يحفظ التاريخ والمعهد و`message_id` والبصمة والحجم.
6. **الاحتفاظ:** الخادم يبقي آخر نسخة فقط، ولا يحذف نسخة محلية قبل نجاح إرسالها. الفشل يُرسل تنبيهاً عبر Sentry.

**الإعداد:**
- في `.env`: `BACKUP_TELEGRAM_BOT_TOKEN` و`BACKUP_TELEGRAM_CHAT_ID`.
- ما يفعله المالك مرة واحدة: بوت من @BotFather، ثم قناة خاصة يكون البوت مشرفاً فيها، ثم `php artisan mousqe:backup --telegram-test`.

**الاستعادة:**
1. تنزيل الحزمة من القناة.
2. فتحها بـ7-Zip.
3. `php artisan institutes:restore {uuid} --file=...` يستبدل ملف ذلك المعهد وحده، ويرفع `sync_epoch` لأجهزته.

**تنبيه:** Telegram ليس خدمة نسخ مضمونة. نسخ Hostinger اليومية تبقى طبقة ثانية.

**تم حين:** نسخة تصل القناة، والاستعادة تعيد معهداً تجريبياً، وأرشيف بلا كلمة المرور لا يُفتح.

### 11.5 حالة المعهد وحدوده وميزاته

**أعمدة جديدة في `institutes`:**
- `status`: `active` / `suspended` / `archived`.
- `source`: `self_signup` / `admin` / `import`.
- `owner_user_id`.
- `governorate`، `area`، `audience`.
- `limits` و`features` (JSON).
- `signed_up_at`، `last_activity_at`، `signup_ip`، `suspended_reason`.

**جدول جديد:** `institute_events` للتدقيق.

**الحالة:** وسيط `EnsureInstituteIsActive` في الـAPI واللوحة وعند الدخول. قبل هذه المرحلة كان `is_active` لا يمنع شيئاً.

**الحدود:** `App\Support\InstituteLimits` يُفحص في:
- `SaveStudentRegistration` و`SaveTeacher` و`SaveCircle*`.
- `InviteUser`.
- `ImportInstitute`.
- `SyncPush`: رفض دائم برسالة عربية.

**الميزات:** `App\Support\InstituteFeatures` يحجب صلاحيات الميزة المطفأة في `ApiScope::permissions()` و`PanelScope`، فتختفي شاشاتها في التطبيق واللوحة. الخريطة والقيم الافتراضية («حدود كاملة») في `config/nuzuln.php`.

**لوحة الفريق، الويب والتطبيق:**
- عرض المصدر والحالة والاستهلاك وآخر نشاط.
- تبويب «الحدود والميزات»، وإيقاف مع سبب.
- «المعاهد الجديدة» بدل «طلبات التسجيل».

### 11.6 التسجيل الذاتي: الخادم والموقع

**`App\Actions\SignUpInstitute`:**
1. `CreateInstitute` و`InstituteDatabase::create`.
2. حساب بالاسم وكلمة المرور اللذين يختارهما المدير، والهاتف إلزامي.
3. `AssignUserRole::system(..., PanelRole::Admin, ...)`.
4. الحدود الافتراضية.
5. سجل في `mosque_registrations`.
6. توكن.

**نقاط الدخول:**
- `POST /api/v1/signup`.
- صفحة `/start`، و`register-mosque` تتحوّل إليها بـ301.

**الحماية:** throttle بثلاثة تسجيلات في الساعة لكل عنوان، وحقل المصيدة `website`، وCloudflare Turnstile، وعلامة تكرار، وموافقة على الشروط.

**الموقع:** `config/site.php` («أنشئ معهدك مجاناً»)، و`welcome.blade.php`، و`config/faq.php`، و`config/legal.php`.

### 11.7 التسجيل الذاتي: التطبيق (1.4.0)

- **زر «أنشئ معهدك مجاناً»** في `login_form.dart`، يُخفى في وضع الخادم المحلي.
- **`signup_screen.dart`** جديد.
- **في `mousqe_core`:**
  - `signup()`.
  - `SessionController.signInWithToken()`.
  - رسائل 403 و422.
  - `sync_engine` لا يعيد محاولة رفض الحد.

### 11.8 تجربة المدير الجديد ✅

> **نُفّذت (2026-11-24)** في اللوحة والتطبيق معاً، والتفاصيل في [CHECKPOINT-PHASE-11.8.MD](../checkpoints/CHECKPOINT-PHASE-11.8.MD):
> - «ابدأ هنا» محسوبةٌ من بيانات المعهد.
> - صفحة «الاستيراد والتصدير» بالصلاحيات `institute.import` (ميزة `import`) و`institute.export` و`institute.close`.
> - الإغلاق يُؤرشف الآن ويسجّل `purge_after` (30 يوماً). الحذف الفعلي بعدها في 11.9.
> - لا يُنزَّل ملف SQLite الخام للمدير: المصنّف هو صيغة النقل.

- قائمة «ابدأ هنا».
- **استيراد Excel لمعهده:** صلاحية جديدة `institute.import` ضمن ميزة `import`.
- **تصدير معهده.**
- **حذفه:** `archived`، ثم حذف الملف بعد مهلة.

### 11.9 التشغيل حتى 100 معهد ✅

> **نُفّذت (2026-11-25)**، والتفاصيل في [CHECKPOINT-PHASE-11.9.MD](../checkpoints/CHECKPOINT-PHASE-11.9.MD):
> - `institutes:usage` و`institutes:prune-inactive` ليلاً.
> - الأرشفة والحذف الآليّان للخامل محصوران في من سجّل نفسه ولم يبدأ قط. صاحب البيانات يُنبَّه ويبقى قراره للفريق.
> - لا حذف بلا نسخة أخيرة وصلت Telegram، ولا حذف في `single`.
> - `loadtest/prepare.php` يبني المعاهد المصطنعة بملفاتها، والقياس على الخادم خطوة المالك.


- **`institutes:usage` يومياً:** حجم كل ملف، والقرص، والـinodes. تنبيه عند 60% و80%.
- **`institutes:prune-inactive`:**
  - 30 يوماً بلا نشاط: تنبيه.
  - 60 يوماً: `archived`.
  - 120 يوماً: حذف، بعد نسخة أخيرة إلى Telegram.
  - **ومن 11.8c:** المعهد الذي أغلقه مديره يُحذف بعد `purge_after` في حدث `close_requested`، ما لم يفعّله الفريق بعده.
- **اختبار الحمل** على `demo.nuzuln.com` بتخطيط `per_institute`.
- **مؤشرات الترقية** (يكفي أحدها):
  - المعالج فوق 60% في الذروة أسبوعاً.
  - أو أكثر من 50 عامل PHP.
  - أو p95 فوق ثانية.
  - أو القرص فوق 60%.

### 11.10 حتى 500 معهد

1. **ترقية خطة Hostinger Cloud** (Professional ثم Enterprise)، بلا تغيير في الكود.
2. **إن لم تكفِ: خلية ثانية** على `c2.nuzuln.com`.
   - نقل معهد = نسخ ملفه وسجلاته المركزية (`institutes:move`).
   - دليل مركزي لأسماء الدخول (`auth/locate`).
   - `AccountRegistry` يحفظ عنوان الخادم مع كل حساب.
   - النشر يصير مصفوفة خلايا.

---

## 3. التحقق قبل إغلاق كل مرحلة فرعية

- `php artisan test --compact` بالتخطيطين `single` و`per_institute`، ثم `vendor/bin/pint --dirty`.
- اختبارات `mousqe_core` والتطبيق، وتجربة المحاكي مقابل خادم محلي للمراحل التي تمس التطبيق.
- بروفة `institutes:split` على نسخة من الإنتاج قبل إغلاق 11.3.
- نسخة تصل Telegram واستعادة معهد قبل إغلاق 11.4.
- نقطة تفتيش `CHECKPOINT-PHASE-11.N.MD`، وتحديث الجدول أعلاه.

## 4. الوثائق التي تتغيّر خلال المرحلة

| الوثيقة | ما يتغيّر |
|---|---|
| [ARCHITECTURE.md](../ARCHITECTURE.md) و[ERD.md](../ERD.md) | القاعدة المركزية وملفات المعاهد (11.1–11.2) |
| [DEPLOYMENT.md](../DEPLOYMENT.md) | التخطيط، والترحيل، والنسخ إلى Telegram (11.3–11.4) |
| [SYNC-PROTOCOL.md](../SYNC-PROTOCOL.md) و[SECURITY.md](../SECURITY.md) | العزل بالملف، ورفض الحد (11.2، 11.5) |
| [API.md](../API.md) | `signup`، و403 للمعهد الموقوف، و422 لبلوغ الحد (11.5–11.6) |
| [IMPORT.md](../IMPORT.md) | الاستيراد من المدير (11.8) |
| [mysql-migration/REPORT.md](../mysql-migration/REPORT.md) | صار تاريخياً، وتحلّ محلّه هذه المرحلة |
