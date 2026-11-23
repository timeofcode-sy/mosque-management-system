# نقطة تفتيش: المرحلة 11.2d · التخطيط `per_institute` في CI

**التاريخ:** 2026-11-23
**الفرع:** `feat/phase-11-saas`
**النطاق:** `.github/workflows/ci.yml` و`backend/tests/Concerns/UsesInstituteFiles.php`
**الخطة:** [PHASE-11-STAGES.MD](../phases/PHASE-11-STAGES.MD) §11.2

---

## 1. ما كان قائماً

اختبارات التخطيط `per_institute` تضبط تخطيطها بنفسها على ملفات مؤقتة (Trait `UsesInstituteFiles`)، فهي **جزء من المجموعة العادية**. لذلك يشغّلها CI أصلاً في المسارين:
- `ci.yml` على SQLite.
- `mysql-tests.yml` على MySQL 8.4، وتعمل فيه أيضاً لأنها تحوّل الاتصال الافتراضي إلى SQLite بنفسها.

**لماذا لا تُشغَّل المجموعة كاملة بتخطيط `per_institute`:** اختباراتها (1029) مبنية على `RefreshDatabase` بقاعدة في الذاكرة، ولا تُلحق قاعدة بقاعدة في الذاكرة. والبديل اختبارات طرف لطرف تمسح كل صفحة وكل نقطة في هذا التخطيط (`PerInstituteRouteSweepTest`)، وتغطي المسارات بالتفصيل (11.2b و11.2c).

## 2. ما أُضيف إلى `ci.yml`

| الخطوة | لماذا |
|---|---|
| `Per-institute schema baselines`: `php artisan institutes:schema --check` | ترحيل جديد بلا تحديث خطّي الأساس يُخرج ملف معهد جديد بمخطّط قديم. والفشل هنا باسمه، قبل الاختبارات |
| `Tests (per-institute layout)`: المرشِّح `PerInstitute\|InstituteDatabase\|InstituteSchema\|InstituteMembership\|InstituteScopeDatabaseWiring` | 53 اختباراً في خطوة باسمها، فيُرى فشل التخطيط وحده في واجهة Actions لا ضائعاً بين ألف اختبار |

تتكرّر هذه الاختبارات في خطوة `Tests` العامة. الثمن نحو 25 ثانية، وهو مقبول لوضوح الفشل.

## 3. إصلاح قابلية النقل

`UsesInstituteFiles` كان يحذف ملفاته بـ`glob(…, GLOB_BRACE)`، والعلَم غائب عن بعض أنظمة لينكس (musl/Alpine). صار الحذف تكرارياً بـ`scandir`. وتحقّقتُ أن المجلدات المؤقتة لا تبقى بعد التشغيل.

## 4. التحقق

- المرشِّح يختار 53 اختباراً، وكلها تنجح محلياً (ويندوز).
- **لم يُشغَّل على GitHub Actions بعد.** يشتغل مع أول دفع للفرع أو وسم `apps-v`.
