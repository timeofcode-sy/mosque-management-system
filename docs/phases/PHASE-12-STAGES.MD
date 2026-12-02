# المرحلة 12: الدروس الجماعية وبطاقات QR للطلاب · مقسَّمة ثمانية

الحالة: **2026-11-30**. نُفّذت المراحل كلُّها على الفرع `feat/phase-12-lessons`، وتصدر في 1.5.0.

| المرحلة | النطاق | الحالة |
|---|---|---|
| **12.0** | التوثيق والقرارات | ✅ `5bee2a7` |
| ↳ 12.0a | إصلاح: الطالبُ الباقي في كشف حلقته بعد حذفه أو نقله، واختلافُ أعداد الطلاب بين التطبيق واللوحة | ✅ `3dd3a61` · [CHECKPOINT-PHASE-12.0a.MD](../checkpoints/CHECKPOINT-PHASE-12.0a.MD) |
| **12.1** | الخادم: الجداول، والعمليات، والمزامنة، وREST، والنقاط | ✅ `29b4d65` · [CHECKPOINT-PHASE-12.1.MD](../checkpoints/CHECKPOINT-PHASE-12.1.MD) |
| **12.2** | اللوحة: إدارة الدروس، وصفحة التسجيل، وطباعة البطاقات، والتقارير | ✅ `7f1d1aa` · [CHECKPOINT-PHASE-12.2.MD](../checkpoints/CHECKPOINT-PHASE-12.2.MD) |
| **12.3** | `mousqe_core`: drift v14، والمستودعات، والنقاط المحلية | ✅ `4e73098` · [CHECKPOINT-PHASE-12.3.MD](../checkpoints/CHECKPOINT-PHASE-12.3.MD) |
| **12.4** | التطبيق: شاشات الإدارة، وشاشة التسجيل، ومدخل الأستاذ | ✅ `fdeb667` · [CHECKPOINT-PHASE-12.4.MD](../checkpoints/CHECKPOINT-PHASE-12.4.MD) |
| **12.5** | مسح QR بالكاميرا، وقارئ USB على ويندوز | ✅ [CHECKPOINT-PHASE-12.4.MD](../checkpoints/CHECKPOINT-PHASE-12.4.MD) |
| **12.6** | PDF البطاقات وتقارير الدروس في التطبيق | ✅ [CHECKPOINT-PHASE-12.4.MD](../checkpoints/CHECKPOINT-PHASE-12.4.MD) |
| **12.7** | ولي الأمر والطالب، والوثائق، والإصدار والنشر | ✅ [CHECKPOINT-PHASE-12.7.MD](../checkpoints/CHECKPOINT-PHASE-12.7.MD) |
| ↳ 12.7a | إصلاح: الطلاب بلا حلقات في جمهور درس المعهد كله، وخيار «تضمين الطلاب بلا حلقات» | ✅ `a312b4d` · 1.6.2 · [CHECKPOINT-PHASE-12.7a.MD](../checkpoints/CHECKPOINT-PHASE-12.7a.MD) |

> نظائر هذا الملف: [PHASE-11-STAGES.MD](PHASE-11-STAGES.MD)، [PHASE-10-STAGES.MD](PHASE-10-STAGES.MD).
> وكل مرحلة فرعية تُغلق بنقطة تفتيش `docs/checkpoints/CHECKPOINT-PHASE-12.N.MD`، ويُحدَّث هذا الجدول بحالتها ورقم الـcommit.

---

## 0. لماذا هذه المرحلة

**قبلها:**
- التفقّد مربوط بحلقة واحدة في يوم واحد (`attendance_sessions.course_circle_id + session_date`).
- لا مكان لدرسٍ يجمع طلاب عدّة حلقات أو المعهد كله، مثل درس تفسير أو سيرة أو محاضرة.
- تفقّد الحلقات الكبيرة يكون بالضغط على الأسماء واحداً واحداً.

**بعدها:**
- يضيف مدير المعهد الدروس الجماعية ويجمعها في تصنيفات.
- يسجّل الإداريون، والأساتذة المأذون لهم، حضور الطلاب بثلاث طرق: البحث بالاسم، أو الاختيار من القائمة، أو مسح بطاقة QR بالجوال.
- لكل طالب بطاقة أنيقة تُطبع، فيها شعار المسجد واسمه واسم الطالب ورمزه.

فكرة «QR لكل طالب» مسجّلة أصلاً في [PLAN.md](../PLAN.md) §10 البند 4، وفي [SUGGESTIONS.md](../suggestions/SUGGESTIONS.md).

### 0.1 القرارات المحسومة مع المالك (2026-11-29)

| # | البند | القرار |
|---|---|---|
| 1 | شكل الدرس | **الشكلان معاً:** درس لمرة واحدة بتاريخ، أو درس أسبوعي (أيام من الأسبوع بين تاريخين) تُفتح له جلسة في كل موعد. التصنيف يجمع الدروس في الحالتين |
| 2 | الجمهور | حلقات محدّدة، أو المعهد كله. ويُقبل طالب من خارج الجمهور بوسم «ضيف» |
| 3 | حالات الحضور | حاضر / متأخر / غائب / معذور، كتفقّد الحلقة. المسح يسجّل «حاضر» أو «متأخر» بحسب وقت الدرس وفترة السماح |
| 4 | من يسجّل | المدير والمشرف من دوريهما، والأستاذ بمفتاح «تسجيل حضور الدروس الجماعية» في بطاقته |
| 5 | الطباعة | بطاقات QR من التطبيق (PDF يعمل دون اتصال) ومن لوحة الويب، بالتصميم نفسه |
| 6 | إضافات | نقاط لحضور الدرس، وظهور السجلّ لولي الأمر والطالب، وتقارير حضور مطبوعة |
| 7 | خارج النطاق | إلغاء بطاقة مفقودة وإصدار رمز جديد، والمسح بكاميرا ويندوز، والإشعارات الفورية للدروس |

## 1. البنية

### 1.1 الجداول: في ملف المعهد، بـ`InstituteMigration`، وكلها تُزامَن

| الجدول | الأعمدة الأساسية |
|---|---|
| `lesson_categories` | `institute_id`, `name`, `color`, `sort_order`, `is_active`, `notes` |
| `lessons` | `institute_id`, `lesson_category_id?`, `title`, `presenter_name?`, `presenter_teacher_id?`, `location?`, `description?`, `audience` (`institute`\|`circles`), `schedule` (`once`\|`weekly`), `starts_on`, `ends_on?`, `weekdays`, `start_time?`, `end_time?`, `points?`, `is_active`, `created_by` |
| `lesson_circles` | `lesson_id`, `circle_id` (الجمهور حين `audience=circles`) |
| `lesson_sessions` | `lesson_id`, `session_date`, `status` (`draft`\|`completed`\|`locked`), `opened_by`, `completed_at`, `notes`. فريد على `(lesson_id, session_date)` |
| `lesson_attendances` | `lesson_session_id`, `student_id`, `status`, `late_minutes`, `method` (`scan`\|`search`\|`list`), `note`, `recorded_by`, `recorded_at`. فريد على `(session, student)` |

### 1.2 قواعد الحضور

- **الجمهور:** طلاب الحلقات المستهدفة الملتحقون يومَ الموعد، أو كل طلاب المعهد النشطين. ودرسُ المعهد كله يضمّ الطلاب بلا حلقة ما دام خيار «تضمين الطلاب بلا حلقات» (`lessons.include_unassigned`) مفعّلاً، وهو مفعّل افتراضياً ([12.7a](../checkpoints/CHECKPOINT-PHASE-12.7a.MD)).
- **المسح والبحث:** يُسجّلان «حاضر». إن جاء التسجيل بعد بداية الدرس بأكثر من فترة السماح (`AttendanceSettings::lateGraceMinutes`) صار «متأخر» مع عدد الدقائق.
- **«إنهاء الدرس»:** من لم يُسجَّل من الجمهور يصير «غائب»، أو «معذور» إن غطّى عذرٌ مقبول ذلك التاريخ.
- **النقاط:** تُحسب ولا تُخزَّن، كنقاط التفقّد. القيم الافتراضية في `institutes.settings['lessons']['points']`، ولكل درس أن يتجاوزها.

### 1.3 الصلاحيات

| الصلاحية | لمن |
|---|---|
| `lessons.manage` | الدروس والتصنيفات والتقارير: المدير |
| `lessons.attendance` | تسجيل الحضور: المدير والمشرف، والأستاذ عبر `teachers.can_take_lesson_attendance` |
| `student_cards.print` | طباعة بطاقات الطلاب: المدير والمشرف |

الميزة تُطفأ لكل معهد من مفتاح `lessons` في `tenancy.features`.

### 1.4 رمز QR

- **الصيغة:** `nuzuln://s/<students.uuid>`.
- **لماذا `uuid`:** فريد عالمياً، وموجود على كل جهاز بعد المزامنة، ولا يُخمَّن.
- **حقل الإدخال:** يقبل أيضاً رقم المعرّف، وما يكتبه قارئ باركود USB.

### 1.5 المزامنة

- **عمليات الدفع:** `lesson.session.open`، `lesson.attendance.take`، `lesson.session.complete`، `lesson.session.lock`. التسجيل يعمل دون اتصال.
- **الإدارة (الدروس والتصنيفات):** عبر REST `/admin/lessons/*` عند الاتصال، كالمكتبة. صفوفها تصل الأجهزة بالسحب.

## 2. المراحل الفرعية

تُفصَّل كل مرحلة في نقطة تفتيشها عند إغلاقها.

## 3. التحقق قبل إغلاق كل مرحلة فرعية

- `php artisan test --compact` بالتخطيطين `single` و`per_institute`، ثم `php artisan institutes:schema --check` و`vendor/bin/pint --dirty`.
- `melos gen`، واختبارات `mousqe_core` والتطبيق، وتجربة المحاكي مقابل خادم محلي للمراحل التي تمس التطبيق.
- نقطة تفتيش `CHECKPOINT-PHASE-12.N.MD`، وتحديث الجدول أعلاه.

## 4. الوثائق التي تتغيّر خلال المرحلة

| الوثيقة | ما يتغيّر |
|---|---|
| [ERD.md](../ERD.md) | جداول الدروس الخمسة |
| [API.md](../API.md) | `/admin/lessons/*`، و`/student/me/lessons`، و`/guardian/children/{student}/lessons`، وصلاحية الأستاذ الجديدة |
| [SYNC-PROTOCOL.md](../SYNC-PROTOCOL.md) | عمليات `lesson.*` والجداول المزامَنة |
| [APPS-FEATURES.md](../APPS-FEATURES.md) و[README.md](../../README.md) | الدروس الجماعية وبطاقات QR |
| [PLAN.md](../PLAN.md) | §9 صفوف المرحلة 12، و§10 البند 4 مُنفَّذ |
