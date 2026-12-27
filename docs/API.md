# عقد الـ API — mousqe

الحالة: **2026-09-08 · محدَّث حتى المرحلة 6.2** — ✅ 36 نقطة منفَّذة ومغطّاة باختبارات
(`tests/Feature/Api/`)، و**مستهلَكةٌ فعلياً** من تطبيق الأستاذ لا من الاختبارات وحدها. هذا الملف هو
**العقد الذي تبني عليه تطبيقات المراحل 5–8** — كل حقل فيه منسوخ من `routes/api.php` ومن المتحكّمات
و`app/Http/Resources/V1/` لا مستنتَج.

🔄 **م.6.1 فتحت الـ API لجمهورٍ ثانٍ:** لم يعد جمهورَ التطبيقات الثلاثة وحدها (أستاذ · ولي أمر ·
طالب)، بل صار يعبره **مديرُ المعهد والمشرف والمشرف الأعلى والمبرمج** — وهم جمهور الديسكتوب (م.6).
وأثرُ ذلك في §3.4 و§3.8 و§3.9 و§4 و§6.

🔄 **م.6.2 أعطت ذلك الجمهورَ ما يعمل به:** كان يعبر الـ API ولا يجد فيه بابَ إدارةٍ واحداً — المعاهدُ
والمستخدمون والأدوارُ وبياناتُ الدخول وبنيةُ الدورة تُكتب من اللوحة مباشرةً بلا نقطةٍ في `/api/v1`
([CLIENTS.md §2](CLIENTS.md)). صار لها **أربعٌ وعشرون نقطة REST** (§3.10 — تسعَ عشرةَ في م.6.2
وخمسٌ للمناهج في م.6.5) و**أربعةُ أنواع عمليات** في `sync/push` (§6)، والقسمةُ بينهما قاعدةٌ مُعلَنة
لا اجتهادُ كلِّ شاشة (§3.10.1).

> الصورة العامة في [ARCHITECTURE.md](ARCHITECTURE.md) · المزامنة بتفصيلها في
> [SYNC-PROTOCOL.md](SYNC-PROTOCOL.md) · من يستهلك ماذا في [CLIENTS.md](CLIENTS.md) ·
> نموذج البيانات في [ERD.md](ERD.md).

---

## 1. الأساسيات

| البند | القيمة |
|---|---|
| العنوان الأساسي | `{APP_URL}/api/v1` — تطويراً `http://127.0.0.1:8000/api/v1` عبر `composer run dev` |
| الصيغة | JSON دائماً؛ `shouldRenderJsonWhen(request->is('api/*'))` في `bootstrap/app.php` يجعل حتى الأخطاء JSON |
| المصادقة | توكن Sanctum شخصي: `Authorization: Bearer {token}` — **لا جلسة ولا كوكي**، فالتطبيق يعمل أوف-لاين |
| صلاحية التوكن | بلا انتهاء مضبوط؛ يُبطَل بـ`POST /auth/logout`، أو تلقائياً حين يُقفل الحساب (§5) |
| التوقيت | `APP_TIMEZONE=Asia/Damascus` — كل التواريخ المعادة بهذا التوقيت 🔄 م.4.5 |
| ترميز التاريخ | حقول التاريخ وحده `Y-m-d` (عبر `App\Casts\DateOnly`)، والطوابع الزمنية ISO-8601 بدقّة ميلي-ثانية |

**سلسلة الوسائط (middleware) بالترتيب الفعلي:**

```text
كل نقاط api  →  EnsureUserIsActive        (ملحق بمجموعة api في bootstrap/app.php)
/auth/login  →  (بلا مصادقة)
باقي النقاط  →  auth:sanctum
             →  institute.scope = SetApiInstituteScope   ← عدا /auth/* و/devices/register
             →  permission:… أو role:…                    ← حسب النقطة
```

### لماذا `POST /devices/register` خطوة منفصلة عن الدخول؟

الدخول يُثبت **هوية المستخدم**؛ والتسجيل يفتح **مؤشّر مزامنة للجهاز**:

1. `sync_devices.last_pulled_seq` مفتاحه `device_uuid` لا `user_id` — للمستخدم الواحد أن يعمل على
   هاتفه وحاسوب الحلقة، ولكلٍّ منهما موضعه في `change_log` مستقلاً عن الآخر.
2. `fcm_token` يُسجَّل هنا (في `devices`) وهو خاصّ بتثبيت التطبيق لا بالحساب، ويتغيّر بإعادة التثبيت
   بلا تغيّر كلمة المرور.
3. هي و`/auth/*` **خارج `institute.scope`** — فحساب بلا معهد مرتبط يستطيع الدخول وتسجيل جهازه ثم
   يُرفض عند أول نقطة بيانات (§4). مقصود: تمييز «كلمة مرور خاطئة» من «حسابك غير مربوط بمعهد».

---

## 2. فهرس نقاط النهاية

| الطريقة | المسار | الغرض | الحارس |
|---|---|---|---|
| `POST` | `/auth/login` | توكن Sanctum مقابل `username` + كلمة المرور | — (مفتوحة) |
| `POST` | `/auth/logout` | إبطال التوكن الحالي وحده، وإشعاراتِ الجهاز التي سُجّلت به (🔄 1.3.0) | `auth:sanctum` |
| `GET` | `/auth/me` | هوية صاحب التوكن | `auth:sanctum` |
| `POST` | `/devices/register` | فتح مؤشّر مزامنة للجهاز + تسجيل `fcm_token` | `auth:sanctum` |
| `GET` | `/app-updates/check` | هل لهذه النسخة تحديث؟ وسجلُّ ما فاتها — [التفصيل](#تحديثات-التطبيقات) | — (مفتوحة، 60/دقيقة) |
| `GET` | `/app-updates/{uuid}/download` | ملفُّ الإصدار، بدعم `Range` للاستئناف | — (مفتوحة، 120/دقيقة) |
| `GET` | `/bootstrap` | لقطة أولى لنطاق المستخدم — أول استدعاء بعد الدخول | `institute.scope` |
| `GET` | `/institutes` ✅ م.6.1 | معاهد صاحب التوكن — مصدر مبدّل المعاهد | `institute.scope` |
| `GET` | `/sync/pull` | تغييرات `change_log` منذ `since` ضمن نطاق المستخدم. 🔄 1.3.0: ليست لوليّ الأمر ولا للطالب | `permission:sync.pull` |
| `POST` | `/sync/push` | دفعة عمليات أوف-لاين بـ`op_uuid` (idempotent)، والردّ `applied` · `skipped` · `deferred` · `failed` (🔄 1.2.4) | `permission:sync.push` |
| `GET` | `/sync/conflicts` ✅ م.6.1 | تعارضات المعهد — معلّقةً أو مراجَعة | `permission:conflicts.review` |
| `POST` | `/sync/conflicts/{uuid}/resolve` ✅ م.6.1 | الحكم: قيمة الجهاز أم قيمة الخادم | `permission:conflicts.review` |
| `GET` | `/teacher/circles` | حلقات الأستاذ في الدورة الجارية | `role:teacher` |
| `GET` | `/teacher/sessions/{date}` | جلسة حلقة في تاريخ (بـ`course_circle_uuid`) | `role:teacher` |
| `GET` | `/guardian/children` | أبناء ولي الأمر | `role:guardian` |
| `GET` | `/guardian/children/{student_uuid}/attendance` | 🔄 م.7.1 — ملخّصُ ابنٍ ومنحناه وآخر 30 سجلاً | `role:guardian` |
| `GET` | `/guardian/children/{student_uuid}/progress` ✅ م.7.1 | محفوظاتُ ابنٍ مجمّعةً بالمنهج | `role:guardian` |
| `GET` | `/guardian/children/{student_uuid}/behavior` ✅ 2026-10 | الجانب السلوكي لابن: `summary{positive,negative,neutral,behavior_points}` · `notes[{date,polarity,note,circle}]` (ملاحظات التفقّد، الأحدث أولاً) · `traits[{name,polarity,note}]` · `points[{date,points,note}]` (سبب «سلوك») | `role:guardian` |
| `GET` | `/guardian/children/{student_uuid}/recitations` ✅ beta.7 | سجلُّ تسميع ابنٍ — آخرُ 50، الأحدثُ أولاً (§3.11) | `role:guardian` |
| `GET` | `/guardian/children/{student_uuid}/exams` ✅ 2026-10-26 | سجلُّ سبر ابنٍ — الأحدثُ أولاً (§3.12) | `role:guardian` |
| `GET` | `/guardian/excuses` ✅ م.7.1 | أعذارُ أبنائه وحالتُها وجوابُ الطاقم | `role:guardian` |
| `POST` | `/guardian/excuses` | تقديم إذن غياب مسبق | `role:guardian` |
| `GET` | `/student/me/attendance` | ملخّص الطالب ومنحناه وآخر 20 سجلاً | `role:student` |
| `GET` | `/student/me/progress` | محفوظات الطالب مجمّعة بالمنهج | `role:student` |
| `GET` | `/student/me/recitations` ✅ beta.7 | سجلُّ تسميعه — بشكل نقطة ولي الأمر نفسه (§3.11) | `role:student` |
| `GET` | `/student/me/exams` ✅ 2026-10-26 | سجلُّ سبره — بشكل نقطة ولي الأمر نفسه (§3.12) | `role:student` |
| `GET` | `/student/me/standing` ✅ م.8.1 | رتبتُه في حلقته — **رقمٌ لا كشف** | `role:student` |
| `GET` | `/student/me/behavior` ✅ 2026-10 | جانبُه السلوكي — بشكل نقطة ولي الأمر نفسه | `role:student` |
| `GET` | `/student/me/points` ✅ م.8.1 | نقاطُه بمصادرها في الدورة الجارية | `role:student` |
| `GET` | `/student/me/announcements` ✅ م.8.1 | إعلاناتُ معهده وحلقته | `role:student` |
| `GET` | `/guardian/announcements` ✅ م.10 | إعلاناتُ المعهد وحلقاتِ أبنائه الموجَّهة إلى أولياء الأمور | `role:guardian` |
| `GET` | `/teacher/announcements` ✅ م.10 | إعلاناتُ المعهد وحلقاتِه الموجَّهة إلى الأساتذة | `role:teacher` |
| **سطحُ الإدارة ✅ م.6.2** — كلُّها تحت `/admin` (§3.10) | | | |
| `GET` | `/admin/institute` 🔄 1.1.0 | المعهدُ العامل بإعداداته كلّها كما على الخادم الآن — يحرّرها البرنامج متّصلاً (§3.13) | `permission:settings.manage` |
| `PUT` | `/admin/institute` | بياناتُ المعهد العامل وألوانُه وإعداداتُه | `permission:settings.manage` |
| `POST` | `/admin/institutes` | إنشاءُ معهد ومعه دورةٌ أولى مسودّة | `permission:institutes.manage` |
| `PUT` | `/admin/institutes/{uuid}` | تحريرُ معهدٍ بعينه | `permission:institutes.manage` |
| `GET` | `/admin/exams` ✅ 2026-10-26 | سجلُّ سبر المعهد: آخرُ 50، أو سجلُّ طالبٍ بـ`?student_uuid=` (§3.12) | `permission:progress.manage` |
| `POST` | `/admin/exams` ✅ 2026-10-26 | سبرُ جزءٍ لأيّ طالبٍ في المعهد — بجسم `POST /teacher/exams` نفسه (§3.12) | `permission:progress.manage` + `exams.conduct` |
| `GET` | `/admin/roles` | كتالوجُ الأدوار: ما يُسنده هذا الحساب وما يُنشئه | `permission:users.manage` |
| `GET` | `/admin/users` 🔄 1.1.0 | أصحابُ الأدوار الإدارية وحدهم (لا طالبٌ ولا وليٌّ ولا أستاذ)، صفحةً صفحة بـ`?page=` و`meta` (§3.13) | `permission:users.manage` |
| `POST` | `/admin/users` | إنشاءُ حسابٍ إداري ⇐ كلمةُ المرور مرّةً واحدة | `permission:users.invite` |
| `PUT` | `/admin/users/{id}` 🔄 1.1.0 | تعديلُ الاسم والبريد والهاتف — لمن يعلوه دوراً | `permission:users.manage` |
| `POST` | `/admin/users/{id}/roles` | إسنادُ دور | `permission:users.manage` |
| `DELETE` | `/admin/users/{id}/roles` | سحبُ دور | `permission:users.manage` |
| `POST` | `/admin/users/{id}/activation` | إقفالُ حسابٍ أو فتحُه | `permission:users.manage` |
| `POST` | `/admin/users/{id}/password` | تبديلُ كلمة مرور ⇐ الجديدةُ مرّةً واحدة | `permission:credentials.manage` |
| `GET` | `/admin/credentials` 🔄 1.1.0 | بطاقاتُ الدخول — 25 في الصفحة بـ`?page=` و`meta`، ومرشّحُ `course_circle_uuid`، وتُفكّ كلماتُ الصفحة وحدها | `permission:credentials.export` |
| `POST` · `PUT` | `/admin/courses` · `/admin/courses/{uuid}` | دورةٌ جديدة أو تحريرُها | `permission:courses.manage` |
| `POST` | `/admin/courses/{uuid}/activate` | «اجعلها الدورة الجارية» | `permission:courses.manage` |
| `POST` · `PUT` | `/admin/shifts` · `/admin/shifts/{uuid}` | دوامٌ وأيامُه الأسبوعية | `permission:shifts.manage` |
| `POST` · `PUT` | `/admin/circles` · `/admin/circles/{uuid}` | حلقةٌ — هويّتُها، و🔄 1.1.0 تشغيلُها في الدورة الجارية في الطلب نفسه (`shift_uuid` · `room` · `capacity`)، ويعود `capacity_notice` إن تجاوزت الطاقة (§3.13) | `permission:circles.manage` |
| `POST` | `/admin/circles/{uuid}/run` | تشغيلُ الحلقة في دورةٍ ودوام | `permission:circles.manage` |
| **ما كان في اللوحة وحدها ✅ beta.7** — §3.10.6 | | | |
| `GET` | `/admin/teachers/{uuid}` 🔄 1.1.0 | الأستاذُ بحقوله كلّها وواصفاته المخصّصة — لاستمارة التعديل (§3.13) | `permission:teachers.manage` |
| `POST` · `PUT` · `DELETE` | `/admin/teachers` · `/admin/teachers/{uuid}` | أستاذٌ — بأفعال اللوحة نفسِها (`SaveTeacher`)، و🔄 1.1.0 `custom_fields` | `permission:teachers.manage` |
| `POST` | `/admin/teachers/{uuid}/account` | حسابُ دخولٍ لأستاذٍ بلا حساب ⇐ الكلمةُ مرّةً واحدة. 🔄 1.1.0 لا يدعوه البرنامج (يُنشأ الحساب مع الأستاذ)، ويبقى للنسخ الأقدم | `permission:teachers.manage` |
| `GET` · `POST` · `PUT` | `/admin/announcements` · `/admin/announcements/{uuid}` | الإعلاناتُ منشورةً ومسودّة، ونشرُها وتحريرُها | `permission:announcements.manage` |
| `POST` | `/admin/announcements/{uuid}/unpublish` | سحبُ النشر — إخفاءٌ لا حذف | `permission:announcements.manage` |
| `POST` · `PUT` · `DELETE` | `/admin/custom-fields` · `/admin/custom-fields/{uuid}` | الواصفاتُ الإضافية (`SaveCustomField`) | `permission:settings.manage` |
| `POST` · `PUT` · `DELETE` | `/admin/traits` · `/admin/traits/{uuid}` | الصفاتُ الشخصية (`SavePersonalTrait`) — المُسندةُ لا تُحذف 422 | `permission:settings.manage` |
| **الصور ✅ 1.0.2** — multipart، §3.10.7 | | | |
| `POST` · `DELETE` | `/admin/students/{uuid}/photo` | صورةُ الطالب: رفعٌ واستبدالٌ وحذف | `permission:students.manage` |
| `POST` · `DELETE` | `/admin/teachers/{uuid}/photo` | صورةُ الأستاذ | `permission:teachers.manage` |
| `POST` · `DELETE` | `/admin/institute/logo` | شعارُ المعهد العامل | `permission:settings.manage` |
| `POST` · `DELETE` | `/admin/announcements/{uuid}/image` 🔄 1.1.0 | صورةُ الإعلان (2MB، JPEG/PNG/WebP) — تُرفع بعد حفظه | `permission:announcements.manage` |
| **التقاريرُ والإحصائيات 🔄 1.1.0** — §3.13 | | | |
| `GET` | `/admin/reports` | التقريرُ المخصّص بمحرّك اللوحة (`ReportQuery`)، صفوفُه كلّها | `permission:reports.view` |
| `GET` | `/admin/stats` | الإحصائيات (`StatsQuery`): الترتيبُ كاملاً، وتوزيعُ الحالات، ومنحنى الحضور | `permission:reports.view` |
| **المناهج ✅ م.6.5** — §3.10.5 | | | |
| `POST` | `/admin/curricula` | إنشاءُ منهج | `permission:curricula.manage` |
| `PUT` | `/admin/curricula/{uuid}` | تحريرُ منهج — والعامُّ يُرفض 422 | `permission:curricula.manage` |
| `POST` | `/admin/curricula/{uuid}/items` | بندٌ جديد — والقرآنُ يُرفض 422 | `permission:curricula.manage` |
| `PUT` | `/admin/curriculum-items/{uuid}` | تحريرُ بند — واسمُ الجزء مسموح | `permission:curricula.manage` |
| `DELETE` | `/admin/curriculum-items/{uuid}` | حذفُ بند — والمرتبطُ بمحفوظاتٍ يُرفض 422 | `permission:curricula.manage` |
| **طلباتُ التسجيل ونسخُ قاعدة الخادم ✅ 1.0.5** — §3.10.8 | | | |
| `GET` | `/admin/registrations` | طلباتُ «سجّل مسجدك» من الموقع، الأحدثُ أوّلاً، و`?status=` يصفّيها | `permission:institutes.manage` |
| `PUT` · `DELETE` | `/admin/registrations/{id}` | حالةُ الطلب `{status}` ومن قيّدها، أو حذفُه | `permission:institutes.manage` |
| `GET` · `POST` | `/admin/backups` | أرشيفاتُ مجلَّد النسخ على الخادم، أو كتابةُ أرشيفٍ جديد للقاعدة كاملةً | `permission:system.debug` |
| `GET` | `/admin/backups/{name}` | تنزيلُ أرشيف (`application/zip`) | `permission:system.debug` |

**الحارس `role:` لا `permission:`** في نقاط `teacher/guardian/student` — أي أن المشرف الذي يملك
`students.view` لا يصل `/guardian/children`؛ الوصول محسوم بالدور لا بالصلاحية. من يملك الأدوار
وأيّ صلاحية موزّعة عليها: [ERD.md §7](ERD.md) و`RolesAndPermissionsSeeder`.

---

## 3. تفصيل النقاط

### 3.1 `POST /auth/login`

```jsonc
// الطلب — كل الحقول مطلوبة
{
  "username": "teacher2395",        // اسم المستخدم المولَّد أو البريد لمن له بريد 🔄 م.4.7
  "password": "…",
  "device_name": "iPhone الأستاذ"   // اسم التوكن في personal_access_tokens (≤64)
}
```

```jsonc
// 200
{
  "token": "12|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "user": {
    "id": 41,
    "name": "أحمد بن سعيد",
    "username": "teacher2395",
    "email": null,                  // الطالب وولي الأمر بلا بريد 🔄 م.4.7
    "roles": ["teacher"]            // ✅ م.5.1 — كانت فارغة دائماً
  }
}
```

🔄 **م.5.1: `roles` صارت تعمل.** كانت تعود `[]` دائماً لأن المسار خارج `institute.scope` فمفتاح فريق
spatie غير مضبوط. صار `AuthController::identity()` يحسم النطاق **إن أمكن** قبل قراءة الأدوار.
وحسابٌ بلا معهد مرتبط يبقى يدخل بنجاح و`roles` فارغة — التمييز مقصود بين «كلمة مرور خاطئة»
و«حسابك غير مربوط بمعهد»، والثاني يُكتشف عند أول نقطة بيانات (§4).

🔄 **1.3.1: ومعها الأدوارُ العابرة.** `developer` و`super_admin` يُسندان على فريق `User::GLOBAL_TEAM_ID` لا على معهد،
فكانا يغيبان عن `roles` ويردّ التطبيقُ الواحد حسابَهما. صارت `roles` = أدوارُ المعهد + `globalRoleNames()`
(`LoginRolesTest`: الأدوارُ الثمانية كلُّها).

🔄 **م.4.7:** الحقل كان `email` فصار `username` يقبل الاثنين — الطالب وولي الأمر لا بريد لهما وهما
جمهور هذه التطبيقات. التفصيل في [CHECKPOINT-PHASE-4.7.MD](checkpoints/CHECKPOINT-PHASE-4.7.MD) §3–4.

### 3.2 `POST /auth/logout` · `GET /auth/me`

`logout` يحذف **التوكن الحالي وحده** (`currentAccessToken()->delete()`) فلا يُخرج بقيةَ أجهزة
المستخدم ⇒ `{"message":"تم تسجيل الخروج."}`. 🔄 1.3.0 — **ويحذف صفَّ الإشعارات (`devices`) الذي سجّله هذا
التوكن** (`devices.personal_access_token_id`): كان هاتفُ العائلة يبقى يتلقّى إشعاراتِ أبٍ خرج منه. وصفوفُ ما قبل
1.3.0 بلا توكنٍ مربوط، فتُربط حين يعيد الجهازُ تسجيلَه بعد التحديث. ودخولٌ بجلسة الويب (لا توكنَ مخزَّناً) يخرج
بلا خطأ — كان يسقط بـ500.
`me` يعيد نفس كائن `user` أعلاه بلا تغليف (`id`, `name`, `username`, `email`, `roles`).

### 3.3 `POST /devices/register`

```jsonc
// الطلب
{
  "device_uuid": "0199…",     // مطلوب · uuid يولّده العميل ويثبت مدى عمر التثبيت
  "app": "teacher",           // مطلوب — teacher · guardian · student · admin_mobile · admin_desktop (🔄 1.3.0: كان نصّاً حرّاً)، ونفسُها في sync/pull
  "platform": "android",      // اختياري ≤32
  "app_version": "1.0.0",     // اختياري ≤32
  "fcm_token": "…",           // اختياري ≤512 — يُكتب في devices
  // ✅ beta.7 — وصفُ الجهاز لإحصاءات المطوّر («الأجهزة المزامِنة»)، كلُّه اختياري:
  "app_build": 7,             // رقمُ البناء
  "device_type": "phone",     // phone | tablet | desktop
  "manufacturer": "samsung", "brand": "samsung", "model": "SM-A155F",
  "os_version": "Android 14", "sdk_int": 34,
  "screen": "384x854",        // نقاطٌ منطقية، أصغرُ الضلعين أولاً
  "locale": "ar-SY", "memory_mb": 8192, "is_physical": true
}
```

```jsonc
// 201
{ "device_uuid": "0199…", "last_pulled_seq": 0 }
```

استدعاؤه ثانيةً بنفس `device_uuid` **تحديثٌ لا إنشاء** (`updateOrCreate`) ولا يُصفّر
`last_pulled_seq` — فإعادة التسجيل عند كل إقلاع آمنة. والتطبيقاتُ منذ beta.7 تعيده **مرّةً بعد كل
تحديث** (نسختُها محفوظةٌ في `app_state`)، فتبقى نسخةُ الجهاز في اللوحة صحيحة. ولا شيءَ في الوصف
يعرّف صاحبَه: لا اسمُ الحاسوب ولا اسمُ المستخدم ولا معرّفُ العتاد.

### 3.4 `GET /bootstrap` — أول استدعاء بعد الدخول

هذه هي النقطة التي تُبنى بها الشاشة الأولى في كل تطبيق: لقطةٌ صغيرة تكفي لعرض واجهة عاملة **قبل**
أن تبدأ المزامنة التزايدية. لا تأخذ أي معامل، ونطاقها محسوم من التوكن وحده.

```jsonc
// 200
{
  "user": {                                     // ✅ م.5.1
    "name": "أحمد بن سعيد",
    "roles": ["teacher"],                       // الدور هنا يبني عليه التطبيق توجيهه
    "permissions": ["attendance.take", "…"],    // ✅ م.6.1 — صلاحياته في هذا المعهد
    "teacher_uuid": "0199…"                     // ✅ م.5.3 — null لمن ليس أستاذاً
  },
  "institute": {
    "uuid": "0199…",
    "name": "معهد النور",
    "logo_path": null,
    "theme": {                                  // ✅ م.5.1 — هوية المعهد الموحّدة
      "primary":   "#7d0a0a",                   // الترويسات والأزرار والروابط
      "secondary": "#ffbf9b",                   // الإبرازات والشارات
      "surface":   "#ead196"                    // خلفية الصفحات والبطاقات
    },
    "attendance": {                             // ✅ م.5.1
      "late_grace_minutes": 0                   // تُطرح من دقائق التأخير المحسوبة (§6)
    },
    "points": {                                 // ✅ م.6.6 — ثوابتُ حساب النقاط
      "teacher_daily_limit": 100,               // 🔄 1.2.2 — حدُّ الأستاذ اليومي، وصفرٌ بلا حدّ
      "quran_per_15_lines": 10,
      "hadith_per_item": 5,
      "mutun_per_bayt": 1,
      "attendance": { "present": 2, "late": 1, "excused": 0, "absent": 0 },
      "grade_multiplier": { "excellent": 100, "very_good": 80, "good": 60 }
    }
  },
  "course":    { "uuid": "0199…", "name": "دورة 1447" },   // أو null إن لا دورة جارية
  "circles": [                                              // CourseCircleResource
    {
      "uuid": "0199…",
      "circle_name": "حلقة الفرقان",
      "shift_name": "الدوام الصباحي",
      "room": "قاعة 2",
      "capacity": 15,
      "status": "active",
      "students_count": 13
    }
  ]
}
```

**`teacher_uuid` هو مفتاح ترشيح العرض في العميل.** ✅ م.5.3 — `sync/pull` يبثّ **معهداً كاملاً**
([SYNC-PROTOCOL.md §4](SYNC-PROTOCOL.md))، فتصل جهازَ الأستاذ صفوفُ `course_circle_teachers` عن
حلقات كل أساتذة المعهد بمعرّفاتِ أساتذةٍ لا يعرف أيُّها هو. بدون هذا الحقل لا يستطيع أن يرشّح
«حلقاتي» من مخزنه المحلّي، فيبقى معتمداً على `/teacher/circles` — أي على الشبكة. وهو `null` لمن
ليس أستاذاً، وثابتٌ لا يتغيّر، فيُحفَظ مع لقطة `/bootstrap` ويُقرأ منها أوف-لاين.

> ⛔ **م.10 (هوية v3):** الحقل باقٍ في `/bootstrap` و`sync/pull` وفي `institutes.settings.theme` دون تغيير، لكن العملاء **لا يطبّقونه** على الواجهة؛ لوحةُ نزلاً ثابتة بتباين مضمون ([DESIGN-SYSTEM.md](DESIGN-SYSTEM.md)). وما يلي وصفُ العقد كما بُني.

**`theme` عقدٌ من ثلاثة ألوان لا لوحةٌ كاملة.** الخادم يشتقّ منها سلالمَ التدرّج للوحة وصفحات
الطباعة (`App\Support\InstituteTheme`)، و`mousqe_ui` يشتقّها للتطبيقات **بنفس النسب** — خلطٌ خطّي في
sRGB نحو الأبيض للفواتح ونحو الأسود للدواكن، واللونُ المُدخَل يقع عند الدرجة الأساسية
(`brand-600` · `gold-500` · `sand-100`). النسبُ الدقيقة في ثوابت ذلك الصنف، وهي **جزءٌ من العقد**:
تغييرُها يغيّر شكل التطبيقات كلّها. معهدٌ لم يضبط ألوانه يعود بلوحة `design/design-tokens.json`
الافتراضية، فالحقل موجود دائماً ولا يحتاج العميل إلى حالة «بلا ثيم».

وتغييرُ الألوان من اللوحة يصل الأجهزةَ **مرّتين**: في `/bootstrap` عند الإقلاع، وفي `sync/pull`
لأن `institutes` صفٌّ يُزامَن ([SYNC-PROTOCOL.md §2](SYNC-PROTOCOL.md)).

**`permissions` هي ما يبني عليه الديسكتوب واجهته** ✅ م.6.1 — لا اسمُ الدور. فالفرق بين المشرف
ومديرِ المعهد صلاحياتٌ لا نسخةُ برنامج ([APPS-FEATURES.md §4.1](APPS-FEATURES.md))، وبناءُ الواجهة
على أسماء الأدوار كان يعني نسخَ كتالوج الصلاحيات إلى Dart فيفترق السطحان عند أول تعديل عليه.
والقائمة محسوبةٌ بـ`can()` لكل صلاحية لا بقراءة إسنادات المستخدم، فيدخلها ما يمنحه `Gate::before`
لحاملي الأدوار العابرة (مبرمج/مشرف أعلى) — وإلا لعادت لهم **فارغة** وهم يملكون كل شيء.

**`points` ثوابتُ حسابٍ لا إعداداتُ عرض** ✅ م.6.6 — وهي **ثالثةُ مرّةٍ يتكرّر فيها النمط نفسُه**
في هذا الحقل: `theme` (م.5.1) و`attendance.late_grace_minutes` (م.5.1) وهذه. والقاعدةُ الجامعة
بينها واحدة: **ما يحسبه العميلُ محلياً يحتاج ثابتاً خادمياً، و`institutes.settings` جدولٌ لا
يُزامَن** ([SYNC-PROTOCOL.md §2](SYNC-PROTOCOL.md)) — فلا يبلغه إلا اللقطة.

وما يحتاجها هو **تقريرُ النقاط المطبوع من الديسكتوب**: عمودُ الحضور فيه مشتقٌّ يحسبه الجهاز من
صفوف `attendances` ([SYNC-PROTOCOL.md §7](SYNC-PROTOCOL.md))، فلولا هذه القيم لَحسبه بافتراضيّات
الحزمة — فيخالف رقمُ الورقة المطبوعة من الجهاز رقمَ اللوحة في **كل معهدٍ عدّل نقاطَه**، بلا خطأ
يُرمى ولا سطرَ سجلّ. وعميلٌ يتحدّث خادماً أقدم يبقى عاملاً بـ`PointsSettings::DEFAULTS` نفسِها:
الحقلُ الغائب لا يُسقط اللقطة.

**والأرقامُ الصحيحة تصل بلا كسر**: `json_encode(7.0) === '7'`، فيقرؤها العميل `num` لا `double`.

**`circles` تُملأ للأستاذ ولمن يملك `circles.view`** 🔄 م.6.1:

```text
user->teacher موجود؟        ⇒ حلقاتُه المسنَدة في الدورة الجارية   (كما كان)
وإلا can('circles.view')؟   ⇒ حلقاتُ الدورة الجارية كلُّها          (المشرف ومدير المعهد)
وإلا:                        ⇒ []                                   (ولي الأمر والطالب)
```

كانت تعود `[]` لكل من ليس أستاذاً، فيفتح الديسكتوبُ على معهدٍ بلا حلقة واحدة حتى تكتمل أولُ دورةِ
`sync/pull` — وهي آلافُ الصفوف على معهدٍ قائمٍ منذ شهور، وشاشةُ أوّلِ تشغيلٍ هي بالضبط ما بُنيت له
هذه النقطة. ⚠️ ويبقى ولي الأمر والطالب على المصفوفة الفارغة: تطبيقا المرحلتين 7 و8 يحتاجان
توسيعاً ثانياً (أبناء ولي الأمر / حلقة الطالب) أو الاكتفاء بنقاطهما المخصّصة — قرارٌ يُتّخذ في
مرحلته (§7).

### 3.5 `GET /teacher/circles` · `GET /teacher/sessions/{date}`

`circles` ⇒ `{"data": [ …CourseCircleResource كما في §3.4… ]}` — حلقات **الدورة الجارية** المسنَدة
لهذا الأستاذ فقط، مع `students_count` من `withCount('activeEnrollments')`.

`sessions/{date}` — التاريخ في المسار (`Carbon::parse`)، والحلقة في `?course_circle_uuid=…`،
وحلقةٌ ليست للأستاذ ⇒ 404:

```jsonc
// 200 — و "data": null إن لا جلسة في ذلك اليوم
{
  "data": {
    "uuid": "0199…",
    "course_circle_uuid": "0199…",
    "session_date": "2026-09-06",
    "status": "draft",              // draft | completed | locked
    "editable": true,               // AttendanceSession::isEditable() — انظر SYNC-PROTOCOL §6
    "completed_at": null,
    "attendances": [
      {
        "uuid": "0199…",
        "student_uuid": "0199…",
        "student_name": "محمد بن خالد",
        "status": "present",        // present | absent | late | excused
        "late_minutes": null,
        "note": null,
        "recorded_at": "2026-09-06T08:12:44.310000Z"
      }
    ]
  }
}
```

`attendances` محمّلة دائماً هنا (`sessionOn` تعمل `with('attendances.student')`)، وغائبة حيث لم
تُحمَّل (`whenLoaded`).

### 3.6 نقاط ولي الأمر

> 🔑 **م.7.1: هذه النقاطُ الأربعُ هي كلُّ مصادر تطبيق ولي الأمر — لا يستدعي `sync/pull` إطلاقاً.**
>
> التيّارُ يبثّ **معهداً كاملاً** لكل الأدوار ([SYNC-PROTOCOL.md §4](SYNC-PROTOCOL.md))، وهو على
> جهاز الأستاذ حِملٌ وعلى جهاز الأب **تسريب**: أسماءُ كلِّ طلاب المعهد وحضورُهم في هاتف كلِّ
> وليّ، وهو ليس طاقماً. ولا يحتاجه أصلاً — من يستدعي التيّارَ من **يكتب** في الطابور ليعرف ما
> حُسم من كتابته، ووليُّ الأمر لا يملك `sync.push`.
>
> ولذلك تعيد هذه النقاطُ **ما يُعرَض جاهزاً** — الملخّصَ والمنحنى محسوبين — لا صفوفاً يجمعها
> العميل. والأوف-لاين يبقى قائماً: العميلُ يخزّن استجابةَ كلِّ نقطةٍ لقطةً في drift ويقرأ منها
> بلا شبكة. القرارُ وحجّتُه في [PHASE-7-STAGES.MD §0.1](phases/PHASE-7-STAGES.MD).

`GET /guardian/children` ⇒ `{"data": [ StudentResource ]}`:

```jsonc
{ "uuid": "0199…", "registration_no": "1042", "full_name": "محمد بن خالد المصري",
  "photo_path": null, "status": "active" }
```

`GET /guardian/children/{student_uuid}/attendance` — 🔄 **م.7.1: صار شكلُه شكلَ `/student/me/attendance`
(§3.7) حرفياً**، وكان `{"data":[ … ]}`. الشاشتان تعرضان الشيءَ نفسَه لجمهورين — الأبُ يرى نسبةَ ابنه
والابنُ يرى نسبتَه — وعقدان مختلفان لنفس الرقم يعنيان حسابَه مرّتين. ابنٌ ليس له ⇒ 404:

```jsonc
{
  "summary": { "present": 84, "absent": 6, "late": 3, "excused": 2,
               "total": 95, "rate": 93.5 },
  "trend":  [ { "date": "2026-08-08", "rate": 100.0, "sessions": 1 },
              { "date": "2026-08-09", "rate": null,  "sessions": 0 }, … ],   // 30 يوماً
  "recent": [ …AttendanceResource… ]                                        // آخر 30 سجلاً
}
```

**و`session_date` صار في `AttendanceResource`** 🔄 م.7.1 — ولم يكن. المورد كان يعيد `recorded_at`
وحده، وهو **لحظةُ كتابة الأستاذ لا يومُ الحضور**: أستاذٌ يصحّح جلسةَ أمس اليوم يكتب `recorded_at`
اليومَ، فيقع السجلُّ في اليوم الخطأ عند من يقرأ يوماً بيوم. كان يكفي شاشةَ الأستاذ لأنها تفتح
يوماً بعينه فتعرفه مسبقاً، ولا يكفي وليَّ الأمر ولا الطالب. **والحقلُ `whenLoaded`**: يظهر حيث
حُمِّلت العلاقةُ ويغيب حيث لم تُحمَّل، فلا n+1 صامت في القوائم الطويلة.

`GET /guardian/children/{student_uuid}/progress` ✅ **م.7.1** ⇒ `{"data": { "<اسم المنهج>": [ ProgressResource ] }}`
— مقصورةً على `in_progress` و`memorized` و`mastered`، ونظيرتُها `/student/me/progress` (§3.7).

`GET /guardian/excuses` ✅ **م.7.1** ⇒ `{"data": [ AbsenceExcuseResource ]}` — الأحدثُ أوّلاً، ≤50:

```jsonc
{ "uuid": "0199…", "student_uuid": "0199…", "student_name": "محمد بن خالد",
  "from_date": "2026-09-08", "to_date": "2026-09-10", "reason": "سفر عائلي",
  "status": "rejected", "status_label": "مرفوض",          // pending | approved | rejected
  "reviewed_at": "2026-09-09T07:10:00.000000Z",
  "review_note": "الدورة في أيامها الأخيرة.",             // جوابُ الطاقم — بدونه رفضٌ بلا سبب
  "submitted_at": "2026-09-07T19:44:00.000000Z" }
```

**ولماذا نقطةٌ أصلاً؟** لأن حالةَ الإذن كانت ستصل في `sync/pull`، ووليُّ الأمر خرج من التيّار
كلِّه. بدونها يقدّم إذناً ثم **لا يرى جوابَه أبداً** — وهي ميزتُه الوحيدة التي يكتب فيها.
**والنطاقُ أبناؤه لا ما قدّمه هو**: المشرفُ يقدّم الإذنَ نيابةً عنه حين يصل هاتفياً، وذاك إذنٌ
عن ابنه يحقّ له أن يتابعه.

`POST /guardian/excuses`:

```jsonc
// الطلب
{ "student_uuid": "0199…", "from_date": "2026-09-08", "to_date": "2026-09-10",
  "reason": "سفر عائلي" }          // reason ≤500 · to_date ≥ from_date
// 201
{ "uuid": "0199…", "status": "pending" }   // pending | approved | rejected
```

هي **الكتابة الوحيدة في النظام عبر REST مباشر لا عبر `sync/push`** — لأن ولي الأمر لا يملك
`sync.push` أصلاً، ولأن تقديم إذن حدثٌ متّصلٌ بطبعه لا يحتاج طابوراً أوف-لاين.

**والحصرُ في الاستعلام لا في العرض** في النقاط الأربع كلِّها: كلُّ قراءةٍ تبدأ من
`guardian->students()`، وطلبُ ابنٍ ليس له ⇒ **404 لا 403** — لأن 403 يؤكّد وجودَ الطالب (§4).

### 3.7 نقاط الطالب

`GET /student/me/attendance`:

```jsonc
{
  "summary": { "present": 84, "absent": 6, "late": 3, "excused": 2,
               "total": 95, "rate": 93.5 },        // rate = (present+late)/(total-excused) · null إن لا سجل
  "trend":  [ { "date": "2026-08-08", "rate": 100.0, "sessions": 1 },
              { "date": "2026-08-09", "rate": null,  "sessions": 0 }, … ],   // 30 يوماً بالضبط
  "recent": [ …AttendanceResource… ]                // آخر 20
}
```

🔑 **م.7.1: يومٌ بلا جلسة `rate: null` لا `0.0`** — وكان صفراً. هذه قاعدةُ م.6.6 حرفياً («ما لم
يُسجَّل لا يُفترض، و`null` ليست صفراً» — [CHECKPOINT-PHASE-6.6.MD §3](checkpoints/CHECKPOINT-PHASE-6.6.MD))
مطبَّقةً على السطح الخادمي بعد أن طُبِّقت في `StatsRepository` على سطح الديسكتوب. الصفرُ كان يقول
«حضر صفراً بالمئة» عن يومِ جمعةٍ لا تفقُّدَ فيه أصلاً؛ ولم يظهر أثرُه في اللوحة لأن مكوّنَ المنحنى
يرشّح دوائرَه بـ`sessions > 0` — لكنّ **الخطَّ الواصلَ** كان يهبط إليها، فيبدو منحنى طالبٍ مواظبٍ
مسنَّناً بين المئة والصفر. **ويومٌ كلُّ سجلّاته «غائب بعذر» ⇒ `null` كذلك**: الغائبُ بعذر خارج المقام،
ويومٌ لا مقامَ له لا نسبةَ له. **فالعميلُ يميّز الحالتين**: `null` تُعرَض «لا جلسة» لا «0%».

`GET /student/me/progress` ⇒ `{"data": { "<اسم المنهج>": [ ProgressResource ] }}` — مجمَّعة باسم
المنهج العربي، ومقصورة على `in_progress` و`memorized` و`mastered`:

```jsonc
{ "uuid": "0199…", "item_name": "جزء عمّ", "item_code": "juz-30", "sort_order": 30,
  "status": "memorized", "status_label": "محفوظ", "percent": 100, "score": 92,
  "points": 10.0, "started_on": "2026-07-01", "completed_on": "2026-08-20",
  "achieved_on": null, "notes": null }
```

✅ **م.7.1: `ProgressResource` بُني، وكان مؤجَّلاً إلى «ما قبل م.8»** (§8). كانت هذه **النقطةَ
الوحيدة في النظام التي تعيد نموذجاً خاماً** — كلَّ أعمدة `student_curriculum_progress` بمفاتيحها
الداخلية (`student_id`، `curriculum_item_id`، `teacher_id`) وبشكلٍ غيرِ مثبَّتٍ بعقد. قُدِّم لأن
م.7.1 فتحت نقطةَ تقدُّمٍ ثانيةً لولي الأمر (§3.6)، ولا معنى لتثبيت شكلِ إحداهما وترك الأخرى — ولا
لمضاعفة غير المثبَّت. **ولا مفتاحَ داخلياً في الخرج**، و`points` رقمٌ لا نصّ (العمود `decimal:2`
يصل نصّاً «12.00» بلا تحويل).

### 3.8 `GET /institutes` ✅ م.6.1 — مبدّل المعاهد

```jsonc
// 200
{
  "current": "0199…",                       // المعهد الذي يعمل فيه هذا الطلب
  "data": [ { "uuid": "0199…", "name": "معهد النور",
              "logo_path": null, "is_active": true } ]
}
```

من يرى ماذا: حاملُ الدور العابر (مبرمج · مشرف أعلى) يرى **كل** المعاهد، وغيرُه يرى ما له فيه سجلٌّ
أو دورٌ مسنَد — أي صفّاً واحداً في الحال الغالبة.

**والتبديلُ بلا حالةٍ على الخادم:** الجهاز يختار معهداً من هذه القائمة ثم يُرفق `uuid`ه في ترويسة
`X-Institute` مع كل طلب لاحق (§4). فلا جلسةَ تُخزَّن، وجهازان لنفس الحساب يعملان في معهدين في آنٍ
واحد بلا أن يزيح أحدُهما الآخر — وهو الفرق عن مبدّل اللوحة الذي يثبّت الاختيار في الجلسة.

### 3.9 نقاط التعارضات ✅ م.6.1 — `permission:conflicts.review`

`GET /sync/conflicts?status=pending|reviewed|all` (الافتراضي `pending`، وحدُّها 200 صفّاً):

```jsonc
{ "data": [ {
  "uuid": "0199…",
  "table_name": "attendances",
  "row_uuid": "0199…",
  "server_payload": { "status": "present", "recorded_at": "…" },   // القيمة الباقية
  "client_payload": { "status": "absent",  "recorded_at": "…" },   // القيمة المرفوضة
  "resolution": "server_wins",          // أو client_wins بعد قلب الحكم
  "device_uuid": "0199…",
  "reviewed_by": "أحمد بن سعيد",        // أو null
  "resolved_at": null, "created_at": "…"
} ] }
```

`POST /sync/conflicts/{uuid}/resolve` بجسم `{"decision": "client_wins"}` أو `{"decision": "server_wins"}`:

| القرار | الأثر |
|---|---|
| `client_wins` | `App\Actions\OverturnSyncConflict` — تُعاد كتابة قيمة الجهاز عبر `TakeAttendance`، فتدخل `change_log` وتصل الأجهزةَ في سحبها التالي. جلسةٌ مقفلة ⇒ 422 برسالة الفعل |
| `server_wins` | `App\Actions\ReviewSyncConflict` — خَتمٌ بلا كتابة: الصفّ يحمل قيمة الخادم منذ لحظة الدفع، والقرارُ هنا «لا تفعل» موثَّقاً باسم من قرّره ووقتِه |

**ولماذا نقطةُ قراءةٍ مباشرة لا `sync/pull`؟** لأن `sync_conflicts` جدولٌ **لا يُزامَن**
([SYNC-PROTOCOL.md §7](SYNC-PROTOCOL.md)) — هو أثرُ الدفعة لا بيانُ المعهد. والحكمُ فيه متّصلٌ
بطبعه: من يقلب حكماً ينتظر نتيجته، ولا معنى لأن يُصفّ قرارٌ أوف-لاين على تعارضٍ قد يكون حُسم من
جهازٍ آخر. والحصرُ بمعهد المستخدم — عدا `system.debug` فهي أداةُ تشخيصٍ عند المبرمج، وصفوفُ ما قبل
هجرة `institute_id` بلا معهد فلا يراها غيرُه.

### 3.10 سطحُ الإدارة ✅ م.6.2 — `/admin/*`

هذه هي النقاط التي **لم تكن موجودة إطلاقاً** قبل م.6.2: كلُّ ما تكتبه اللوحةُ من معاهدَ ومستخدمين
وأدوارٍ وبياناتِ دخولٍ وبنيةِ دورةٍ كان يمرّ من `app/Actions/` مباشرةً بلا نقطةِ API واحدة. وكلُّها
**فوق تلك الأفعال نفسِها** بلا إعادة كتابة منطق ([ARCHITECTURE.md §3](ARCHITECTURE.md)) — والحراسةُ
فيها لا هنا: `AssignUserRole::assertAssignable` و`outranks` تُطبَّقان على السطحين معاً.

#### 3.10.1 القاعدة الحاكمة: أيّ كتابةٍ REST وأيّها في الطابور؟

| الصنف | القناة | لماذا |
|---|---|---|
| ما يُكتب **أوف-لاين** ويقبل التأخير: تسجيلُ طالب، التسجيلُ في حلقة، النقل، مراجعةُ الأعذار | **نوعُ عمليةٍ في `sync/push`** (§6) | يكتبه المشرف في المسجد بلا شبكة، ولا ينتظر جواباً فورياً |
| ما هو **متّصلٌ بطبعه**: الحسابات والأدوار وكلماتُ المرور وإقفالُها، وإنشاءُ معهد، وبنيةُ الدورة | **REST مباشر** (هنا) | من يُنشئ حساباً ينتظر كلمةَ مرورٍ ليطبعها؛ ولا معنى لطابورٍ يحمل سرّاً إلى وقتٍ لاحق. نظيرُ `POST /guardian/excuses` (§3.6) |

**ولماذا الدوراتُ والدواماتُ والحلقات في الصفّ الثاني؟** لأنها **بنيةٌ يُبنى عليها لا حدثٌ يُسجَّل**:
الجلسةُ والتسجيلُ والتفقّد تُعلَّق كلُّها على `course_circles`. ولو صُفَّت أوف-لاين لَصفَّ الجهازُ
فوقها عشراتِ العمليات ثم رُفض أصلُها فسقط ما فوقه. وهي تُهيَّأ **مرّةً في الفصل** من مكتبٍ لا من
مسجدٍ بلا شبكة.

**ولماذا لا `GET` لهذه الثلاثة؟** لأن `courses` و`shifts` و`circles` و`course_circles` جداولُ
**تُزامَن**، فالديسكتوب يقرؤها من drift لا من الشبكة — وما يُكتب هنا يعود إليه في `sync/pull` بلا
نقطةِ قراءةٍ ثانية. والاستثناءان الوحيدان `users` و«البطاقات»، وسببُهما في §3.10.3.

#### 3.10.2 المعهدُ وألوانُه

```jsonc
// PUT /admin/institute   (المعهد العامل — settings.manage)
// PUT /admin/institutes/{uuid} · POST /admin/institutes   (institutes.manage)
{
  "name": "معهد النور",
  "short_name": "النور", "phone": "…", "email": "…", "address": "…", "is_active": true,
  "theme":      { "primary": "#7d0a0a", "secondary": "#ffbf9b", "surface": "#ead196" },
  "attendance": { "late_grace_minutes": 5 },
  "points":     { "…": "كما تعود في data" }
}
```

```jsonc
// 200 (أو 201 للإنشاء)
{ "data": { "uuid": "0199…", "name": "معهد النور", "short_name": "النور",
            "phone": null, "email": null, "address": null, "is_active": true,
            "logo_path": null,
            "theme": { … }, "attendance": { … }, "points": { … } } }
```

**المجموعاتُ الثلاث اختيارية**: ما لا يصل منها يُملأ من الحالة المخزَّنة، فتبعث الشاشةُ بابَ الألوان
وحده بلا أن تمسح إعداداتِ النقاط. والقواعدُ مقروءةٌ من `App\Support\InstituteForm` نفسِه الذي
تستعمله شاشتا اللوحة — نموذجٌ واحد للمعهد لا نموذجان يفترقان عند أوّل تعديل.

**والإنشاء يمرّ بـ`CreateInstitute`** فيخرج المعهدُ ومعه **دورةٌ أولى مسودّة**؛ وإلا استقبل صاحبَه
بستّ شاشات تقول «لا توجد دورة جارية».

⚠️ **`institutes.manage` منزوعةٌ من `admin` عمداً** ([APPS-FEATURES.md §4.3](APPS-FEATURES.md)):
مديرُ المعهد يحرّر معهدَه من `/admin/institute` ولا ينشئ ثانياً.

#### 3.10.3 المستخدمون والأدوارُ وبياناتُ الدخول

```jsonc
// POST /admin/users            ⇒ 201
// { "first_name":"خالد", "last_name":"المصري", "email":null, "phone":null,
//   "role":"supervisor", "institute_uuid": null }   // المعهدُ العامل حين يُترك فارغاً
{
  "data": { "id": 41, "name": "خالد المصري", "username": "supervisor4821",
            "email": null, "phone": null, "is_active": true,
            "roles": [ { "role": "supervisor", "label": "مشرف",
                         "institute": "معهد النور", "is_global": false } ] },
  "credentials": { "username": "supervisor4821", "password": "48213097" }   // مرّةً واحدة
}
```

| النقطة | الجسم | الأثر |
|---|---|---|
| `GET /admin/roles` | — | `{"assignable":[…], "creatable":[…]}` — كلُّ صفٍّ `{name, label, is_global, rank}`. **`rank` الأصغرُ أعلى** |
| `GET /admin/users?q=&role=&scope=` | — | `{"data":[…], "meta":{current_page,last_page,total}}`. و`scope=all` لحاملِ الدور العابر وحده، وإلا فالمعهدُ العامل |
| `POST /admin/users/{id}/roles` | `{"role":"supervisor","institute_uuid":null}` | إسنادٌ ⇐ `AssignUserRole` |
| `DELETE /admin/users/{id}/roles` | نفسه | سحبٌ ⇐ `RevokeUserRole` |
| `POST /admin/users/{id}/activation` | `{"is_active":false}` | إقفالٌ ⇐ `ToggleUserActivation`؛ والمقفلُ تسقط رموزُه عند أوّل طلب (§5) |
| `POST /admin/users/{id}/password` | `{"password":null}` | توليدُ ثمانية أرقام، أو كلمةٌ يكتبها المشرف ⇐ `ChangeUserPassword`. الردُّ `{"credentials":{…}}` |
| `GET /admin/credentials?role=&q=` | — | `{"data":[{id,name,role,username,password,is_active,detail}]}` — بطاقاتٌ جاهزةٌ للطباعة، و`password` يعود `null` لمن بدّل كلمته بنفسه |

**`id` لا `uuid` — عمداً.** `users` جدولٌ **لا يُزامَن** ([SYNC-PROTOCOL.md §2](SYNC-PROTOCOL.md)):
حمولتُه بيانات دخول لا تُبثّ في تيّارٍ يقرؤه كل جهاز في المعهد. فلا عمود `uuid` فيه أصلاً لأن لا صفَّ
منه يعبر `change_log` ليحتاج معرّفاً عالمياً. **وهو نفسُه سببُ وجود نقطتَي قراءةٍ هنا وحدهما**: ما لا
يصل في `sync/pull` لا بدّ أن يُقرأ من الشبكة.

**ولماذا كتالوجُ أدوارٍ من الخادم؟** لأن البديل كان نسخَ `PanelRole` وهرمَه وتسمياتِه العربية إلى
Dart، فيفترق السطحان عند أوّل تعديل — وهو القرار 3 في
[PHASE-6-STAGES.MD §0](phases/PHASE-6-STAGES.MD): الفرق بين الأدوار صلاحياتٌ لا نسخةُ برنامج.

**والحراسةُ رتبةٌ لا صلاحيةٌ وحدها:** لا يُسند أحدٌ دوراً أعلى من دوره (`assertAssignable`)، ولا
يبدّل مشرفٌ كلمةَ مشرفٍ نظيره ولا يُقفل حسابَه (`outranks`). ورفضُ الفعل **422 برسالته العربية** لا
403 — فهو حكمُ الفعل لا حكمُ الوسيط (§5).

#### 3.10.4 بنيةُ الدورة

| النقطة | الجسم | الفعل |
|---|---|---|
| `POST · PUT /admin/courses[/{uuid}]` | `{name, starts_on, ends_on?, status, notes?}` | `SaveCourse` |
| `POST /admin/courses/{uuid}/activate` | — | `ActivateCourse` — تُنزل الجاريةَ السابقة |
| `POST · PUT /admin/shifts[/{uuid}]` | `{course_uuid?, name, starts_at:"08:00", ends_at:"11:00", sort_order?, is_active?, weekdays:[0..6]}` | `SaveShift` — الأيامُ تُحذف وتُعاد كتابتُها بالنموذج فيراها مراقبُ المزامنة |
| `POST · PUT /admin/circles[/{uuid}]` | `{name, level?, color?, sort_order?, is_active?, notes?}` | `SaveCircle` |
| `POST /admin/circles/{uuid}/run` | `{course_uuid?, shift_uuid, room?, capacity?}` | `RunCircleInCourse` ⇒ `CourseCircleResource` (§3.4) |

`course_uuid` المتروكُ فارغاً يعني **الدورة الجارية**، ومعهدٌ بلا دورةٍ جارية ⇒ 422 برسالته لا 500.
والحلقةُ تعمل **مرّةً واحدة في الدورة** (قيد `unique(course_id, circle_id)` في الهجرة) — يُفحص قبل
الكتابة فتعود رسالةٌ مقروءة بدل انتهاكِ قيد.

**والأفعالُ الأربعة الجديدة** (`SaveCourse` · `SaveShift` · `SaveCircle` · `RunCircleInCourse`)
أُخرجت من شاشات اللوحة التي كانت تكتب النماذجَ مباشرةً، **فصارت الشاشاتُ تستدعيها هي أيضاً** — وإلا
كان للدورة الواحدة كاتبان يفترقان عند أوّل تعديل.

#### 3.10.5 المناهجُ وبنودُها ✅ م.6.5

خمسُ نقاطٍ خلف `curricula.manage` — وهي **الفجوةُ المسمّاة** منذ م.6.2: `SaveCurriculumItem` قائمٌ
منذ م.4.5 ولا غلافَ له، فكان بابُ المناهج في الديسكتوب يحتاج متصفّحاً.

| النقطة | الجسم | الفعل |
|---|---|---|
| `POST · PUT /admin/curricula[/{uuid}]` | `{name, type, description?, sort_order?, is_active?}` | `SaveCurriculum` **جديد** |
| `POST /admin/curricula/{uuid}/items` | `{name, code?, sort_order?, count?}` | `SaveCurriculumItem` |
| `PUT · DELETE /admin/curriculum-items/{uuid}` | نفسُه · — | نفسُه · حذفٌ مباشر |

**والقناةُ REST لنفس حجج بنية الدورة (§3.10.1):** المنهجُ بنيةٌ يُبنى عليها — سجلُّ محفوظات الطالب
يُعلَّق على بنوده — ويُهيَّأ مرّةً في الفصل. ولا `GET` له: `curricula` و`curriculum_items` جدولان
يُزامَنان.

و`count` **مفتاحٌ واحدٌ في الحمولة ويُكتب في `meta` بمفتاح نوعه**: `hadiths` للحديث و`abyat`
للمتون، ولا عدّادَ لسواهما (م.4.5). و`meta` **تُدمج ولا تُستبدل**، فتحريرُ العدّاد لا يمحو
`meta.juz` الذي زرعته البذرة.

**وثلاثةُ أحكامٍ ترجع 422 برسالتها العربية:**

| الحكم | الرسالة |
|---|---|
| بندٌ جديدٌ أو محذوفٌ في منهج القرآن | «أجزاء القرآن ثابتة ولا تُضاف ولا تُحذف.» — وتحريرُ اسم جزءٍ قائمٍ **مسموح**: الثابتُ عددُها لا أسماؤها |
| بندٌ عليه سجلُّ محفوظات | «لا يمكن حذف بند مرتبط بسجل محفوظات.» |
| 🔴 تحريرُ **منهجٍ عامّ** من داخل معهد | «المناهج العامة لا تُحرَّر من داخل معهد…» — عطبٌ كشفته م.6.5، تفصيلُه في [CHECKPOINT-PHASE-6.5.MD §3](checkpoints/CHECKPOINT-PHASE-6.5.MD) |

---

#### 3.10.6 الأساتذةُ والإعلاناتُ والواصفاتُ والصفات ✅ beta.7

ما كان في اللوحة وحدها، **بأفعال اللوحة نفسِها** لا بقواعد ثانية: `SaveTeacher` و`SaveCustomField` و
`SavePersonalTrait` و`PublishAnnouncement`. الأساتذةُ والواصفاتُ والصفاتُ جداولُ تُزامَن، فلا `GET`
لها ويعود أثرُ الكتابة في `sync/pull`؛ والإعلاناتُ لا تصل الإدارةَ في التيّار، فلها قراءتُها.

| النقطة | الجسم |
|---|---|
| `POST · PUT /admin/teachers[/{uuid}]` | `{display_name, status, phone?, national_id?, birth_date?, specialization?, qualification?, address?, hired_on?, notes?, can_conduct_exams?, can_recite_hadith?, can_recite_mutun?}` — **الحقولُ الغائبة لا تُمسح**. والصلاحياتُ الثلاث 🔄 2026-10-23 تعود في الردّ |
| `POST · PUT /admin/announcements[/{uuid}]` | `{title, body, scope: all\|circle, scope_ids?: [course_circle_id], audience: [students\|guardians\|teachers], publish?: bool}` — `publish: false` مسودّة، والتحريرُ يُبقي تاريخَ النشر الأول |
| `POST · PUT /admin/custom-fields[/{uuid}]` | `{entity: student\|teacher\|circle, label, type, key?, options?: [..], group?, is_required?, is_active?, sort_order?}` — **المفتاحُ لا يتغيّر بتغيّر العنوان**: القيمُ المحفوظة معلَّقةٌ عليه |
| `POST · PUT /admin/traits[/{uuid}]` | `{name, polarity: positive\|neutral\|negative, color?, sort_order?, is_active?}` — العامّةُ (بلا معهد) لا تُحرَّر من معهد |

#### 3.10.7 الصور — صورةُ الطالب والأستاذ وشعارُ المعهد ✅ 1.0.2

العقدُ الذي بقي مغلقاً منذ م.6.2 (§8): **رفعُ ملفّ**. ثلاثةُ أزواجٍ بشكلٍ واحد، والحارسُ حارسُ استمارة
كلٍّ منها — فالمشرفُ يضع صورةَ الطالب ولا يضع شعارَ المعهد.

```jsonc
// POST /admin/students/{uuid}/photo   ·   POST /admin/teachers/{uuid}/photo   ·   POST /admin/institute/logo
// Content-Type: multipart/form-data
//   image       = <JPEG · PNG · WebP — حتى 2048 KB>      (مطلوب)
//   upload_uuid = 0199…                                   (اختياري — اسمُ الملفّ على الخادم)
// ⇒ 200
{ "data": { "photo_path": "students/0199….jpg" } }     // و"logo_path" للشعار

// DELETE /admin/students/{uuid}/photo   ·   DELETE /admin/teachers/{uuid}/photo   ·   DELETE /admin/institute/logo
// ⇒ 200
{ "data": { "photo_path": null } }
```

| القاعدة | السلوك |
|---|---|
| **التكرارُ بلا أثر** | الملفُّ يُخزَّن باسم `upload_uuid` (`students/{upload_uuid}.jpg`). رفعٌ ثانٍ بنفس المعرّف يجد العمودَ يحمل مسارَه فيعود 200 **بلا كتابة**: لا صفَّ في `change_log` ولا ملفَّ ثانٍ. وهو ما يحتاجه جهازٌ أعاد الرفعَ بعد استجابةٍ ضائعة |
| **الحذفُ نتيجة** | حذفُ صورةٍ محذوفة 200 لا 404 — كـ`recitation.delete` ([SYNC-PROTOCOL.md §3.3](SYNC-PROTOCOL.md)) |
| **الملفُّ القديم يُحذف** | الاستبدالُ والحذفُ يمحوان الملفَّ السابق من القرص العام — لا صفَّ يشير إليه بعدها |
| **الأثرُ في التيّار** | الجداولُ الثلاثة تُزامَن، فالمسارُ الجديد يصل كلَّ جهازٍ في `sync/pull`، والشعارُ يعود في `/bootstrap` أيضاً |
| **معهدٌ آخر** | طالبٌ أو أستاذٌ من معهدٍ آخر 404 — المعهدُ العامل وحده (§4) |
| **الرفض** | ملفٌّ ليس صورة أو أكبرُ من 2 MB ⇒ 422 على `image` |

**لماذا REST لا نوعُ عمليةٍ في `sync/push`؟** الملفُّ لا يُحمل في دفعة JSON: صورٌ عدّة في دفعةٍ واحدة
تتجاوز سقفَ الطلب، وترميزُها base64 يزيدها الثلث. **لكنّ الكتابةَ تبقى أوف-لاين**: برنامجُ الإدارة
يصفّ الصورةَ في طابوره كأيّ عملية، ثم يرسلها بهذه النقاط بعد الدفعة — [SYNC-PROTOCOL.md §3.4](SYNC-PROTOCOL.md).
فهي الاستثناءُ من قاعدة §3.10.1: **قناتُها REST وصنفُها أوف-لاين**.

#### 3.10.8 طلباتُ التسجيل ونسخُ قاعدة الخادم ✅ 1.0.5

بابان في برنامج الإدارة على شاشتين في اللوحة («طلبات التسجيل» و«النسخ الاحتياطية»)، وكلاهما جدولٌ أو ملفٌّ
**لا يُزامَن ولا يخصّ معهداً** — فيُقرأ من الشبكة متّصلاً.

**طلباتُ التسجيل** — ما يُرسَل من `/register-mosque` في الموقع العام (زرّ «سجّل مسجدك»)، خلف `institutes.manage`
(المشرفُ الأعلى والمبرمج: من يُنشئ المعاهد، فالطلبُ يسبق المعهد):

```jsonc
// GET /admin/registrations?status=pending        (status اختياري: pending · contacted · accepted · declined)
{ "data": [ {
  "id": 7, "mosque_name": "مسجد النور", "manager_name": "أحمد الخطيب",
  "whatsapp": "0933 123 456", "whatsapp_url": "https://wa.me/963933123456",
  "governorate": "rif_dimashq", "governorate_label": "ريف دمشق", "area": "دوما",
  "audience": "male", "audience_label": "ذكور", "notes": null,
  "status": "pending", "status_label": "جديد",
  "reviewer": null, "reviewed_at": null, "created_at": "2026-10-26T18:20:00+03:00"
} ] }

// PUT /admin/registrations/{id}   {"status": "contacted"}   ⇒ 200 بالصفّ نفسه، و"reviewer" من قيّدها
// DELETE /admin/registrations/{id}                           ⇒ 204
```

والعودةُ إلى `pending` تمحو المراجِعَ ووقتَه (`SetRegistrationStatus`، والفعلُ نفسُه في شاشة اللوحة). والمحافظةُ إحدى
المحافظات السورية الأربعَ عشرة (`App\Enums\SyrianGovernorate`)، والتسمياتُ العربية تأتي من الخادم فلا تُنسخ إلى Dart.

**نسخُ قاعدة الخادم** — للمبرمج وحده (`system.debug`)، وحلّ في برنامج الإدارة محلَّ النسخ المحلّي لملفّ drift:

```jsonc
// GET /admin/backups
{ "data": [ { "name": "mousqe-2026-10-26_020000.zip", "bytes": 1843200, "created_at": "2026-10-26T02:00:00+03:00" } ],
  "driver": "mysql" }

// POST /admin/backups   ⇒ 201
{ "data": { "name": "mousqe-2026-10-26_181500.zip", "bytes": 1843311, "created_at": "…" } }
// تعذّر التفريغ ⇒ 500 {"message": "تعذّر تصدير النسخة: …"} ولا يبقى أرشيفٌ نصفُ مكتوب

// GET /admin/backups/mousqe-2026-10-26_181500.zip   ⇒ 200 application/zip
```

الأرشيفُ هو نفسُه الذي يكتبه `mousqe:backup` كلَّ ليلة (`App\Actions\CreateBackup`): تفريغُ القاعدة ورفوعاتُ المعاهد،
في `config('backup.path')` فيُقلَّم معها. **والكتابةُ والتنزيلُ طلبان** لا طلبٌ واحد: لا يُحمل ملفٌّ كبير في ردٍّ قد ينقطع
قبل أن يُعرف اسمُه. والاسمُ يُقبل بنمطٍ صارم (`mousqe-YYYY-MM-DD_HHMMSS.zip`)، وما سواه 404.

والفعلُ واحد للثلاثة: `App\Actions\ReplaceStoredImage`، والمتحكّمُ `Admin\MediaController`.

### 3.11 سجلُّ التسميع ✅ beta.7

`GET /student/me/recitations` و`GET /guardian/children/{uuid}/recitations` (`RecitationLogQuery`):
آخرُ 50 تسميعاً، الأحدثُ أولاً، تحت شريط الأجزاء في «حفظي» ولسان «الحفظ» بدل نسبةٍ لكل جزء.

```jsonc
{ "data": [ {
  "uuid": "…", "date": "2026-10-12",
  "category": "quran", "category_label": "القرآن",
  "type": "hifz", "type_label": "حفظ",
  "grade": "excellent", "grade_label": "ممتاز",
  "from_surah_name": "الملك", "from_ayah": 1, "to_surah_name": "الملك", "to_ayah": 15,
  "lines": 12, "points": 5, "notes": null
} ] }
```

🔄 2026-10-23: تسميعُ الحديث والمتون (`category`: `hadith`/`mutun`) بلا سورة — فيحمل `from_surah_name`
و`to_surah_name` **اسمَ البند** و`from_ayah`/`to_ayah` رقمَي الحديث أو البيت، و`type_label` اسمَ القسم.
فيقرؤه تطبيقٌ لم يُحدَّث «الأربعون النبوية (1) 5 – 9» لا «—».

وابنٌ لا يتبع وليَّ الأمر ⇐ 404 كسائر نقاطه.

### 3.12 سجلُّ السبر ✅ 2026-10-26

يكتبه الأستاذُ بـ`POST /teacher/exams`، ويُقرأ من كل سطح بعقدٍ واحد (`App\Queries\JuzExamQuery`):
`GET /teacher/exams` (طلابُ حلقاته)، و`GET /student/me/exams` و`GET /guardian/children/{uuid}/exams`
(تحت سجلّ التسميع في «حفظي» ولسان «الحفظ»)، و`GET /admin/exams` (برنامجُ الإدارة). وفي اللوحة صفحةُ
«الاختبارات» (`/exams`، `progress.manage`) وقسمٌ في ملفّ الطالب. السجلُّ لا يُزامَن، والتطبيقاتُ تحفظ آخرَ
ما قرأته لقطةً تُعرض بلا اتصال.

```jsonc
{ "data": [ {
  "uuid": "…", "student_uuid": "…", "student_name": "…",
  "juz": 30, "score": 92, "passed": true, "examined_on": "2026-10-20",
  "notes": null, "teacher_name": "…", "circle_name": "…"
} ], "pass_mark": 80 }
```

`passed` بعلامة نجاح المعهد **الحالية** (`SabrSettings`). والأحدثُ أولاً: 200 لطالبٍ بعينه، و50 لأحدث ما سُبر.
و`teacher_name` اسمُ الأستاذ، أو اسمُ حساب من سبر من الإدارة بلا سجلّ أستاذ.

**الكتابة:** `POST /teacher/exams` لطلاب حلقات الأستاذ، و`POST /admin/exams` لأيّ طالبٍ في المعهد (مديرُ
المعهد والمشرف)، وفي اللوحة زرُّ «اختبار جديد» في صفحة «الاختبارات» وفي ملفّ الطالب — كلُّها `RecordJuzExam`،
بجسم `{student_uuid, juz, score, examined_on?, notes?}`، ويعود الصفُّ بالعقد أعلاه (201).

**النقاط:** آخرُ سبرٍ لكل جزء يكتب نقاطَه في صفّ إنجاز الجزء (`student_curriculum_progress.points`) فتُجمع مع
نقاط القرآن: `points.quran_exam_per_juz` (افتراضيّها 20، في «بيانات المعهد») × العلامة ÷ 100، ولا شيء لمن لم ينجح.
فإعادةُ سبر الجزء تستبدل نقاطَه لا تضيف إليها، وتغييرُ الإعداد لا يمسّ ما سُبر قبله.

---

### 3.13 إضافاتُ 1.1.0 — برنامجُ الإدارة بمستوى اللوحة

**التقريرُ المخصّص `GET /admin/reports`** — المحرّكُ نفسُه الذي تطبع به اللوحة (`pages::reports.custom`):

| المعيار | القيم | الافتراضي |
|---|---|---|
| `entity` | `students` · `circles` | `students` |
| `type` | `attendance` · `points` · `manners` · `recitation` | `attendance` |
| `range` | `week` · `month` · `course` · `custom` (ومعه `from` و`to` إلزاماً) | `week` |
| `sort` | `desc` · `asc` | `desc` |
| `group` | `institute` · `circle` (الحلقاتُ صفوفٌ فتُجمع بالمعهد وحده) | `institute` |
| `shift_uuid` · `course_circle_uuid` | مرشّحان اختياريان من الدورة الجارية | — |

```json
{"data": {
  "entity": "students", "type": "points", "sort": "desc", "group": "circle",
  "from": "2026-09-01", "to": "2026-12-31", "range": "course", "course": "دورة 2026",
  "columns": [{"key": "quran", "label": "القرآن"}, "…", {"key": "total", "label": "المجموع"}],
  "sort_key": "total",
  "groups": [{"title": "حلقة أبي بن كعب", "shift": "الدوام الصباحي",
              "rows": [{"name": "…", "circle": "…", "shift": "…", "values": {"quran": 35.45, "total": 396.6}}]}]
}}
```

وأعمدةُ كل نوع: الحضور `present · late · excused · absent · rate(%)`، والنقاط `quran · hadith · mutun · attendance ·
manual · total`، والأدب `positive · negative · net`، والتسميع `records · excellent · very_good · good · lines`. وآخرُ
عمودٍ هو عمودُ الترتيب. والطلابُ طلابُ الدورة الجارية النشطون، كلٌّ في حلقته اليوم.

**الإحصائيات `GET /admin/stats`** — `entity` (`circles` · `students`) و`metric` (`attendance` · `recitation` · `points` ·
`manners`) و`range` و`sort`، ويعود `{from, to, unit, rows: [{name, value}], breakdown: {present, absent, late, excused},
trend: [{date, rate, sessions}]}` — والترتيبُ كاملاً لا رأسَه وذيلَه.

**بياناتُ المعهد `GET /admin/institute`** — بشكل `institute` في `/bootstrap` ومعه `short_name` و`address` و`sabr`:
النقاطُ وعلامةُ السبر ومهلةُ التأخير إعداداتٌ حسّاسة يحرّرها البرنامج متّصلاً على آخر ما حُفظ، ثم يحفظ النموذجَ كلَّه
بـ`PUT` ويعيد قراءة اللقطة.

**الأستاذ `GET /admin/teachers/{uuid}`** — `display_name · phone · national_id · birth_date · specialization · qualification ·
address · hired_on · notes · photo_path · status · can_* · custom_fields{uuid: value}`. و`custom_fields` في `POST`/`PUT`
بالشكل نفسه: واصفاتُ الأستاذ في معهده وحدها تُكتب، والقيمةُ الفارغة تمحو المحفوظة.

**الحلقة `POST`/`PUT /admin/circles`** — الهويّةُ والتشغيلُ في معاملةٍ واحدة (`SaveCircleWithRun`): بلا `shift_uuid` تُحفظ
الحلقةُ دون أن تعمل في الدورة الجارية. والطاقةُ **تنبيهٌ لا قيد**: يُقبل التسجيلُ والنقلُ فوقها، ويعود
`capacity_notice` نصّاً إن تجاوزها المسجَّلون. و`circle_levels` في `/bootstrap` قائمةُ المستويات.

**الإعلانات** — `image_path` في حمولة الإدارة وفي ما يقرؤه الطالب ووليّ الأمر والأستاذ، مسارٌ يحلّه العميلُ إلى رابط.

**النقل (إصلاح)** — `TransferStudent` يغلق التسجيلَ القديم في اليوم السابق للنقل (`left_on = date − 1`)، فلا يكون الطالبُ في
حلقتين يوماً واحداً؛ ويسحب صفوفَه من جلسات الحلقة القديمة غير المقفلة من يوم النقل، و`attendance.take` يتجاهل طالباً
ليس في الحلقة بتاريخ الجلسة.

**أساتذةُ الحلقة** (`circles.manage`) — `POST /admin/course-circles/{uuid}/teachers` بـ`{teacher_uuid, role}` (`role`:
`primary` · `assistant`) يُسند أستاذاً أو يبدّل دورَه، و`DELETE /admin/course-circles/{uuid}/teachers/{teacherUuid}` يُنهي
إسنادَه (`AssignCircleTeacher`). وهما ما تفعله صفحةُ الحلقة في اللوحة.

**واصفاتُ الحلقة** — `custom_fields{uuid: value}` في `POST`/`PUT /admin/circles` وفي حمولتها، كما في الأستاذ. وكلُّ قيمةٍ
تُردّ إلى نوع واصفتها (`SyncCustomFieldValues::normalize`): `bool` منطقيّ، و`multi_select` قائمةٌ (والنصُّ يُقسم على «،»
و«,» والسطر)، والفارغةُ تُمحى.

**المستخدمون — مصفوفةُ الإدارة** (`App\Support\AccountAdministration`، في اللوحة والبرنامج معاً):

| من يشاهد | يرى | يدير (إضافة · تعديل · حذف) |
|---|---|---|
| المشرف | المشرفين والمدراء في معهده | لا شيء (`users.view` وحدها) |
| مدير المعهد | المشرفين والمدراء في معهده | المشرفين في معهده |
| مشرف المعاهد | الكلَّ إلا المبرمج، في معاهده | المدراءَ والمشرفين في معاهده — إن كان `manages_institutes` |
| المبرمج | الكلّ | الكلّ، إلا الحسابَ الأساسي (`nuzuln.primary_developer`، افتراضاً `dev1000`) فلا يُحذف |

- `GET /admin/users` و`/admin/users/roles` خلف `users.view|users.manage`، وكلُّ صفٍّ يحمل `can_manage · can_delete ·
  is_primary · manages_institutes`، والأدوارُ `can_manage · grants_institute_management`.
- `DELETE /admin/users/{id}` (`DeleteUser`) لمن يديره المشاهد.
- `manages_institutes` (عمودٌ على `users`، افتراضاً `true`) يحرّره المبرمج وحده في `PUT /admin/users/{id}`: إن كان
  `false` صار مشرفُ المعاهد مشاهداً فقط في معاهده (`AppServiceProvider::configureRegionViewers`).

**بياناتُ الدخول** — `meta.pending` في `GET /admin/credentials` عددُ من لا كلمة له، و`POST /admin/credentials/issue-missing`
(`IssueMissingPasswords`) يولّد لهم كلماتٍ ويعيد عددهم. والزرُّ لا يظهر في الطرفين إلا و`pending > 0`.
🔄 2026-11-30 — الطلبُ يُصدر دفعةً لا تتجاوز 100 (`IssueMissingPasswords::BATCH`، فكلُّ كلمةٍ تجزئةُ bcrypt كاملة ومعهدٌ كبير
كان يتجاوز مهلة الطلب)، ويعيد `{issued, pending}`: و`pending > 0` يعني ضغطةً أخرى.

**الأرقامُ العامة** — `PublicStats` (رئيسيّةُ nuzuln.com) لا يعدّ المعهدَ التجريبي (`TrialInstituteSeeder`) بشيء.

### 3.15 نقاطُ التوحيد مع اللوحة ✅ 1.8.0

ما كان في اللوحة وحدها. كلُّها تقرأ من استعلامات اللوحة نفسِها، وفحصُها في `PanelParityApiTest`.

**الحساب** (كلُّ الأدوار):

| النقطة | ما تفعل |
|---|---|
| `PUT /auth/account` | `first_name · last_name · email`، والبريدُ اختياريٌّ لمن له اسمُ مستخدم. تعيد شكلَ `GET /auth/me` |
| `DELETE /auth/account` | `password` إلزاماً، و422 إن أخطأت، و5 محاولاتٍ كلَّ 15 دقيقة. تحذف الحسابَ وتوكناتِه ويبقى سجلُّ صاحبه في المعهد. 204 |

والحسابُ التجريبيُّ المحميّ يُرفض فيهما بـ403.

**الإدارة** — `/admin/*`:

| النقطة | الصلاحية |
|---|---|
| `DELETE /students/{uuid}` | كحفظ الطالب |
| `POST /courses/{uuid}/clone` · `DELETE /shifts/{uuid}` | كبنية الدورة. والدوامُ الذي له حلقاتٌ لا يُحذف |
| `GET /credentials/export` | `credentials.export` · ملفُّ CSV |
| `GET /teacher-attendance` · `GET /teacher-attendance/{uuid}` | `attendance.amend` |
| `GET /institutes-overview` | `institutes.overview` · معاهدُ المشاهد وحدها |
| `GET /contact-messages` · `PUT` و`DELETE /contact-messages/{id}` | `institutes.manage` |
| `GET /system/devices` · `GET /system/change-log` · `GET /system/app-releases` · `PUT /system/app-releases/{uuid}` | `system.debug` |

**الأوسمة**: كلُّ وسامٍ ممنوحٍ يحمل `revocable`، أي هل يحقّ للمشاهد سحبُه (`RevokeStudentBadge::allows`). والأستاذُ لا
يرى في السجل إلا طلابَ حلقاته، ولا يسحب إلا ما منحه هو.

## 4. قواعد النطاق — `App\Support\ApiScope`

النطاق يُحسم **من الحساب لا من الطلب**؛ لا معامل `institute_id` في أي مسار ولا في أي جسم:

```php
// 🔄 م.6.1 — الترتيب الكامل
institute() = ترويسة X-Institute إن وصلت  ⇒ يُتحقَّق أنها من معاهد الحساب، وإلا AuthorizationException ⇒ 403
           ?? user->teacher?->institute_id
           ?? user->guardian?->institute_id
           ?? user->student?->institute_id
           ?? أوّلُ معهدٍ أُسند فيه للمستخدم دور      // ← الجديد: مدير المعهد والمشرف
           ?? أوّلُ معهدٍ فعّال — لحاملِ الدور العابر وحده (مبرمج/مشرف أعلى)
           ?? RuntimeException  ⇒ 422
```

**ما تغيّر في م.6.1 ولماذا:** كان الحسم من السجلّات الثلاثة وحدها، وحسابُ مدير المعهد والمشرف
يُنشئه `InviteUser` **بلا أيٍّ منها عمداً** ⇒ 422 على كل نقطة. عملياً: لم يكن يدخل الـ API مشرفٌ
إلا إن كان **أيضاً** أستاذاً مسجَّلاً — وهو الحاجب الأول أمام الديسكتوب
([CLIENTS.md §5 البند 2](CLIENTS.md)). فصار **إسنادُ الدور داخل معهد** طريقاً ثانياً إلى النطاق،
وهو نفسُ ما تقرؤه اللوحةُ منذ م.4.6 (`User::instituteIds()` يقرؤه السطحان معاً الآن).

**وما لم يتغيّر: لا تخمين.** حسابٌ بلا سجلٍّ ولا دورٍ في أي معهد يبقى 422 كما كان. والسقوطُ إلى
«أوّل معهد فعّال» مقصورٌ على حامل الدور العابر — وهو يرى المعاهد كلَّها أصلاً ويملك مبدّلاً.

**ترويسة `X-Institute`** ✅ م.6.1 (`App\Support\ApiScope::HEADER`) تحمل `uuid` المعهد الذي يعمل
فيه الجهاز الآن. وهي **تضيّق ما يملكه صاحبُ الحساب ولا توسّعه**: معهدٌ لا يعمل فيه ⇒ **403** صريحة
لا تجاهلٌ صامت — ولو سقط الطلب إلى معهده الأصلي بلا خبر لكتب مديرُ المعهد بياناتٍ وهو يظنّها في
معهدٍ آخر. وهي نظير الجلسة على اللوحة: ما تثبّته `PanelScope` في الجلسة تحمله هنا كلُّ طلب.

🔄 **وفي جانب العميل (م.6.3):** `ApiClient` يقرأ المعهدَ العامل من **دالّة** عند كل طلب لا من نصٍّ
يُثبَّت عند البناء، فيغيّر المبدّلُ وجهةَ الطلبات التالية بلا إعادةِ بناءٍ للعميل ومعترضاته.
والترويسةُ **تُحذف إن غاب المعهد ولا تُرسَل فارغة** — الفارغةُ تعني «معهدٌ لم يُعثر عليه» ⇒ 403،
بينما غيابُها يعني «معهدي الأصلي» وهو المقصود. وتبديلُ المعهد على الجهاز يمسح مخزنَه ويصفّر مؤشّرَ
سحبه ([SYNC-PROTOCOL.md §8](SYNC-PROTOCOL.md) البند 11).

ثم يضبط مفتاح فريق spatie (`setPermissionsTeamId`) — **وبدون هذه الخطوة يفشل كل فحص `permission:`
لاحق**، ولذلك `SetApiInstituteScope` يسبق كل شيء في المجموعة.

| الدور | ما يراه فعلياً | آلية الحصر |
|---|---|---|
| `teacher` | حلقاته المسنَدة في الدورة الجارية وحدها | `whereHas('teachers', …teacher->id)` في `TeacherCircleQuery` |
| `guardian` | أبناؤه وحدهم | `guardian->students()->where('students.uuid', …)` — لا استعلام مفتوح على `students` |
| `student` | نفسه وحده | `user->student` مباشرةً؛ لا معرّف في أي مسار |
| `supervisor` · `admin` ✅ م.6.1 | معهدَه كاملاً | إسنادُ الدور في `model_has_roles.institute_id` |
| `region_supervisor` 🔄 2026-10-15 | معاهدَه المسندة، واحداً في كل طلب | إسنادٌ في كل معهد، والترويسة تختار بينها |
| `super_admin` · `developer` ✅ م.6.1 | المعاهد كلَّها، واحداً في كل طلب | الترويسة، وإلا أوّلُ معهدٍ فعّال |
| **الجميع** | **معهدهم كاملاً في `sync/pull`** | `scope_key = "institute:{uuid}"` — أوسع من النطاق أعلاه عمداً، انظر [SYNC-PROTOCOL.md §4](SYNC-PROTOCOL.md) |

**لماذا يُرفض توكن بلا معهد صراحةً بدل السقوط لأوّل معهد؟** نظير `ApiScope` على اللوحة هو
`PanelScope`، وهو يسقط إلى «أوّل معهد فعّال» للأدوار العابرة فقط — لأن المستخدم أمام الشاشة يرى
المعهد في الشريط ويصحّحه بالمبدّل. على الـ API لا شاشة ولا مبدّل: التخمين يعني كتابة تفقّد كامل في
معهد خطأ بلا أن يلاحظ أحد. سُجّل هذا قراراً في [PLAN.md §14](PLAN.md) (2026-09-01).

---

## 5. رموز الأخطاء

| الرمز | الحالة | الجسم | المصدر |
|---|---|---|---|
| `401` | بلا توكن أو توكن مُبطَل | `{"message":"Unauthenticated."}` | `auth:sanctum` |
| `403` | **الحساب مقفل** (`is_active = false`) — ويُحذف التوكن الحالي فوراً | `{"message":"هذا الحساب مقفل."}` | `EnsureUserIsActive` 🔄 م.4.7 |
| `403` | الدور أو الصلاحية غير متوفّرة (`role:teacher`، `permission:sync.push`…) | رسالة spatie | `RoleMiddleware`/`PermissionMiddleware` |
| `404` | الحساب من نوع آخر (`/teacher/*` بحساب ولي أمر)، أو صفٌّ خارج ملكية المستخدم | `{"message":"هذا الحساب ليس حساب أستاذ."}` أو رسالة `firstOrFail` | المتحكّمات |
| `403` | **معهدٌ مطلوب في `X-Institute` لا يعمل فيه الحساب** ✅ م.6.1 | `{"message":"لا يعمل هذا الحساب في المعهد المطلوب."}` | `ApiScope` |
| `422` | **توكن بلا معهد مرتبط** | `{"message":"لا يملك هذا المستخدم معهداً مرتبطاً."}` | `SetApiInstituteScope` |
| `422` | فشل تحقّق، **وكذلك كلمة مرور خاطئة وحسابٌ مقفل عند الدخول** | `{"message":…,"errors":{"username":["بيانات الدخول غير صحيحة."]}}` | `validate()` / `ValidationException` |
| `422` | **رفضُ فعلٍ إداري بالرتبة أو بالهرم** ✅ م.6.2 — «لا تملك إسناد دور…» · «لا تملك تبديل كلمة مرور هذا الحساب» | `{"message":"…"}` | `AssignUserRole` · `ChangeUserPassword` · `ToggleUserActivation` عبر `/admin/*` |
| ~~`500`~~ | ~~نوع عملية غير معروف في `sync/push`~~ | 🔄 **م.6.1: لم يعد 500.** العملية المرفوضة تعود في `failed[]` ب200 ولا تُسقط الدفعة معها (§6) | `SyncPush` |

**لا يوجد `409` في هذا النظام.** تعارض المزامنة **لا يُعاد للعميل خطأً**: الخادم يحسمه بنفسه، ويردّ
`200` مع العملية ضمن `applied`، ويحفظ المرفوض في `sync_conflicts` — [SYNC-PROTOCOL.md §5](SYNC-PROTOCOL.md).

---

### 3.14 الدروسُ الجماعية ✅ م.12.1

| النقطة | الصلاحية | ما تعيده |
|---|---|---|
| `GET /admin/lessons` | `lessons.manage` | `settings.points`، والتصنيفاتُ بعدد دروسها، والدروس |
| `PUT /admin/lessons/settings` | `lessons.manage` | `{points: {present, late, excused, absent}}` |
| `POST\|PUT\|DELETE /admin/lessons/categories[/{uuid}]` | `lessons.manage` | التصنيف. حذفُه يترك دروسَه بلا تصنيف |
| `POST\|PUT\|DELETE /admin/lessons[/{uuid}]` | `lessons.manage` | الدرس: `title` · `category_uuid` · `presenter_name` · `presenter_teacher_uuid` · `location` · `description` · `audience` · `circle_uuids` · `schedule` · `starts_on` · `ends_on` · `weekdays` · `start_time` · `end_time` · `points` · `is_active` |
| `GET /student/me/lessons` | دورُ الطالب | `{summary, points, records[]}`، و404 إن أطفأ المعهدُ الميزة |
| `GET /guardian/children/{student}/lessons` | دورُ وليّ الأمر | كالسابق لابنه |
| `GET /sync/snapshot?table=` 🆕 1.5.0 | `sync.pull` | صورةُ جدولٍ من جداول الكشف (`SyncSnapshot::TABLES`) — `{table, server_seq, rows[]}` |

و`/bootstrap` يحمل `institute.lessons` = `{enabled, points}`.

**عملياتُ الطابور** (§6): `lesson.session.open` (`uuid` · `lesson_uuid` · `session_date`)، و`lesson.attendance.take`
(`session_uuid` · `lesson_uuid` · `session_date` · `attendances[]`: `student_uuid` · `status` · `late_minutes`؟ · `method` ·
`recorded_at`)، و`lesson.session.complete` و`lesson.session.lock` (`session_uuid` · `lesson_uuid` · `session_date`). الموعدُ
يُصل بمعرّفه أو بمفتاحه الطبيعي، ويُفتح إن لم يوجد.

## 6. أنواع عمليات `sync/push`

الغلاف واحد لكل الأنواع (`op_uuid` + `type` مطلوبان، والباقي حسب النوع)، ودورة الدفع وقواعد
التكرار في [SYNC-PROTOCOL.md §3](SYNC-PROTOCOL.md)، والفعل الذي يستدعيه كل نوع في
[ARCHITECTURE.md §3](ARCHITECTURE.md). ما يخصّ **الشكل على السلك**:

| `type` | الحقول | ملاحظات |
|---|---|---|
| `attendance.session.open` | `course_circle_uuid` · `session_date?` · `uuid?` ✅ م.5.3 | الحلقة تُتحقَّق ضمن معهد المستخدم. `uuid` معرّفٌ يولّده العميل ويُستعمل **عند الإنشاء وحده** (انظر أسفل الجدول) |
| `attendance.take` | `session_uuid?` · `course_circle_uuid?` + `session_date?` ✅ م.5.3 · `attendances[]{student_uuid, status, late_minutes?, note?, recorded_at?}` · `amend?` | `recorded_at` **هو مفتاح حسم التعارض** — أرسله دائماً بزمن الجهاز وقت التسجيل، لا وقت الدفع. و`late_minutes` **اتركه فارغاً** ليحسبه الخادم (انظر أسفل الجدول) |
| `attendance.teacher.take` | `session_uuid?` · `course_circle_uuid?` + `session_date?` ✅ م.5.3 · `teacher_attendances[]{teacher_uuid, status, late_minutes?, note?}` | بلا `recorded_at` ⇒ بلا حسم تعارض. 🔄 **م.6.4: يتطلّب `teachers.view`** — كان بلا حارسٍ في `SyncPush::assertPermitted`، والمسار يشترط `sync.push` وحدها والأستاذُ يملكها ليتفقّد؛ فمن يتفقّد الأساتذة يجب أن **يراهم أوّلاً** |
| `attendance.session.complete` | `session_uuid?` · `course_circle_uuid?` + `session_date?` ✅ م.5.3 | **إكمالٌ لا قفل** ⇐ `CompleteAttendanceSession` — يفعله الأستاذُ كلّ يوم فلا حارس له، وتُعاد الجلسةُ منه بـ`attendance.take` مع `amend` |
| `attendance.session.lock` ✅ م.6.4 | `session_uuid?` · `course_circle_uuid?` + `session_date?` | **القفلُ النهائي** ⇐ `LockAttendanceSession` — بعده لا تعديل ولا إعادةُ فتح. يتطلّب `attendance.lock`، **ولا يقع إلا على مكتملة**: فليُصفّ `attendance.session.complete` قبله في نفس الدفعة إن كانت مسوّدةً، وإلا عاد معزولاً بـ«لا تُقفل إلا الجلسة المكتملة» |
| `excuse.submit` | `student_uuid` · `from_date` · `to_date` · `reason` · `attachment_path?` | نظير `POST /guardian/excuses` لعميل يملك `sync.push` |
| `recitation.save` | `session_uuid?` · `course_circle_uuid?` + `session_date?` ✅ م.5.3 · `student_uuid` · `recitation{uuid?, from_surah, from_ayah, to_surah, to_ayah, grade?, juz?, type?, curriculum_item_id?, notes?}` · `recorded_at?` — **أو للحديث والمتون** 🔄 2026-10-23: `recitation{uuid?, curriculum_item_uuid, from_ayah, to_ayah, grade?, notes?}` بلا سورتين | `grade`: `excellent`/`very_good`/`good` · `type`: `hifz`/`murajaa`/`tilawah`. الأسطر والنقاط تُحسب على الخادم وتُجمَّد. `uuid` معرّفٌ يولّده العميل: معرّفٌ جديد ⇒ تسجيل، ومعرّفٌ قائم ⇒ **تصحيحٌ في مكانه** ✅ م.5.4 (انظر أسفل الجدول). وفي الحديث والمتون `from_ayah`/`to_ayah` رقما الحديث أو البيت داخل البند، والنوعُ حفظٌ دائماً، والنقاطُ للجديد × `hadith_per_item` أو `mutun_per_bayt` × معامل التقدير (`CurriculumRecitation`) |
| `recitation.delete` | `recitation_uuid` | تسميعٌ لا وجود له ⇒ نجاحٌ صامت لا 404 ✅ م.5.4 |
| `points.award` | `uuid?` ✅ م.5.4 · `student_uuid` · `points` · `reason` · `note?` · `awarded_on?` · `session_uuid?` · `course_circle_uuid?` + `session_date?` ✅ م.5.3 · `award_circle_uuid?` 🔄 1.2.2 | `reason`: `behavior`/`participation`/`competition`/`reward`/`excellence`/`volunteering`/`other`. و`uuid` كنظيره في `recitation.save`. 🔄 1.2.2: `points` موجبةً أو سالبة من `1·2·5·10·15·25`، وللأستاذ حدٌّ يوميّ (انظر تحت الجدول)، و`award_circle_uuid` حلقةُ منحةٍ بلا جلسة |
| `points.delete` ✅ م.5.4 | `point_uuid` | منحةٌ لا وجود لها ⇒ نجاحٌ صامت لا 404 |
| `badge.award` ✅ م.10.4 | `uuid?` · `student_uuid` · `badge_uuid` · `note?` · `awarded_on?` | ⇐ `AwardStudentBadge` — الشاراتُ **اليدوية** وحدها. الأستاذُ لطلاب حلقاته الفعّالة وبما فيه `teacher_can_award`، والمشرفُ لأيّ طالب. و`uuid` يولّده العميل فيكتب الوسامَ محلياً بالمعرّف نفسِه. الوسامُ نفسُه للطالب نفسِه في اليوم نفسِه يُرفض |
| `badge.revoke` ✅ م.10.4 | `award_uuid` | ⇐ `RevokeStudentBadge` — وسامٌ لا وجود له ⇒ نجاحٌ صامت كـ`points.delete` |
| `excuse.review` ✅ م.6.2 | `excuse_uuid` · `decision` · `note?` | `decision`: `approved`/`rejected` — وقبولُ الإذن يحوّل غيابَ الجلسات **غيرِ المقفلة** إلى «غائب بعذر» (`ReviewAbsenceExcuse`). يتطلّب `excuses.review` |
| `student.save` ✅ م.6.2 | `uuid?` · `student{…}` · `guardians{father,mother}` (كلٌّ منهما `{first_name, family_name, occupation?, phone?}` 🔄 2026-10-14؛ و`full_name` وحده من نسخةٍ أقدم يُقسم على أول فراغ) · `trait_uuids[]?` · `memorized_item_uuids[]?` · `custom_fields{}?` · `course_circle_uuid?` | استمارةُ التسجيل كاملةً ⇐ `SaveStudentRegistration`. و`uuid` كنظيره في `recitation.save`: معرّفٌ قائم ⇒ تحريرٌ في مكانه. **والمراجعُ كلُّها بالـ`uuid`** (انظر أسفل الجدول). يتطلّب `students.manage` |
| `enrollment.save` ✅ م.6.2 | `student_uuid` · `course_circle_uuid` · `enrolled_on?` | ⇐ `EnrollStudent` — تسجيلٌ واحد لكل دورة، والطاقةُ الاستيعابية تُحترم. يتطلّب `enrollments.manage` |
| `student.transfer` ✅ م.6.2 | `student_uuid` · `to_course_circle_uuid` · `reason?` · `transferred_on?` | ⇐ `TransferStudent` — التسجيلُ القديم يُغلق «منقولاً» ولا يُحذف. يتطلّب `transfers.manage` |

```jsonc
// POST /sync/push  ⇒  200
{ "applied": ["op-uuid-1", "op-uuid-2"],
  "skipped": ["op-uuid-0"],
  "failed":  [ { "op_uuid": "op-uuid-3",                     // ✅ م.6.1
                 "message": "صفٌّ تقصده العملية غير موجود في هذا المعهد." } ] }
```

`skipped` = عمليات سبق تطبيقها بنفس `op_uuid` (إعادة إرسال بعد انقطاع).

🔄 **`failed` أُضيفت في م.6.1، والعمليةُ المرفوضة لم تعد تُسقط الدفعة معها.** كانت الدفعة كتلةً
واحدة: عمليةٌ ترفع استثناءً — نوعٌ مجهول، أو صفٌّ من معهدٍ آخر، أو جلسةٌ لا وجود لها — تُنهي الطلب
كلَّه، فيبقى كلُّ ما خلفها معلّقاً في الجهاز **إلى الأبد** لأن الأولى لن تنجح أبداً. صارت كلُّ
عملية في معاملتها، والمرفوضةُ تُردّ هنا برسالتها ويمضي الباقي.

**وما على العميل فعلُه بها:** يحذف ما في `applied` و`skipped` وحدهما — كما كان — و**يعزل** ما في
`failed` بلا حذفٍ ولا إعادةِ إرسالٍ آلية، ويعرضه لصاحب الجهاز
([SYNC-PROTOCOL.md §3](SYNC-PROTOCOL.md)). فعميلٌ قديم لا يعرف الحقل يبقى سليماً: يُعيد إرسالها في
دورته التالية كما كان يفعل، دون أن تحجب ما بعدها.

### لكل نوعٍ صلاحيتُه ✅ م.6.2

كان الطابور **مفتوحاً لكل حاملِ `sync.push`**: الحارسُ على المسار واحد، والأستاذُ يملك الصلاحية
ليتفقّد — فكان يملك بها، نظرياً، أن يصفّ تسجيلَ طالبٍ لو عرف اسم النوع. وحراسةُ اللوحة على الشاشات
لا تُغني: الطلب يصل الخادمَ كيفما بُنيت الواجهة (نفسُ حجّة `AssignUserRole`). فصار لكل نوعٍ
صلاحيتُه في `SyncPush::assertPermitted`:

| النوع | الصلاحية |
|---|---|
| `attendance.take` **بـ`amend: true`** | `attendance.amend` — التصحيحُ الرجعي فعلٌ مقصود، وهو ما يميّز الديسكتوب من تطبيق الأستاذ ([APPS-FEATURES.md §4.2](APPS-FEATURES.md)) |
| `student.save` · `enrollment.save` · `student.transfer` · `excuse.review` | `students.manage` · `enrollments.manage` · `transfers.manage` · `excuses.review` |
| `recitation.save` · `recitation.delete` **لبند حديثٍ أو متن** 🔄 2026-10-23 | `recitations.hadith` أو `recitations.mutun` — يحرسها `SaveRecitation`/`DeleteRecitation` نفساهما فتسري على اللوحة أيضاً. يملكها المشرفُ فما فوق بدوره، والأستاذُ بإذنٍ من بطاقته (`Teacher::PERMISSIONS`) |
| `badge.award` · `badge.revoke` ✅ م.10.4 | `badges.award` — وحدودُ الأستاذ (حلقاتُه، والشاراتُ المأذونة) في `AwardStudentBadge` نفسِه |
| `lesson.session.open` · `lesson.attendance.take` · `lesson.session.complete` ✅ م.12.1 | `lessons.attendance` — **ولا تتقيّد بحلقات الأستاذ**: المأذونُ له يسجّل لأي طالبٍ في معهده |
| `lesson.session.lock` ✅ م.12.1 | `lessons.manage` |
| ما عداها | كما كان: `sync.push` على المسار وحدها |

### 🔄 1.3.0 — الأستاذُ يكتب في حلقاته وحدها

`SyncPush::assertWithinTeacherCircles`: حاملُ دور الأستاذ **بلا `students.manage`** (المشرفُ ومن فوقه يكتبون في أي
حلقة، ولو كانوا أساتذةً أيضاً) لا يكتب إلا في حلقاته القائمة (`course_circle_teacher.left_on` فارغ):

| النوع | يُرفض حين |
|---|---|
| `attendance.session.open` · `attendance.take` · `attendance.session.complete` | الحلقةُ (أو حلقةُ الجلسة) ليست من حلقاته |
| `recitation.save` | الجلسةُ ليست في حلقاته، أو الطالبُ ليس فيها |
| `points.award` · `excuse.submit` | الطالبُ ليس مسجَّلاً في حلقةٍ من حلقاته |
| `recitation.delete` | التسميعُ لطالبٍ ليس في حلقاته |
| `points.delete` | **المنحةُ ليست منه** (`awarded_by`) — لا يحذف ما منحه المشرفُ أو أستاذٌ آخر |

وما لا يُعثر عليه (جلسةٌ أو صفٌّ زال) يُترك لمعالِجه كما كان. والرفضُ في `failed[]` برسالة «هذه الحلقةُ أو هذا
الطالبُ ليس في حلقاتك.» — والأستاذُ البديل يُسنَد إلى الحلقة أوّلاً.

### صلاحياتُ الأستاذ الفردية 🔄 2026-10-23

ثلاثُ صلاحياتٍ لا يمنحها دورُ «أستاذ» كلُّه بل بطاقةُ كلِّ أستاذ (شاشة «الأساتذة» في اللوحة والديسكتوب):

| الصلاحية | عمودُ إذنها في `teachers` | ما تفتحه |
|---|---|---|
| `exams.conduct` | `can_conduct_exams` (افتراضيّها `true`) | `POST /teacher/exams` — سجلُّ السبر يبقى مقروءاً بدونها |
| `recitations.hadith` | `can_recite_hadith` (افتراضيّها `false`) | قسمُ «الحديث» في صفحة التسميع |
| `recitations.mutun` | `can_recite_mutun` (افتراضيّها `false`) | قسمُ «المتون» في صفحة التسميع |
| `lessons.attendance` ✅ م.12.1 | `can_take_lesson_attendance` (افتراضيّها `false`) | تسجيلُ حضور الدروس الجماعية (`lesson.*`) |

يملكها المشرفُ فما فوق بأدوارهم. وللأستاذ تُقرأ من صفّه في `Gate::define` (`AppServiceProvider::configureTeacherPermissions`)
بعد أن يعيد فحصُ spatie `null`، فتظهر في `permissions` من `/bootstrap` كأيّ صلاحية، وبها يبني التطبيقان الشاشة.

**والرفضُ يقع في `failed[]` لا 403 على الدفعة كلِّها**: عمليةٌ واحدة لا يحقّها صاحبُ الجهاز لا
تُسقط تفقُّدَ يومٍ معها.

### `student.save` يشير بالـ`uuid` لا بالمفتاح الأساسي ✅ م.6.2

الصفاتُ وبنودُ المناهج والواصفاتُ المخصّصة تصل الجهازَ في `sync/pull` بمعرّفاتها **العالمية** وحدها
— ولا يعرف أرقامَها الداخلية أصلاً. ولذلك `trait_uuids` و`memorized_item_uuids` و`custom_fields`
(مفتاحُها `uuid` الواصفة) تُحسم على الخادم، **محصورةً بالمعهد**: الصفاتُ العامة (بلا معهد) متاحةٌ
للجميع كما في شاشة الاستمارة، وما لا يُطابق يُترك بلا أن يُسقط العملية.

و`student{}` **قائمةٌ بيضاء** من أعمدة الاستمارة (`SyncPush::STUDENT_ATTRIBUTES`): الحمولةُ تصل من
جهازٍ لا من نموذجٍ مُتحقَّق منه، فما ليس فيها لا يُسنَد. 🔄 1.0.3: و`registration_no` و`registration_date_hijri`
خارجها — يضبطهما الخادم: المعرّفُ رقمُ اسم مستخدم الطالب (`student1042` ⇐ `1042`)، والهجريُّ من `registration_date`
— ونسخةٌ أقدم من التطبيق ترسلهما فيُتركان. و`status` إحدى `active` · `dismissed` · `withdrawn`، والقيمُ السابقة
من نسخةٍ أقدم تُقابَل (`suspended` ⇐ `dismissed`، و`graduated` و`left` ⇐ `withdrawn`)، والمجهولةُ تُسقَط فتبقى
الحالةُ كما هي. و`uuid` يشير إلى طالبٍ **في معهدٍ آخر** ⇒
مرفوضٌ في `failed[]` كما في `recitation.delete` — الحالتان تبدوان «لم يُعثر عليه» وهما نقيضان.

### كيف تُحسَم الجلسة في عمليات الجلسة ✅ م.5.3

كان `session_uuid` **مطلوباً** في الأنواع الخمسة، وهو ما جعل «فتحُ جلسةٍ أوف-لاين» مستحيلاً:
الأستاذُ المنقطع لا يعرف المعرّف الذي سيولّده الخادم، فلا يستطيع أن يُتبع `attendance.session.open`
بـ`attendance.take` في **نفس الطابور**. الحلُّ شقّان:

**1) العميل يولّد `uuid` الجلسة** ويرسله في `attendance.session.open`، فيُستعمل عند الإنشاء وحده
(`OpenAttendanceSession::handle(..., ?string $uuid)`). **جلسةٌ قائمة تحتفظ بمعرّفها** — لو استبدلناه
لَتغيّر معرّفٌ سبق أن بُثَّ لأجهزة أخرى في `sync/pull`.

**2) المفتاح الطبيعي احتياطاً.** لأن الجلسة قد تكون فُتحت قبله — مشرفٌ من اللوحة، أو أستاذٌ ثانٍ
أوف-لاين بمعرّفٍ آخر — فالصفُّ القائم يحمل معرّفاً لا يعرفه هذا الجهاز. لذلك يحسم `SyncPush`
الجلسةَ بهذا الترتيب:

```text
session_uuid موجود وطابق صفّاً في المعهد؟      ⇒ هي
وإلا: course_circle_uuid + session_date طابقا؟  ⇒ هي   (قيد unique في الهجرة)
وإلا:                                            ⇒ 404
```

فليرسل العميلُ **الثلاثة معاً** في كل عملية جلسة أنشأها أوف-لاين. وبلا مفتاحٍ طبيعي يبقى السلوك
القديم كما هو: `session_uuid` وحده، و404 إن لم يُطابق — فالعملاءُ القدامى لا ينكسرون (§7).

🔄 **1.2.2 — حدُّ النقاط يحكم به الخادم.** `/bootstrap` يعيد في `user` الحقلين `id` و`daily_points_limit`
(`null` لمن لا حدَّ عليه: الحدُّ على من دورُه أستاذ ولا يملك `attendance.amend`). ومجموعُ منحه الموجبة في
`awarded_on` الواحد لا يتجاوزه، والخصمُ خارج الحدّ لا يُحسب ولا يُعيد إليه شيئاً، وحذفُ منحةٍ يعيد نقاطها.
فما تجاوزه — أو خرج عن القيم — يعود في `failed[]` برسالته، وتصحيحُ ملاحظةِ منحةٍ قديمة لا يعيد الحكمَ على قيمتها.
ولا يغيّر الأستاذُ قيمةَ منحةِ زميله. و`uuid` لسجلّ طالبٍ آخر يُرفض في `points.award` و`recitation.save` و`badge.award`.

⚠️ `points.award` استثناءٌ في قراءة الفراغ: الجلسة فيه **اختيارية أصلاً**، فلا تُطلَب إلا حين يصل
`session_uuid` أو `course_circle_uuid`؛ وبلا أيّهما تُسجَّل النقاط بلا جلسة كما كانت.

### التصحيح والحذف من عميلٍ أوف-لاين ✅ م.5.4

`recitation.save` و`points.award` كانتا **تسجيلاً فقط**: كل دفعةٍ تُنشئ صفّاً جديداً. فالأستاذ
الذي أخطأ في المدى أو في التقدير لا يملك من جهازه إلا أن يترك الخطأ — لا مفتاحَ أساسياً عنده
يشير به إلى صفٍّ قد لا يكون أُنشئ على الخادم بعد.

الحلّ نفسُ حلّ الجلسة في م.5.3: **العميل يولّد المعرّف**. يرسله في `recitation.save`
(داخل `recitation{}`) وفي `points.award` (في جذر العملية)، فيُحسم الصفّ به:

```text
uuid فارغ؟                    ⇒ تسجيلٌ جديد بمعرّفٍ يولّده الخادم   (سلوك العملاء القدامى)
uuid لا يطابق صفّاً؟           ⇒ تسجيلٌ جديد يحمل معرّف العميل
uuid يطابق صفّاً (ولو محذوفاً)؟ ⇒ تصحيحٌ في مكانه، والمحذوف يُحيا
```

فيصير التصحيح **إعادةَ إرسالٍ بنفس `uuid` وبـ`op_uuid` جديد**، والحذف عمليةً مستقلّة
(`recitation.delete` · `points.delete`). والأسطر والنقاط تُعاد حسابُها في كل تصحيح، والسجلُّ
المصحَّح يُستثنى من خريطة تغطيته كي لا يُحسب مكرّراً لنفسه.

⚠️ الحذف **لا يُرجع 404** حين لا يجد صفّه: العميلُ قد يصفّ الحذف مرّتين أو يحذف ما حذفه غيرُه،
وعمليةٌ واحدة مرفوضة تُعلّق الطابور كلَّه خلفها. فالنتيجة محقَّقة ⇒ العملية `applied`.

### `late_minutes` يحسبه الخادم ✅ م.5.1

الحقل **اختياري ومقصودٌ تركُه فارغاً**. حين لا يصل، يحسبه `TakeAttendance` من
`shifts.starts_at` وزمنِ `recorded_at`، مطروحاً منه `late_grace_minutes` من `/bootstrap`:

```text
late_minutes = max(0, minutes(recorded_at − shift.starts_at) − late_grace_minutes)
```

بثلاث حالات تعود صفراً/فارغاً قصداً: حالةٌ غير `late` ⇒ `null` · وصولٌ قبل بداية الدوام ⇒ `0` ·
و`recorded_at` من **يومٍ غير يوم الجلسة** (تفقّد رجعي) ⇒ `0`، فالفرق أيامٌ لا دقائق.

**متى يرسله العميل إذاً؟** حين يصحّحه الأستاذ بيده — القيمةُ المُرسَلة صراحةً تغلب المحسوبة دائماً.
الحالةُ قرارُ الأستاذ والرقمُ تلقائي، ولا تحويل تلقائي إلى «متأخر». والعميل يعرض الرقم فوراً
أوف-لاين بنظير الصيغة نفسها في `mousqe_core` — عرضاً مبكّراً لا مصدرَ حقيقة ثانياً.

---

## 7. سياسة الإصدارات

`/api/v2` **ليس الردّ الافتراضي** على حاجة حقلٍ جديد. القاعدة:

| الحالة | الإجراء |
|---|---|
| حقل **يُضاف** إلى استجابة قائمة | يُضاف في نفس `v1`. عميل قديم يتجاهله؛ لا كسر |
| نقطة أو نوع عملية **جديد** | يُضاف في نفس `v1` |
| حقل يُحذف أو يتغيّر **معناه/نوعه** (مثل `status` من نصّ إلى كائن) | ممنوع في `v1`. الحلّان: حقل جديد بجانب القديم مع إهمال القديم موسوماً، أو `v2` **للمورد الواحد المتغيّر فقط** (`/api/v2/teacher/sessions/{date}`) لا للـ API كلّه |
| تغيير يمسّ عقد المصادقة أو المزامنة | يستدعي `v2` كاملة — العملاء الأربعة يتشاركون `mousqe_core` فينكسرون معاً |

وأياً كان القرار: يُسجَّل في [PLAN.md §14](PLAN.md) ويُحدَّث هذا الملف في نفس الالتزام (commit).
ما دام العملاء الأربعة يُبنون من مستودع واحد ويُوزَّعون معاً، يبقى تعديل `v1` أرخص من إصدار ثانٍ.

---

## 8. ⚠️ فجوات مؤكَّدة من الكود — تُحسم في مراحلها

كلها **تحقَّقت من الكود لا من الخطة**، وليست موثَّقة في [PLAN.md](PLAN.md) قبل اليوم:

| الفجوة | الأثر على المراحل 5–8 |
|---|---|
| ~~**`user.roles` تعود `[]` دائماً**~~ | ✅ **سُدّت في م.5.1** — `AuthController::identity()` يحسم النطاق قبل قراءة الأدوار، والدورُ صار أيضاً في `/bootstrap` (§3.4) |
| **`POST /auth/login` بلا أي حدّ معدّل (throttle)** | `throttleApi()` غير مستدعى في `bootstrap/app.php`؛ الحدّ 5/دقيقة موجود لِلوحة وحدها عبر Fortify. وكلمات المرور مولَّدة قصيرة 🔄 م.4.7 ⇒ التخمين مفتوح. يُسدّ قبل النشر (م.9) |
| ~~**`/bootstrap` لا يخدم إلا الأستاذ**~~ (§3.4) | 🔄 **سُدّت نصفاً في م.6.1** (صارت تخدم من يملك `circles.view` — أي الديسكتوب)، و✅ **حُسم شقُّ ولي الأمر في م.7.1 قراراً لا كوداً: لا توسيع.** شاشتُه الأولى أبناؤه لا الحلقات، ويكفيه من اللقطة ما تعيده لكل الأدوار — الهويّةُ والمعهدُ وثيمُه؛ والأبناءُ لهم نقطتُهم (§3.6). ويبقى الطالبُ على `circles: []` حتى م.8 |
| ~~**`/student/me/progress` بلا Resource**~~ (§3.7) | ✅ **سُدّت في م.7.1** — `ProgressResource` بُني قبل موعده (كان «قبل م.8») لأن نقطةَ تقدُّمٍ ثانيةً فُتحت لولي الأمر، فلا يُضاعَف شكلٌ غيرُ مثبَّت |
| ~~**رفعُ الشعار خارج الـ API**~~ 🔄 م.6.2 | ✅ **سُدّت في 1.0.2** — وجاء معه ما قيل إنه يفتحه: صورةُ الطالب وصورةُ الأستاذ. ثلاثةُ أزواجٍ multipart (§3.10.7) يرسلها برنامجُ الإدارة من طابوره، فتُرفع الصورةُ والشعارُ أوف-لاين |
| ~~**المناهجُ بلا نقطة**~~ | ✅ **سُدّت في م.6.5** — خمسُ نقاطٍ خلف `curricula.manage` (§3.10.5)، ومعها `SaveCurriculum` أُخرج من شاشة اللوحة |
| **`sync/pull` بلا مؤشّر «بقيّة»** | الصفحة 500 صفّاً و`server_seq` = آخر صفّ في الصفحة؛ العميل يكرّر السحب حتى تعود `changes` فارغة — [SYNC-PROTOCOL.md §4](SYNC-PROTOCOL.md) |
| ⚠️ **صفحةُ السحب الأولى صارت أثقل** 🔄 م.5.1 | كتاباتُ اللوحة صارت تدخل `change_log` (وهو المقصود)، فالمعهدُ العامل منذ شهور يعطي جهازاً جديداً آلافَ الصفوف من `since=0`. مقبولٌ بالحجم المتوقَّع، ويستدعي «لقطة أولية بدل تيّار من الصفر» قبل م.9 — [SYNC-PROTOCOL.md §10](SYNC-PROTOCOL.md) البند 7 |

---

## 9. مرجعية عكسية — لمن يخطّط للمراحل 5 إلى 8

عند التخطيط لأي تطبيق من الأربعة، **اقتبس من هذا الملف ولا تعد اكتشاف العقد من كود PHP**:

| التطبيق | الأقسام الملزمة |
|---|---|
| **الأستاذ** (م.5) | §1 · §3.1 · §3.3 · §3.4 · §3.5 · §6 كاملاً · §8 البند الأول |
| **الديسكتوب** (م.6) | نفسها + §3.8 و§3.9 و**§3.10 كاملاً بأقسامه الخمسة** (ومنها **§3.10.5 المناهج** ✅ م.6.5) · `attendance.teacher.take` و`amend` و**`attendance.session.lock`** ✅ م.6.4 في §6 · §4 كاملاً (الترويسة والنطاق) · `failed[]` وأنواعُ الإدارة الأربعة في §6 |
| **الأهل** (م.7) | **§3.6 كاملاً — وهو كلُّ مصادره** · §3.1 و§3.3 و§3.4 للدخول واللقطة · §5 رموزُ الأخطاء. 🔄 **ولا `sync/pull` ولا `push`** (م.7.1، §3.6) |
| **الطالب** (م.8) | §3.7 — و`ProgressResource` صار مثبَّتاً ✅ م.7.1 · `sync/pull` بلا `push`. ⚠️ **وتُعاد مسألةُ §3.6 عنده**: هل يخرج من التيّار كوليّ الأمر؟ حجّتُه أقوى (يقرأ عن نفسه وحدها) وما يعوزه أن ترتيبَه في الحلقة يُحسب محلياً من صفوف زملائه |

وأي تغيير على الكود يمسّ ما ورد هنا يُحدَّث في هذا الملف **في نفس الالتزام** — وإلا فقد العقد
معناه.

---

## 10. نقاطُ الطالب الثلاثُ الجديدة ✅ م.8.1

> 🔑 **الطالبُ يخرج من `sync/pull` كوليّ الأمر — وحجّتُه أقوى**: وليُّ الأمر يقرأ عن أبنائه وهم
> أكثرُ من واحد، والطالبُ يقرأ عن **نفسه وحدها**. فنقاطُ `/student/me/*` الخمسُ هي كلُّ مصادر
> تطبيقه، و drift **مخزنُ لقطاتها**
> ([CHECKPOINT-PHASE-8.1.MD §2](checkpoints/CHECKPOINT-PHASE-8.1.MD)).

`GET /student/me/standing` — **رقمٌ لا كشف**:

```jsonc
{ "data": { "circle_name": "حلقة أبي بن كعب",
            "rank": 5,        // null ⇒ لم يُقَس بعد — لا «الأخير»
            "peers": 20,
            "rate": 87.5,     // null مع rank
            "points": 42 } }
```

🔑 **والرتبةُ تُحسب في الخادم عمداً.** [APPS-FEATURES.md §6.2](APPS-FEATURES.md) كان يقول «يُحسب
محلياً» — وثمنُ ذلك أن يستقبل هاتفُ الطالب **صفوفَ حضورِ كلِّ زملائه** ليستخرج منها رقماً واحداً.
فقُلب الاتجاه: الخادمُ يحسب والجهازُ يعرض، **ولا يخرج من النقطة اسمُ زميلٍ ولا معرّفُه ولا نسبتُه**
— واختبارُ العقد يحرس ذلك بالنصّ.

**والمعادلةُ `AttendanceRate` نفسُها** التي تحسب نسبةَ اللوحة وتقريرِ الحلقة، **والتعادلُ يأخذ
الرتبةَ نفسَها** كما في تقرير النقاط منذ م.4.5.

`GET /student/me/points` ⇒ `{"data": {"quran": …, "hadith": …, "mutun": …, "attendance": …,
"manual": …, "total": …}}` — بمصادرها الخمسة في **الدورة الجارية**. ومعهدٌ بين دورتين ⇒ أصفارٌ لا
خطأ.

`GET /student/me/announcements` ⇒ `{"data": [ AnnouncementResource ]}` — الأحدثُ أوّلاً، ≤30:

```jsonc
{ "uuid": "0199…", "title": "مسابقة حفظ جزء عمّ", "body": "…",
  "scope": "circle",                       // all | circle
  "published_at": "2026-09-09T10:00:00.000000Z" }
```

**والترشيحُ في الخادم لا في العميل**: إعلانٌ وُجِّه إلى حلقةٍ ليست له **لا يصل جهازَه أصلاً**.
**ولا `scope_ids` في الخرج** — معرّفاتُ الحلقات الأخرى المشمولة ليست من شأن قارئه.
**والمسودّةُ ليست إعلاناً**: `published_at` فارغةٌ أو في المستقبل لا تصل قارئاً.

> 🔴 **وجدولُ `announcements` كان قائماً منذ م.1 بلا طرفَين**: لا شاشةَ تكتب ولا نقطةَ تقرأ —
> حمولةٌ ميتة نظيرُ `report_templates` المحذوف في م.4.5. فبُني طرفاه معاً في م.8.1: شاشةٌ في
> اللوحة خلف `announcements.manage`، وهذه النقطة.

## الإعلانات: الفئات والنطاق ✅ م.10

للإعلان **فئةٌ مستهدفة أو أكثر** (`audience`: `students` · `guardians` · `teachers`) فوق **نطاقه** (`scope`: `all` للمعهد كلِّه، أو `circle` لحلقاتٍ بعينها، و`scope_ids` معرّفاتُ `course_circles` **أرقاماً صحيحة**).

| القارئ | ما يصله |
|---|---|
| الطالب | الموجَّه إلى `students`: المعهدُ كلُّه، أو حلقاتُه المسجَّل فيها (تسجيلٌ قائم) |
| وليُّ الأمر | الموجَّه إلى `guardians`: المعهدُ كلُّه، أو حلقاتُ **أبنائه** المسجَّلين فيها |
| الأستاذ | الموجَّه إلى `teachers`: المعهدُ كلُّه، أو حلقاتُه **المسندة** إليه |

- **الترشيحُ في الخادم** لكل الفئات: إعلانٌ لفئةٍ أخرى أو لحلقةٍ ليست له لا يصل جهازَه.
- الشكلُ واحد في النقاط الثلاث: `{uuid, title, body, scope, audience, published_at}` (دون `scope_ids`)، الأحدثُ أولاً، ≤30.
- الإعلاناتُ التي سبقت الفئات بلا `audience` فتُعامَل كـ`["students"]` (وملأتها الهجرةُ بذلك).
- 🔴 **تصحيح:** كانت اللوحةُ تخزّن `scope_ids` نصوصاً (`"3"`) والبحثُ بالرقم، فلا يصل إعلانُ حلقةٍ أحداً؛ تُخزَّن الآن أرقاماً وصحّحت الهجرةُ ما سبق.

## الشارات والمكتبة ✅ م.10

التفصيلُ والقرارات في [PHASE-10-STAGES.MD](phases/PHASE-10-STAGES.MD). **كلُّ نقاط المكتبة تعيد 404
حين تكون موقوفةً في المعهد** (`settings.library.enabled`) إلا `GET /admin/library` الذي يقول إنها موقوفة.

### الطالب ووليُّ الأمر

| النقطة | الجواب |
|---|---|
| `GET /student/me/badges` · `GET /guardian/children/{uuid}/badges` | `{earned[], next[], counts{}, honour_wall{}}` — `earned` الأحدثُ أولاً، و`next` العتباتُ المقفلة بتقدّمها `{badge, current, threshold, remaining, percent}`، و`honour_wall` أصحابُ شارات آخر أسبوعٍ أُغلق في حلقته **بأسمائهم** |
| `GET /student/me/library` · `GET /guardian/children/{uuid}/library` | `{points, reader_level{index, name, next_at, floor, progress}, books_read, pages_read, current[], shelf[], challenges[], leaderboard}` |
| `GET /student/me/library/catalog` | الفهرس: `{title, author, pages, shelf, cover_path, available}` — للطالب وحده لا لوليّ الأمر |
| `GET /student/me/library/leaderboard?period=month\|course\|all` | لوحةُ مستواه: `{period, from, to, names, levels[{level, top, readers, entries[]}], me{level, rank, of, points, books}}` — **أوّلُ N من كلّ مستوى**، ومن خارجهم يجد رتبتَه في `me` وحده |
| `GET /guardian/children` 🔄 م.10.5 | لكلّ ابنٍ حقلٌ جديد `overdue_books`: كتبُه المفتوحة التي فات موعدُها (صفرٌ إن كانت المكتبة موقوفة) — تنبيهُ بطاقته |

وسامٌ واحد في `earned` — 🔄 1.2.1: وفي `badge` حقلان جديدان: `how` (كيف يُنال، جملةٌ من قواعده) و`holders` (كم طالباً في المعهد ناله، في الخزانة وحدها):

```jsonc
{ "uuid": "…", "badge": { "uuid": "…", "name": "الأكثر حفظاً", "icon": "mushaf", "tier": "gold",
                          "category": "quran", "kind": "period_leader", "period": "week", "scope": "circle", … },
  "period_start": "2026-10-24", "period_end": "2026-10-30",   // null للعتبة واليدوية
  "scope": "حلقة زيد بن ثابت", "rank": 1, "value": 42,        // القيمةُ بوحدة المقياس (أسطر · صفحات · …)
  "note": null, "awarded_on": "2026-10-31", "automatic": true }
```

### الإدارة — `/admin/*`

| النقاط | الصلاحية |
|---|---|
| `GET /badges` · `GET /badges/awards` · `GET /badges/honour-wall` · `GET\|POST /students/{uuid}/badges` · `DELETE /student-badges/{uuid}` | `badges.manage\|badges.award` |
| `POST /badges` · `PUT\|DELETE /badges/{uuid}` | `badges.manage` |
| `GET /library` · `GET /library/hub` · `GET /library/students?q=` · `POST /library/import` · `GET /library/export` · `GET /library/loans/{uuid}/preview` · `PUT /library/settings` · `POST\|PUT\|DELETE /library/shelves/{uuid}` · `GET\|POST /library/books` · `PUT\|DELETE /library/books/{uuid}` · `POST\|DELETE /library/books/{uuid}/cover` · `GET\|POST /library/loans` · `POST /library/loans/{uuid}/return` · `PUT\|DELETE /library/loans/{uuid}` · `GET\|POST /library/challenges` · `PUT\|DELETE /library/challenges/{uuid}` · `GET /library/leaderboard` · `GET /library/readers/{uuid}` | `library.manage` |
| `PUT /users/{user}/librarian` — `{grant: bool}` | `users.manage` — ويحرسه `AccountAdministration::canManage` |

- **الإعارةُ** (`POST /library/loans` بـ`{book_uuid, student_uuid, days?}` (`days` من 1 إلى 90، والافتراضيُّ `default_loan_days`)) تُرفض بـ422 إن لم تبقَ نسخة، أو بلغ الطالبُ حدَّ إعاراته المفتوحة، أو كان الكتابُ غيرَ قابلٍ للإعارة.
- **الإرجاعُ** (`POST /library/loans/{uuid}/return` بـ`{level, on_time?, returned_on?, notes?}`، و`level`: `returned`/`read`/`summary`/`activity`) يعيد الإعارةَ بنقاطها المجمَّدة و`points_breakdown`.
- 🔄 **1.2.3 — ما في اللوحة كلُّه هنا.** `GET /library` يزيد `badges` و`levels` (مستويات الحلقات) و`next_book_code`. و`GET /library/hub` يعيد ما تحت أبواب البوّابة بأرقام اللوحة (`LibraryHubQuery`): `{month{books, pages}, due_soon[], recent[], popular[…reads_count], leaders[…level], challenge{title, completions_count}|null, recent_readers[]}`. و`GET /library/students?q=` قرّاءٌ بحرفين فأكثر مع `open_loans`. و`GET /library/loans/{uuid}/preview` نقاطُ كلّ مستوى في الموعد وبعده: `{on_time, levels[{value, label, multiplier, on_time{…}, late{…}}]}` بلا طلبٍ مع كلّ تبديل. و`GET /library/books` يقبل `loanable=1` و`sort=latest`. و`POST /library/import` (`multipart` بحقل `file`: JSON قديم أو CSV) يعيد `{type, books, shelves, loans?, unmatched?}`، و`GET /library/export` الفهرسُ CSV.
- **الغلاف** كشعار المعهد وصورة الإعلان: `multipart` بحقل `image`، ويُحفظ في `books/` على قرص `public`.
- و`/bootstrap` يحمل `institute.library.enabled` ليُظهر التطبيقُ أبوابَ المكتبة أو يُخفيها.

## تحديثات التطبيقات

ينشرها المبرمج من شاشة **«تحديثات التطبيقات»** في اللوحة (`system/app-releases`، `system.debug`)، ويسأل عنها كلُّ تطبيقٍ عند فتحه وكلما عاد إلى الواجهة بعد ست ساعات. **بلا توكن**: التطبيقُ يسأل قبل الدخول أيضاً، فتحديثٌ إلزاميّ يصلح خللاً في الدخول لا ينتظر دخولاً لا ينجح.

`GET /app-updates/check?target=mobile&build=5&version=1.0.0-beta.5&device=<uuid>`

| المعامل | |
|---|---|
| `target` | `mobile` (أندرويد) · `windows` — أسماءُ `scripts/export-apps.ps1` نفسُها. 🔄 1.3.0: `admin_desktop` (برنامجُ الإدارة القديم) يُقرأ `windows` فيحدّث نفسه إلى التطبيق الواحد، و`admin_android` متوقّفٌ يُجاب بلا جديد |
| `build` | رقمُ البناء المثبَّت — **وحده ما يُقارَن** |
| `version` · `device` | اختياريان: يُحفظان في `app_installs` فيرى المبرمج كم جهازاً على كل بناء |
| `links` | `1`: النسخةُ تعرف فتحَ رابط التحديث خارجها (`open_url`). بدونه لا تُعرض عليها إصداراتُ Google Play |

```json
{
  "target": "mobile",
  "current_build": 5,
  "update": {
    "uuid": "…", "version": "1.0.0-beta.6", "build_number": 6, "title": "…",
    "mandatory": false, "published_at": "…",
    "file_name": "nuzuln-mobile-1.0.0-beta.6-b6.apk", "size": 40023456, "sha256": "…",
    "download_url": null, "open_url": null, "download_path": "app-updates/<uuid>/download",
    "changes": [{ "version": "1.0.0-beta.6", "build_number": 6, "title": "…", "mandatory": false, "notes": ["…"], "published_at": "…" }]
  }
}
```

- `update: null` حين لا أحدث من المثبَّت.
- **`mandatory` يُحسب من كل ما فات الجهاز** لا من الأخير وحده: جهازٌ على 3، والبناءُ 4 إلزاميّ والبناءُ 5 اختياريّ، يُعرض عليه 5 إلزامياً.
- `changes`: كلُّ ما فات الجهازَ، الأحدثُ أولاً، ≤10. والبنودُ أسطرُ الحقل في اللوحة بلا علامات القوائم.
- الملفُّ المرفوع يُنزَّل من **`download_path` نسبةً إلى عنوان الـ API الذي سأله التطبيق** (فيعمل على الخادم المحلّي كما على الرئيسي)، ومعه `size` و`sha256` يتحقّق منهما التطبيق قبل التثبيت. والرابطُ الخارجي في `download_url` بلا بصمة.
- **`open_url`**: إصدارٌ نُشر «Google Play» — رابطٌ يفتحه التطبيقُ خارجه فيُحدَّث من المتجر، ولا يُنزَّل شيء (`download_url` و`size` و`sha256` فارغة). لا يصل إلا سؤالاً فيه `links=1`، ولا يُحسب إلزامُه لما سواه: النسخُ الأقدم كانت ستنزّل صفحةَ المتجر ملفّاً.
- `GET /app-updates/{uuid}/download`: الإصدارُ المنشور وحده (المسودّة 404). يدعم `Range` فيُستأنف التنزيلُ المنقطع، ويُعدّ التنزيلُ مرّةً عند أول طلبٍ لا عند كل استئناف. والرابطُ الخارجي يُحوَّل إليه (302).

## المرحلة 11: نزلاً SaaS ✅ م.11.5–11.8

التفصيلُ والقرارات في [PHASE-11-STAGES.MD](phases/PHASE-11-STAGES.MD).

### التسجيل الذاتي (11.6)

| النقطة | الجواب |
|---|---|
| `POST /signup` بلا توكن (3 في الساعة لكل عنوان) | ينشئ المعهدَ ومديرَه ويعيد `{token, user}` (201)، و`device_name` مطلوب. الحقلُ المصيدة `website`، وتحقّقُ Turnstile (`captcha_token`) إن ضُبط. ومُطفأٌ بـ`TENANCY_SIGNUP_ENABLED=false`: عندها 403 `signup_closed` |

### حسابُ المعهد في نزلاً — للفريق (`institutes.manage`، 11.5)

| النقطة | الجواب |
|---|---|
| `GET /admin/institutes/{uuid}/plan` | `{status, status_label, suspended_reason, source, limits[{key, label, limit, usage}], features[{key, label, enabled}], events[{event, label, data, actor, created_at}]}` |
| `PUT /admin/institutes/{uuid}/plan` | `{limits{key: int\|null}, features{key: bool}}` — `null` بلا حدّ |
| `PUT /admin/institutes/{uuid}/status` | `{status: active\|suspended\|archived, reason}` — السببُ مطلوبٌ للإيقاف |

### المديرُ ومعهدُه (11.8)

| النقطة | الصلاحية | الجواب |
|---|---|---|
| `GET /admin/institute/onboarding` | `settings.manage` | `{steps[{key, title, hint, done}], complete}` — «ابدأ هنا» |
| `GET /admin/institute/workbook/template` | `institute.import` | النموذجُ الفارغ (xlsx) |
| `POST /admin/institute/workbook/import` (`file`، `dry_run`) | `institute.import` (ميزة `import`) | `{errors[], warnings[], counts[{label, count}], imported}` — **المصنّفُ المرفوض 200 بأخطائه**، و422 للرفع نفسه (ليس xlsx أو أكبر من 5 MB) |
| `GET /admin/institute/workbook/export` | `institute.export` | مصنّفُ المعهد العامل كاملاً (xlsx) |
| `POST /admin/institute/close` (`confirmation`، `reason`) | `institute.close` | `{status: "archived", purge_after}` — الاسمُ الخاطئ 422 على `confirmation` |

### رموزُ الرفض الجديدة

| الحالة | الجسم |
|---|---|
| `403` معهدٌ أوقفه الفريق أو أرشفه — كلُّ طلبٍ بعد الدخول | `{"message":…, "code":"institute_suspended"\|"institute_archived"}` — **لا يمسح الجهاز** |
| `403` دخولٌ إلى معهدٍ لا يعمل | `{"message":…, "code":"institute_blocked", "errors":{"username":[…]}}` |
| `403` حسابٌ مقفل | `{"message":"هذا الحساب مقفل.", "code":"account_locked"}` — وحده يمسح الجهاز |
| `422` بلوغُ حدّ المعهد (طالب، أستاذ، حلقة، مشرف) | `{"message":…, "code":"institute_limit"}` — وفي `sync/push` رفضٌ دائم في `failed[]` لا يُعاد |
