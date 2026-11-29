# نقطة تفتيش: المرحلة 12.3 · الدروس الجماعية في `mousqe_core`

**التاريخ:** 2026-11-29
**الفرع:** `feat/phase-12-lessons`
**النطاق:** `packages/mousqe_core/`
**الخطة:** [PHASE-12-STAGES.MD](../phases/PHASE-12-STAGES.MD)

---

## المخزن (drift 13 ⇒ 14)

- **جداول من الخادم:** `lesson_categories`، `lessons`، `lesson_circles`، `lesson_sessions`، `lesson_attendances` (`db/tables/lessons_table.dart`). ومعها عمودُ `teachers.can_take_lesson_attendance`.
- **طبقتان محليتان:** `local_lesson_sessions` (موعدٌ فُتح أو أُنهي على الجهاز)، و`local_lesson_attendances` (حضورٌ سُجّل عليه). تبقيان عند `clearSynced` كمسودّات التفقّد.
- **ثلاثةُ فهارس للقراءة.**
- **الترقية:** تنشئ الجداول وتعيد السحبَ من أوّله، لأن صفوف الدروس وصلت قبلها وأُسقطت.
- **`SyncPayloadApplier`:** حالاتُ الجداول الخمسة، ومداخلُها في `_tableFor`.

## `LessonRepository`

| الطريقة | ما تفعله |
|---|---|
| `loadLessons` / `watchLessons` | الدروسُ بتصنيفاتها وحلقاتها (`LessonView.occursOn` نظيرُ الخادم) |
| `loadDay` / `watchDay` | دروسُ يومٍ بعدد الجمهور والمسجَّلين والحاضرين |
| `loadSession` / `watchSession` | كشفُ الموعد: الجمهورُ (بشروط `LessonAudienceQuery`) والضيوف، المسودّةُ فوق ما حسمه الخادم |
| `search` | طلابُ المعهد النشطون بالاسم (`ArabicSearch.rank`) أو ببادئة رقم المعرّف، بحلقاتهم |
| `studentByCode` | صاحبُ رمز البطاقة أو رقم المعرّف التامّ |
| `record` | حاضرٌ، أو متأخّرٌ بعد وقت الدرس وفترة السماح (`lessonLateMinutes`). والمسجَّلُ حاضراً من قبل يعود `repeated` بلا كتابة |
| `setStatus` | تبديلُ الحال من القائمة |
| `complete` | يصفّ `lesson.session.complete`، ويكتب محلياً الغيابَ أو العذرَ لمن بقي من الجمهور، فيُرى الدرسُ منتهياً بلا شبكة |
| `clearSettledDrafts` | يُستدعى مع مسودّات التفقّد بعد كل مزامنةٍ أفرغت الطابور |
| `points` / `pointsIn` | نقاطُ الدروس، نظيرُ `StudentPointsQuery::lessonPoints` |

**عملياتُ الطابور:** `lesson.session.open` (مرّةً لكل موعد)، و`lesson.attendance.take`، و`lesson.session.complete`. تحمل كلُّها `lesson_uuid` و`session_date`.

## غيرُها

- **`support/student_qr.dart`:** `parseStudentQr` و`studentQrPayload` و`lessonLateMinutes`.
- **`BootstrapSnapshot`:** صار فيه `lessonsEnabled` و`lessonPoints`.
- **تقريرُ النقاط المحلي:** فيه عمودٌ سابع `lessons` (`PointsReportRow.lessons`، يدخل المجموع)، و`loadPointsReport(lessonPoints:)`.

## الاختبارات

`test/lesson_repository_test.dart` (5 اختبارات):
- الموعدُ الأسبوعي والجمهور.
- المسحُ أوف-لاين والتكرار والضيف والتأخّر وترتيبُ الطابور.
- الإنهاءُ بالغياب والعذر.
- المسودّةُ تحت ما حسمه الخادم، والنقاط.
- رمزُ البطاقة ورقمُ المعرّف والبحث.

مجموعةُ الحزمة كاملة: 317 اختباراً ناجحاً، و`flutter analyze` نظيف.
