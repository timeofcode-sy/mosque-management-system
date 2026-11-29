# نقطة تفتيش: المرحلة 12.1 · الدروس الجماعية على الخادم

**التاريخ:** 2026-11-29
**الفرع:** `feat/phase-12-lessons`
**النطاق:** `backend/`
**الخطة:** [PHASE-12-STAGES.MD](../phases/PHASE-12-STAGES.MD) §1

---

## الخلاصة

صار للخادم دروسٌ جماعية كاملة:
- **التصنيفاتُ والدروس:** الدرسُ لمرة واحدة أو أسبوعيّ، لحلقاتٍ بعينها أو للمعهد كلّه.
- **مواعيدُها وحضورُها:** بحالات تفقّد الحلقة الأربع.
- **التسجيلُ دون اتصال:** يدفعه الجهاز بأربع عملياتٍ جديدة في `sync/push`.
- **النقاط:** مصدرٌ سابع في مجموع الطالب.
- **الإدارة:** عبر REST لبرنامج الإدارة.
- **سجلُّ الطالب:** يقرؤه الطالب ووليّ أمره.

## 1. الجداول والنماذج

- **الترحيل:** `2026_11_29_100000_create_lesson_tables` (`InstituteMigration`، أوّلُ ترحيلٍ لملفّات المعاهد بعد خطّ الأساس). ينشئ خمسة جداول:
  - `lesson_categories`
  - `lessons`
  - `lesson_circles`
  - `lesson_sessions`
  - `lesson_attendances`

  ويضيف عموداً لصلاحية الأستاذ: `teachers.can_take_lesson_attendance` (مطفأٌ افتراضاً).
- **ترحيل الصلاحيات:** `2026_11_29_100100_add_lesson_permissions` (`CentralMigration`) يعيد بذر الصلاحيات.
- **النماذج:** `LessonCategory`، `Lesson` (فيه `occursOn` و`occurrencesBetween`)، `LessonCircle`، `LessonSession`، `LessonAttendance`. كلُّها `Syncable`، ولكلٍّ مصنعُه.
- **الأنواع:** `LessonAudience`، `LessonSchedule`، `AttendanceMethod` (`scan` | `search` | `list` | `completion`).
- **السجلّات:**
  - `InstituteRows::conditions`
  - `BackfillChangeLog::ORDER`
  - `ChangeLogPresenter::TABLES`
  - خطّا الأساس `central.sql` و`institute.sql` أُعيد توليدهما.

## 2. الصلاحيات

| الصلاحية | لمن |
|---|---|
| `lessons.manage` | المدير (بالنجمة) |
| `lessons.attendance` | المدير والمشرف، والأستاذ بمفتاح بطاقته (`Teacher::PERMISSIONS`) |
| `student_cards.print` | المدير والمشرف |

- **مفتاحُ الميزة:** `lessons` في `tenancy.features` يحجب الصلاحيتين الأوليين.
- **`/bootstrap`:** يحمل `institute.lessons` = `{enabled, points}`.

## 3. الأفعال والمزامنة

**الأفعال:**
- `SaveLessonCategory`
- `SaveLesson`: الحلقاتُ تُضاف وتُحذف صفّاً صفّاً فتصل الأجهزة.
- `OpenLessonSession`
- `TakeLessonAttendance`:
  - يُقبل أيُّ طالبٍ في المعهد («ضيف»).
  - المكتملُ يقبل التصحيح، والمقفلُ لا يقبل.
  - دقائقُ التأخّر من `LessonLate`.
- `CompleteLessonSession`: يكتب الغيابَ لمن لم يُسجَّل من الجمهور، أو «معذور» إن غطّاه عذرٌ مقبول.
- `LockLessonSession`

**الجمهور:** `LessonAudienceQuery`، بشروط كشف الحلقة نفسها.

**`SyncPush`:**

| العملية | الصلاحية |
|---|---|
| `lesson.session.open` | `lessons.attendance` |
| `lesson.attendance.take` | `lessons.attendance` |
| `lesson.session.complete` | `lessons.attendance` |
| `lesson.session.lock` | `lessons.manage` |

- لا تقيّدها حلقاتُ الأستاذ.
- الموعدُ يُصل بمعرّفه أو بمفتاحه الطبيعي (`lesson_uuid` + `session_date`)، ويُفتح إن لم يوجد.

## 4. REST والنقاط

**برنامج الإدارة:** `/admin/lessons` (صلاحية `lessons.manage`):
- النظرةُ العامة.
- الإعداد.
- CRUD التصنيفات والدروس، والمعرّفاتُ فيها uuid.

**الطالب ووليّ الأمر** (`StudentLessonsQuery`، و404 إن كانت الميزة مطفأة):
- `GET /student/me/lessons`
- `GET /guardian/children/{student}/lessons`

**النقاط:**
- `LessonSettings`: الافتراض `{present:2, late:1, excused:0, absent:0}`، ويتجاوزه كلُّ درس.
- مصدرٌ سابع `lessons` في `StudentPointsQuery`، وعمودٌ «الدروس» في تقرير نقاط الحلقة.

## 5. ما خالف الخطة

- **الدرسُ لمرة واحدة لا تُنشأ جلستُه عند حفظه:** تُفتح كالأسبوعي عند أوّل تسجيل، فيستوي الشكلان على الأجهزة.
- **`bacon/bacon-qr-code` بقيت اعتماديةً غير مباشرة** عبر Fortify، ولم تُضف إلى `composer.json`. إضافتُها تغيّر ملفّ القفل بلا حاجة.

## الاختبارات

- `tests/Feature/Lessons/LessonsTest.php` (10 اختبارات):
  - الحفظ والمواعيد.
  - الجمهور.
  - التسجيل من المزامنة بأستاذٍ مأذون لطالبٍ من خارج حلقته.
  - رفضُ الأستاذ غير المأذون والميزة المطفأة في `failed[]`.
  - التأخّر.
  - المقفلُ والمكتمل.
  - النقاط.
  - REST.
  - سجلُّ الطالب ووليّ الأمر.
- **مجموعةُ الخادم كاملة:** 1149 اختباراً ناجحاً، و`institutes:schema --check` يطابق.
