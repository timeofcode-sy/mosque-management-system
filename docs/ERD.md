# نموذج البيانات — mousqe

الحالة: **محدَّث حتى المرحلة 5.4** — كل الجداول والنماذج والبذور والاختبارات موجودة في `backend/`.
ما أُضيف أو تغيّر بعد المرحلة 1 موسوم بـ 🔄 مع مرحلته.

> مخطّطُ الخادم لم يتغيّر بعد م.4.7 (آخرُ هجرة `add_login_credentials_to_users_table`): المراحل
> 5.1–5.4 وسّعت `institutes.settings` (§4.5) والسلوكَ حول `change_log` (§6) لا الجداولَ نفسها.
> ومخطّطُ **العميل** المحلي (drift) موصوفٌ في [CHECKPOINT-PHASE-5.3.MD](checkpoints/CHECKPOINT-PHASE-5.3.MD) §3
> — وجدولا المسودّة المضافان في م.5.4 (`local_recitations` · `local_points`) في
> [CHECKPOINT-PHASE-5.4.MD](checkpoints/CHECKPOINT-PHASE-5.4.MD) §3.2
> لا هنا — فهو مخزنٌ مشتقّ لا مصدرُ حقيقة.

## قواعد عامة

كل جدول دومين يحمل:

| الحقل | الغرض |
|---|---|
| `uuid` | معرّف عالمي يولّده العميل أوف-لاين — **مفتاح المزامنة**. يُولَّد تلقائياً عبر `App\Concerns\HasUuid` |
| `created_at` / `updated_at` بدقّة ميلي-ثانية | حسم التعارضات في المزامنة |
| `deleted_at` (حيث ينطبق) | حذف ناعم — لا يُفقد سجل تاريخي |

الجداول الخالية من `uuid` هي جداول مشتقّة أو محلية فقط: `circle_daily_stats`، `circle_cumulative_stats`،
`taggables`، `devices`، `sync_devices`، `settings`.

🔄 **المرحلة 4.5:** حُذف `institutes.timezone` — كان يُكتب ولا يُقرأ أبداً. المنطقة الزمنية صارت واحدة
للتطبيق كله في `config/app.php` عبر `APP_TIMEZONE` (الافتراضي `Asia/Damascus`). قبل ذلك كان التطبيق
يعمل فعلياً على UTC، فينقلب «اليوم» الساعة 3:00 فجراً وتُنسب الجلسة بعد منتصف الليل لليوم السابق.

---

## 1. التنظيم الهرمي

```text
institutes (معهد)
  └─ courses (دورة)              ← نطاق تصفير عدّادات الغياب
       └─ shifts (دوام)          ← + shift_days: أيام ثابتة أسبوعياً
            └─ course_circles    ← تشغيل حلقة ضمن هذه الدورة/الدوام
                 ├─ course_circle_teachers
                 ├─ enrollments (طالب مُسجَّل)
                 └─ attendance_sessions → attendances
```

`circles` منفصل عن `course_circles`: **هوية الحلقة ثابتة عبر الدورات**، بينما تشغيلها ضمن دورة بعينها
هو صفّ في `course_circles`. مع كل دورة جديدة تُستنسخ الحلقات وتُعدَّل قوائم الطلاب، ويبقى سجل الطالب
التاريخي محفوظاً ومرتبطاً بالتسجيل القديم.

قيد `unique(course_id, circle_id)` على `course_circles` يضمن أن **الحلقة تعمل في دوام واحد فقط ضمن الدورة**.

---

## 2. الطالب — تغطية استمارة التسجيل

### 2.1 البيانات الأساسية والشخصية → `students`

| حقل الاستمارة | العمود |
|---|---|
| رقم المعرف (بطاقة الطالب) | `registration_no` — `unique(institute_id, registration_no)`. 🔄 1.0.3: رقمُ اسم مستخدم الطالب (`student1042` ⇐ `1042`) يُضبط مع حسابه (`StudentObserver`)، لا يُدخَل |
| تاريخ التسجيل | `registration_date` (ميلادي، اليومُ افتراضاً) + `registration_date_hijri` (نص هجري `1448/03/19` يُحسب من الميلادي عند كل حفظ — `Student::saving`) |
| حالة الطالب | `status` — 🔄 1.0.3: `active` نشط · `dismissed` مفصول · `withdrawn` منسحب (`StudentStatus`) |
| الصورة الشخصية | `photo_path` |
| اسم الطالب الثلاثي | `first_name` + `father_name` + `family_name` — يُقرأ مجمّعاً عبر الخاصية `full_name` |
| تاريخ الولادة | `birth_date` |
| مكان الولادة | `birth_place` |
| الصف الدراسي | `grade_level` |
| عمل/مهنة الطالب | `student_job` |
| رقم جوال الطالب | `phone` |
| العنوان الأساسي | `permanent_address` |
| العنوان الحالي | `current_address` |

إضافة: `gender`، `national_id`، `status`، `notes`، `institute_id`، `user_id` (لربطه بحساب تطبيق الطالب).

### 2.2 بيانات ولي الأمر والعائلة → `guardians` + `guardian_student`

بيانات الأب والأم **ليست أعمدة في `students`**، بل سجلّان في `guardians` مربوطان بالطالب عبر
`guardian_student` بحقل `relation`:

| حقل الاستمارة | الموقع |
|---|---|
| اسم الأب | `guardians.first_name` + `family_name` حيث `guardian_student.relation = father` — لا يُكتب: اسم الأب والكنية من بيانات الطالب |
| عمل الأب | `guardians.occupation` |
| رقم هاتف الأب | `guardians.phone` (+ `alternate_phone`) |
| اسم الأم / كنيتها | `guardians.first_name` / `guardians.family_name` حيث `relation = mother` 🔄 2026-10-14 |
| عمل الأم / هاتفها | نفس أعمدة الأب حيث `relation = mother` |
| عدد أفراد العائلة | `students.family_members_count` |

**لماذا هذا الفصل؟** ولي الأمر يملك حساباً في تطبيق الأهل، وقد يتابع أكثر من ابن في المعهد، ويحتاج
صلاحيات (`can_view_reports`, `can_submit_excuses`). لو كانت الحقول مكرّرة داخل `students` لتكرّرت بياناته
مع كل ابن ولاستحال ربطه بحساب واحد. الوصول المختصر متاح عبر `$student->father()` و`$student->mother()`.

🔄 **2026-10-14: اسم ولي الأمر بقسمين.** `first_name` (الاسم) و`family_name` (الكنية) هما الأصل، و`full_name`
يبقى عموداً يُركَّب منهما عند الحفظ (`Guardian::booted`) لأن القوائم وحسابات الدخول ومطابقة الإخوة تقرؤه.
ومن يكتب `full_name` وحده (نسخة أقدم من التطبيق) يُقسم اسمه على أول فراغ: الكلمة الأولى اسم والباقي كنية.

### 2.3 الحالة الصحية والاجتماعية → `students`

`student_health_status` و`family_health_status` — حقلا نص مفتوح.

### 2.4 الصفات الشخصية والسلوكية → `traits` + `student_trait`

اختيار متعدّد وليس حقولاً بولينية: كل صفة صفٌّ في `traits`، وإسنادها للطالب صفٌّ في `student_trait`
(مع `note` و`noted_by`). الصفات التسع الواردة في الاستمارة مزروعة عامةً (`institute_id = null`):

> هادئ · مبدع · متواضع · كثير الحركة · ذكي · انطوائي · حزين · سعيد · خجول

النموذج اسمه `PersonalTrait` لأن `Trait` كلمة محجوزة في PHP. الحقل `polarity` يميّز الصفة الإيجابية عن
تلك التي تحتاج متابعة، ليستفيد منه الداشبورد لاحقاً. المشرف يضيف صفات خاصة بمعهده بحرّية.

### 2.5 سجل المحفوظات والمناهج → `curricula` + `curriculum_items` + `student_curriculum_progress`

ثلاثة جداول بدل عشرات الأعمدة، حتى يضيف المعهد مناهج جديدة دون تعديل قاعدة البيانات:

| المنهج (`curricula`) | النوع | البنود (`curriculum_items`) |
|---|---|---|
| القرآن الكريم | `quran` | الجزء الأول … الجزء الثلاثون (30 بنداً، `meta.juz` يحمل رقم الجزء) |
| الحديث الشريف | `hadith` | الأربعون النبوية (1) · (2) · (3) · مجامع الأنوار |
| المتون العلمية | `mutun` | البيقونية · اللامية · تحفة الأطفال · عقيدة العوام · المقدمة الجزرية · جوهرة التوحيد · الأرجوزة الميئية |

`student_curriculum_progress` يحمل حالة كل بند لكل طالب: `status` (لم يبدأ / قيد الحفظ / محفوظ / متقَن)،
`percent`، `score`، `started_on`، `completed_on`، `teacher_id`، `notes` — مع `unique(student_id, curriculum_item_id)`.

المناهج الثلاثة مزروعة عامةً (`institute_id = null`)، و**المناهج العلمية المضافة** هي ببساطة صفوف جديدة
في `curricula` بنوع `custom`.

🔄 **المرحلة 4.5:**

- `curriculum_items.meta` (المصمَّم لهذا الغرض أصلاً) صار يحمل **عدّادات**: `meta.hadiths` لبنود الحديث
  و`meta.abyat` لبنود المتون، إلى جانب `meta.juz` المزروعة لأجزاء القرآن. الحفظ يدمج `meta` ولا
  يستبدلها حتى لا تُمحى المفاتيح الأخرى.
- **أجزاء القرآن الثلاثون ثابتة:** لا تُضاف ولا تُحذف — الحراسة على الخادم لا بإخفاء الزر فقط.
- `student_curriculum_progress` أُضيف إليه `points` (مجمَّدة = `النسبة × عدّاد البند × معامل النوع`)
  و`achieved_on`. **لماذا `achieved_on`؟** صفّ التقدّم **حالةٌ لا حدث**، فبلا تاريخٍ صريح لا يمكن تصفية
  نقاطه بمدى زمني في تقرير النقاط ولا في شاشة الإحصائيات. يُفرَّغ عند العودة إلى «لم يبدأ».

### 2.6 الملاحظات العامة

`students.notes` حقل نصي مفتوح. يضاف إليه `memorization_logs` (سجل يومي للحفظ والمراجعة والتلاوة)
و`evaluations` (تقييم دوري: سلوك، التزام، حفظ، تجويد).

### 2.7 واصفات إضافية

`custom_fields` + `custom_field_values` تتيح للمشرف تعريف أي حقل جديد على الطالب أو الأستاذ أو الحلقة
من اللوحة دون كتابة كود (`text`, `textarea`, `number`, `date`, `select`, `multi_select`, `bool`).

---

## 3. التسجيل والنقل

`enrollments` — `unique(course_circle_id, student_id)` بحالة `active` / `left` / `transferred`.

النقل = إغلاق التسجيل القديم بـ `transferred` + فتح تسجيل جديد + قيد في `student_transfers`.
سجل الحضور القديم مرتبط بـ `enrollment_id` القديم ⇒ يبقى محفوظاً ولا يظهر في تفقّد الحلقة الجديدة.

🔄 1.1.0 — **الطالبُ في حلقةٍ واحدة كلَّ يوم:** التسجيلُ على يوم D إن كان `enrolled_on ≤ D ≤ left_on` (الطرفان داخلان)، فيُغلق
التسجيلُ القديم في **اليوم السابق** للنقل (`left_on = date − 1`) ويبدأ الجديد يومَ النقل. وكان القديمُ يُغلق يومَ النقل نفسه
فيظهر الطالبُ في الحلقتين ذلك اليوم. وترحيلُ `repair_transfer_day_overlap` صحّح النقلاتِ السابقة وحذف حذفاً ليّناً صفوفَ
الحضور الشاذّة. و`capacity` على `course_circles` تنبيهٌ لا قيد.

---

## 4. التفقّد

| الجدول | القيد المهم |
|---|---|
| `attendance_sessions` | `unique(course_circle_id, session_date)` — لا جلستان في يوم واحد لنفس الحلقة |
| `attendances` | `unique(attendance_session_id, student_id)` — يجعل تعارضات المزامنة نادرة جداً |
| `teacher_attendances` | حضور الأستاذ ضمن نفس الجلسة |
| `absence_excuses` | إذن مسبق من ولي الأمر يُقترح تلقائياً كحالة `excused` |

الحالات: `present` / `absent` / `late` (+ `late_minutes`) / `excused`.
الجلسة `draft` قابلة للتعديل؛ `completed` تتطلب صلاحية `attendance.amend`، و`locked` لا تُعدَّل إطلاقاً.

🔄 **المرحلة 4.5:** `attendances.note_polarity` (`positive` / `negative`) يميّز الملاحظة الإيجابية من
السلبية. عليه يقوم مقياس **«الأدب»** في شاشة الإحصائيات = (عدد الإيجابية) − (عدد السلبية)، وبه تتلوّن
أيقونة الملاحظة في صفّ الطالب فيُعرف من نظرة أيّ الطلاب لهم ملاحظات.
والقفل/إعادة الفتح صارا محروسين بصلاحية `attendance.lock` **على الخادم** لا في الواجهة فقط.

---

## 4.5 التسميع والنقاط 🔄 (المرحلة 4.5)

### أعمدة التسميع على `memorization_logs`

| العمود | الغرض |
|---|---|
| `grade` | تقدير التسميع: ممتاز / جيد جداً / جيد |
| `lines` | أسطر المدى كاملاً — للعرض |
| `new_lines` | الأسطر **الجديدة دون المكرّر** — أساس النقاط |
| `points` | النقاط الناتجة |
| `juz` | الجزء المختار — للفلترة ولافتراض الجزء في التسميع التالي |

**لماذا تُجمَّد `lines`/`new_lines`/`points`؟** لأن تغيير إعدادات النقاط لاحقاً — أو تصحيح جدول أسطر
السور — يجب ألّا يعيد كتابة تاريخ الطلاب. نفس فلسفة `circle_daily_stats` (أرقام محسوبة مسبقاً).

**«الجديد دون المكرّر»:** `App\Actions\BuildStudentCoverageMap` يبني من كل سجلّات الطالب خريطةَ مدَيات
مدمَجة `[سورة => [[من، إلى], …]]`، فيُطرح تقاطعُ المدى الجديد معها. نفس الخريطة تقترح **أوّل مقطع غير
مغطّى** في نموذج التسميع (الملك 1–12 مسجّلة ⇒ يُقترح 13–30).

### `student_points` — النقاط التقديرية

| العمود | ملاحظة |
|---|---|
| `points` `decimal(6,2)` | **تقبل السالب** — الخصم على المشاغبة |
| `reason` | سلوك · مشاركة · مسابقة · مكافأة · أداء مميّز · تطوّع · أخرى |
| `attendance_session_id` | مرتبطة بجلسة (فتخضع لقفلها) أو مستقلّة |
| `awarded_by` · `awarded_on` | من منح ومتى |

### مصادر النقاط — خمسةٌ، وسادسٌ للمكتبة 🔄 م.10.2، وسابعٌ للدروس الجماعية 🔄 م.12.1

| المصدر | من أين | مخزَّن؟ |
|---|---|---|
| القرآن | `memorization_logs.points` | ✅ مجمَّد |
| الحديث / المتون | `student_curriculum_progress.points` | ✅ مجمَّد |
| الحضور | مشتقّ من `attendances.status` × إعدادات المعهد | ❌ **لا يُخزَّن** |
| تقديرية | `student_points.points` | ✅ |
| المكتبة 🆕 م.10.2 | `library_loans.points` + `library_challenge_completions.points` — وصفرٌ إن كان `library.count_in_total = false` | ✅ مجمَّد عند الإرجاع |

**لماذا لا تُخزَّن نقاط الحضور؟** صفوف الحضور موجودة أصلاً وتتغيّر بالتعديل (`amend`)، وتخزين نقاطها
يخلق مصدرَي حقيقة يفترقان عند أول تصحيح.

**الإعدادات** في `institutes.settings['points']` — لا جدول جديد، والعمود JSON موجود ومُهيّأ:

```php
['quran_per_15_lines' => 10, 'hadith_per_item' => 5, 'mutun_per_bayt' => 1,
 'attendance' => ['present' => 2, 'late' => 1, 'excused' => 0, 'absent' => 0],
 'grade_multiplier' => ['excellent' => 100, 'very_good' => 80, 'good' => 60]]
```

### مفاتيح `institutes.settings` الثلاثة 🔄 م.5.1

العمود يحمل اليوم ثلاثة مفاتيح مستقلّة، لكلٍّ صنفُ غلافٍ في `app/Support/` يقرؤه بقيمٍ افتراضية
فلا تتناثر `data_get()` في الشاشات:

| المفتاح | الغلاف | المحتوى |
|---|---|---|
| `points` | `PointsSettings` | كما أعلاه |
| `theme` | `InstituteTheme` | `['primary' => '#7D0A0A', 'secondary' => '#FFBF9B', 'surface' => '#EAD196']` — ثلاثة ألوان تُشتقّ منها سلالمُ `brand`/`gold`/`sand` كاملةً لِلوحة والتقارير والتطبيقات الأربعة |
| `attendance` | `AttendanceSettings` | `['late_grace_minutes' => 0]` — تُطرح من دقائق التأخير المحسوبة من `shifts.starts_at` |

الثلاثة تُحرَّر في شاشة واحدة («بيانات المعهد» و«المعاهد» تتشاركان `x-institute-form-fields`)،
ويُستبدل كلُّ مفتاح على حدة عند الحفظ فلا يمسح أحدُها الآخر. و`institutes` نفسه صفٌّ يُزامَن، فتغييرُ
الألوان يصل التطبيقات عبر `sync/pull` كما يصل عبر `/bootstrap`.

---

## 5. الإحصاء والتقارير

`circle_daily_stats` (نسبة اليوم + `daily_rank_in_shift`) و`circle_cumulative_stats`
(النسبة منذ بداية الدورة + `overall_rank_in_shift`). تُحدَّث عند إغلاق أي جلسة تفقّد.
`report_exports` سجل الملفات المولَّدة.

النسبة = `(present + late) ÷ (total − excused)` — الإذن المسبق لا يُحسب غياباً على الحلقة.
🔄 م.4.5: الصيغة في `App\Support\AttendanceRate` وحدها، يستدعيها `RecalculateCircleStats`
و`DashboardOverviewQuery` و`StatsQuery` فلا يفترق رقم اللوحة عن رقم التقرير.

> 🔄 **حُذف `report_templates` في المرحلة 4.5.** كان قوالب «نص جاهز للإرسال» بلا أي قناة إرسال في
> النظام (لا `Notification::` ولا `Mail::` ولا واتساب) — حمولة ميتة تُصان بلا مقابل. يُعاد بناؤه
> **مع** `MessageDriver` لا قبله. مصفوفة `variables` في `BuildCircleDailyReport` باقية وهي نصف العمل.

---

## 6. المزامنة

`change_log` — معرّفه التسلسلي هو `server_seq` الذي يقرأ منه العملاء عبر `sync/pull?since=`،
مع `scope_key` (`institute:{uuid}` أو `circle:{uuid}`) لحصر ما يراه كل مستخدم، و`op_uuid` فريد
يضمن ألّا تتكرّر عملية دُفعت مرّتين. `sync_devices` يتتبّع `last_pulled_seq` لكل جهاز،
و`sync_conflicts` يحفظ القيمة المُستبدَلة لعرضها على المشرف — وفيه `institute_id` 🔄 م.2026-09-07
ليرى كلُّ معهدٍ تعارضاتِه وحدها، و`resolution` تصير `client_wins` إن قلب المشرفُ الحكم
([SYNC-PROTOCOL.md §5](SYNC-PROTOCOL.md)).

🔴 **م.5.3 — وهو تيّارُ تغييرات لا لقطةُ حالة.** `SyncPull` يقرأ هذا الجدول **وحده** ولا يمسّ
جداول الدومين، فـ`since=0` يعني «التيّارَ من أوّله» لا «كلَّ ما في القاعدة». وعليه فالصفُّ الذي
لم يمرّ بمراقب `RecordsSyncChanges` — بياناتُ ما قبل م.5.1، أو بذرةٌ عُطّل فيها التسجيل، أو إدراجٌ
بالجملة لا يُطلق أحداث Eloquent — **لا سبيل لأي عميل أن يعرفه أبداً**. يردمه
`php artisan sync:backfill-change-log` — [SYNC-PROTOCOL.md §10](SYNC-PROTOCOL.md) البند 9.

🔄 **م.5.1: التسجيل على مستوى الصفّ لا الجلسة**، وأثرٌ بنيويٌّ على كل نموذج ينفّذ
`App\Contracts\Syncable` لا استدعاءٌ يدوي في `SyncPush` — فكتاباتُ اللوحة تصل العملاء أيضاً.

---

## 6.5 طلبات التسجيل 🆕 1.0.5

`mosque_registrations` — ما يُرسَل من «سجّل مسجدك» في الموقع العام (`/register-mosque`). **لا يُزامَن ولا يخصّ
معهداً**: الطلبُ يسبق المعهد، ويقرؤه من يملك `institutes.manage` في «طلبات التسجيل» (اللوحة وبرنامج الإدارة).

| العمود | المعنى |
|---|---|
| `mosque_name` · `manager_name` · `area` | اسمُ المسجد والمدير والمنطقة |
| `whatsapp` | رقمُ التواصل كما كُتب؛ و`whatsappUrl()` يبني منه رابطَ `wa.me` (الصفرُ المحلّي يصير `963`) |
| `governorate` | إحدى المحافظات السورية الأربعَ عشرة — `App\Enums\SyrianGovernorate` |
| `audience` | الطلابُ المستهدفون: `male` (ذكور) · `female` (إناث) — `RegistrationAudience` |
| `notes` | ملاحظاتٌ عامة، اختيارية |
| `status` | `pending` (جديد) · `contacted` · `accepted` · `declined` — `RegistrationStatus` |
| `reviewed_by` · `reviewed_at` | من قيّد الحالةَ ومتى؛ يُمحيان بالعودة إلى `pending` |
| `ip_address` | عنوانُ المُرسِل — والإرسالُ محدودٌ بخمسةٍ في الساعة لكلّ عنوان |

---

## 6.6 رسائل التواصل 🆕 1.0.7

`contact_messages` — ما يُرسَل من «تواصل معنا» في الموقع العام (`/contact`). **لا يُزامَن ولا يخصّ معهداً**، كطلبات
التسجيل، ويقرؤه من يملك `institutes.manage` في «رسائل التواصل» (اللوحة وحدها).

| العمود | المعنى |
|---|---|
| `name` | اسمُ المُرسِل |
| `phone` · `email` | وسيلتا الرد، **ويكفي أحدهما** (`required_without`)؛ و`whatsappUrl()` يبني رابطَ `wa.me` من الهاتف بقاعدة `MosqueRegistration` |
| `subject` | `inquiry` · `support` · `demo` · `partnership` · `suggestion` · `other` — `App\Enums\ContactSubject` |
| `message` | نصُّ الرسالة (10–3000 حرف) |
| `status` | `new` (جديدة) · `read` · `replied` — `ContactMessageStatus`؛ وفتحُ الرسالة الجديدة يجعلها مقروءة |
| `handled_by` · `handled_at` | من تعامل معها ومتى؛ يُمحيان بالعودة إلى `new` |
| `ip_address` | عنوانُ المُرسِل — والإرسالُ محدودٌ بخمسةٍ في الساعة لكلّ عنوان، مع حقل المصيدة نفسِه (`website`) |

## 6.7 صورةُ الإعلان 🆕 1.1.0

`announcements.image_path` (nullable) — مسارٌ على قرص `public` (`announcements/<uuid>.jpg`) يكتبه `ReplaceStoredImage` ويحذف
ما قبله. تُعرض في بطاقة الإعلان بنسبة 16:9، وكاملةً في صفحته؛ وبلا صورةٍ نقشُ الليل وعلامةُ نزلاً.

## 6.8 الشاراتُ والمكتبة 🆕 م.10

التفصيلُ والقرارات في [PHASE-10-STAGES.MD](phases/PHASE-10-STAGES.MD). كلُّ الجداول السبعة بـ`uuid` و`SoftDeletes`.

```text
institutes ─< badges ─< student_badges >─ students
institutes ─< library_shelves ─< library_books ─< library_loans >─ students
institutes ─< library_challenges ─< library_challenge_completions >─ students
```

| الجدول | الأعمدة | ملاحظة |
|---|---|---|
| `badges` | `institute_id` · `key` · `name` · `description` · `icon` · `tier` · `category` · `kind` · `metric` · `threshold` · `period` · `scope` · `top_n` · `min_value` · `min_sessions` · `teacher_can_award` · `is_active` · `sort_order` | كتالوجُ المعهد. فريدٌ على (`institute_id`, `key`) للمبذورة. 🔄 **يُزامَن** |
| `student_badges` | `badge_id` · `student_id` · `period_start` · `period_end` · `scope_label` · `rank` · `value` · `note` · `awarded_by` · `awarded_on` | **فريدٌ على (`badge_id`, `student_id`, `period_start`)**، والعتبةُ بلا فترة تأخذ `0001-01-01` لا فراغاً. `awarded_by` فارغٌ ⇒ منحٌ آلي. 🔄 **يُزامَن** |
| `library_shelves` | `institute_id` · `name` · `base_points` · `color` · `is_reference` · `sort_order` | الرفُّ يحمل أساسَ نقاط كتبه |
| `library_books` | `institute_id` · `library_shelf_id` · `code` · `title` · `author` · `pages` · `copies` · `loanable` · `age_min` · `age_max` · `notes` · `cover_path` | الغلافُ على قرص `public` (`books/`) |
| `library_loans` | `library_book_id` · `student_id` · `loaned_on` · `due_on` · `returned_on` · `level` · `on_time` · `points` · `points_breakdown` · `notes` · `loaned_by` · `returned_by` | **النقاطُ مجمَّدةٌ عند الإرجاع** مع تفصيلها (json). 🔄 **يُزامَن** (قراءةٌ فقط في الأجهزة) |
| `library_challenges` | `institute_id` · `title` · `description` · `starts_on` · `ends_on` · `target_books` · `target_pages` · `library_shelf_id` · `circle_level` · `reward_points` | |
| `library_challenge_completions` | `library_challenge_id` · `student_id` · `completed_on` · `points` | فريدٌ على (التحدّي، الطالب) |

**ومفتاحان جديدان في `institutes.settings`**: `library` (`LibrarySettings`) و`badges` (`BadgeSettings`
— `week_ends_on` و`notify`).

---

## 6.9 الدروسُ الجماعية 🆕 م.12

التفصيلُ والقرارات في [PHASE-12-STAGES.MD](phases/PHASE-12-STAGES.MD). كلُّ الجداول الخمسة في ملف المعهد، بـ`uuid`،
و🔄 **تُزامَن** كلُّها. وأعمدةُ المستخدم (`created_by` · `opened_by` · `recorded_by`) أرقامٌ مجرّدة: جدولُ الحسابات مركزيّ.

```text
institutes ─< lesson_categories ─< lessons ─< lesson_circles >─ circles
                                   lessons ─< lesson_sessions ─< lesson_attendances >─ students
```

| الجدول | الأعمدة | ملاحظة |
|---|---|---|
| `lesson_categories` | `institute_id` · `name` · `color` · `sort_order` · `is_active` · `notes` | حذفُه يترك دروسَه بلا تصنيف |
| `lessons` | `institute_id` · `lesson_category_id` · `title` · `presenter_name` · `presenter_teacher_id` · `location` · `description` · `audience` (`institute`\|`circles`) · `schedule` (`once`\|`weekly`) · `starts_on` · `ends_on` · `weekdays` (json، 0 = الأحد) · `start_time` · `end_time` · `points` (json) · `is_active` · `created_by` | `points` تتجاوز `institutes.settings['lessons']` |
| `lesson_circles` | `lesson_id` · `circle_id` | فريدٌ على الاثنين، بلا حذفٍ ليّن |
| `lesson_sessions` | `lesson_id` · `session_date` · `status` (`draft`\|`completed`\|`locked`) · `opened_by` · `completed_at` · `notes` | **فريدٌ على (`lesson_id`, `session_date`)** |
| `lesson_attendances` | `lesson_session_id` · `student_id` · `status` · `late_minutes` · `method` (`scan`\|`search`\|`list`\|`completion`) · `note` · `recorded_by` · `recorded_at` | فريدٌ على (الموعد، الطالب) |

**وعمودٌ في `teachers`:** `can_take_lesson_attendance` (افتراضيّه `false`) — إذنُ الأستاذ بتسجيل حضور الدروس.
**ومفتاحٌ في `institutes.settings`:** `lessons` (`LessonSettings` — `points`).

---

## 7. الأدوار والصلاحيات

`spatie/laravel-permission` مع **وضع الفرق مفعّل** والمفتاح `institute_id` — أي أن إسناد الدور مرتبط
بمعهد بعينه، والمشروع جاهز لتعدّد المعاهد. الأدوار نفسها عامة (`team_id = null`).

🔄 **م.4.6:** الدوران العابران للمعاهد (`developer` و`super_admin`) يُسنَدان بمفتاح فريق مُصطلَح عليه
`User::GLOBAL_TEAM_ID = 0` لا بـ `null` — العمود `model_has_roles.institute_id` هو `not null` وجزءٌ من
المفتاح الأساسي في مخطّط spatie نفسه. و`Gate::before` هو ما يمنحهما كل شيء.

| الدور | الخلاصة |
|---|---|
| `developer` 🔄 م.4.6 | **عابر للمعاهد** — كل الصلاحيات، وهو الوحيد الذي يملك `system.debug` |
| `super_admin` | **عابر للمعاهد** — كل الصلاحيات عدا `system.debug` |
| `region_supervisor` 🔄 2026-10-15 | «مشرف معاهد»: يُسنَد **في كل معهدٍ يشرف عليه** لا عابراً — صلاحياتُ مدير المعهد فيها، و`institutes.overview` («لوحة المعاهد» مقصورةً على معاهده)، بلا `institutes.manage` |
| `admin` | معهده وحده — كل الصلاحيات عدا `system.debug` و`institutes.manage` |
| `supervisor` | إدارة الطلاب والتسجيل والنقل + تفقّد وتعديل وقفل + تقارير + مراجعة التعارضات + منحُ الشارات اليدوية (`badges.award`) 🔄 م.10.1. و«أمينُ المكتبة» صلاحيةٌ مباشرة (`library.manage`) لمشرفٍ بعينه لا دور |
| `teacher` | تفقّد حلقاته، متابعة الحفظ والتقييم، مراجعة الأعذار، قراءة التقارير، ومنحُ طلاب حلقاته ما أذن المعهدُ به من الشارات اليدوية 🔄 م.10.1 |
| `guardian` | متابعة أبنائه + تقديم إذن مسبق (قراءة فقط عدا ذلك) |
| `student` | قراءة حضوره وتقدّمه والإعلانات |

---

## 8. بيانات البذر

`php artisan migrate:fresh --seed` ينتج:

| الكيان | العدد |
|---|---|
| معهد | 1 (معهد النور) |
| حسابات عابرة للمعاهد 🔄 م.4.6 | 2 (`super@mousqe.test` · `dev@mousqe.test`) |
| دورة جارية | 1 |
| دوامات | 2 (صباحي: الأحد/الثلاثاء/الخميس — مسائي: الاثنين/الأربعاء) |
| حلقات | 6 |
| أساتذة | 6 |
| طلاب | 78 (13 لكل حلقة) بأولياء أمورهم (أب وأم لكل طالب) |
| صفات مُسنَدة | 3 لكل طالب |
| جلسات تفقّد | 30 جلسة مكتملة عن آخر أسبوعين |
| مناهج | 3 مناهج و41 بنداً — 🔄 م.4.5: بعدّاداتها الحقيقية (الأربعون = 42 حديثاً، الجزرية = 107 أبيات …) |

🔄 **م.4.5:** البذرة لا تنتج تسميعات ولا نقاطاً بعد، فشاشة الإحصائيات تبدأ فارغة على البيانات التجريبية.

حساب المشرف: `admin@mousqe.test` / كلمة المرور `password`.
