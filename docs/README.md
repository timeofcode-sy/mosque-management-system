# وثائق نزلاً

فهرسُ ما في هذا المجلّد، مقسوماً بمن يقرؤه. والبدايةُ لمن لا يعرف النظام:
[README المستودع](../README.md) ثم [ARCHITECTURE.md](ARCHITECTURE.md).

## التشغيل والإصدارات

| الملف | ما فيه |
|---|---|
| [DEPLOYMENT.md](DEPLOYMENT.md) | التشغيلُ محلياً على شبكة المسجد أو على الاستضافة، ونسخةُ العرض `demo.nuzuln.com`، والجدولة، والنسخ الاحتياطي، وتصديرُ التطبيقات |
| [APP-UPDATES.md](APP-UPDATES.md) | نشرُ إصدارٍ من اللوحة ليصل الأجهزةَ ويُثبَّت من داخل التطبيق — اختياريّاً أو إلزاميّاً — ومفتاحُ التوقيع |
| [UNIFIED-APP-1.3.0.md](UNIFIED-APP-1.3.0.md) | 🔄 1.3.0: تطبيقٌ واحد لكل الصفات على أندرويد وويندوز — ما نُفّذ، وترحيلُ ويندوز، وتدقيقُ الأمان والاختبارات، وما بقي |
| [VERSION.md](VERSION.md) | سجلُّ كلِّ نسخةٍ خرجت: الإصدارُ والبيتا ورقمُ البناء وأبرزُ التغييرات — يكتبه `scripts/export-apps.ps1` |
| [REQUIREMENTS.md](REQUIREMENTS.md) | المتطلباتُ التشغيلية لكل برنامج — تخرج مع كل تصدير في مجلّد النسخة |
| [IMPORT.md](IMPORT.md) | ضمُّ معهدٍ ببياناته القديمة من مصنّف Excel وتصديرُه بالبنية نفسها |
| [mysql-migration/](mysql-migration/REPORT.md) | الانتقالُ إلى MySQL: ما أُنجز في 1.2.4، وما بقي، والخطواتُ من طرفك وخطةُ الرجوع |
| [SECURITY.md](SECURITY.md) | حماياتُ النظام، والثغراتُ المكتشفة وحالُها، وما بقي مفتوحاً |
| [load-test/](load-test/index.html) | اختبارُ الحمل بـ k6: كم مستخدماً متزامناً يحتمل الخادم، ومخطّطاتُه — أدواتُه في [`loadtest/`](../loadtest/README.md) |

## المرجع التقني

| الملف | ما فيه |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | البنية: الخادمُ والتطبيقاتُ والحزمُ المشتركة وكيف تتكلّم |
| [ERD.md](ERD.md) | نموذجُ البيانات — الجداولُ وعلاقاتُها |
| [API.md](API.md) | عقدُ `/api/v1`: النقاطُ وحرّاسُها وأشكالُ الاستجابة ورموزُ الأخطاء |
| [SYNC-PROTOCOL.md](SYNC-PROTOCOL.md) | المزامنةُ أوف-لاين: الطابور، `sync/pull` و`sync/push`، والتعارضات |
| [CLIENTS.md](CLIENTS.md) | ما يفعله كلُّ تطبيقٍ وما يقرؤه من الخادم |
| [parity/](parity/README.md) | ما في الموقع وما في التطبيق لكل دور، وخطةُ توحيدهما |
| [APPS-FEATURES.md](APPS-FEATURES.md) | مزايا التطبيقات شاشةً شاشة لكل دور |
| [DESIGN-SYSTEM.md](DESIGN-SYSTEM.md) | هويةُ «نزلاً» v3 في الويب وFlutter: الرموزُ والسمتان والخطوطُ والمكوّنات |

## الخطة وتاريخها

| الملف | ما فيه |
|---|---|
| [PLAN.md](PLAN.md) | الخطةُ العامة وحالةُ كل مرحلة وسجلُّ تغييراتها |
| [phases/](phases/) | خطةُ العمل المفصَّلة لكل مرحلةٍ قُسِّمت مراحلَ فرعية — **خططٌ لا توثيقُ منفَّذ** |
| [checkpoints/](checkpoints/) | نقطةُ تفتيشٍ لكل مرحلةٍ منفَّذة: ما بُني، ولماذا، وما يحرسه من اختبارات |
| [suggestions/](suggestions/) | اقتراحاتٌ للنقاش قبل أن تدخل الخطة: [حجمُ التطبيقات وتطويرُها](suggestions/SUGGESTIONS.md) · [تقييمُ المزامنة وقرارُ قاعدة البيانات](suggestions/SYNC-DATABASE-EVALUATION.md) |

### المراحل

| المرحلة | الخطة | نقاط التفتيش |
|---|---|---|
| 1 – 4 | — | [1](checkpoints/CHECKPOINT-PHASE-1.MD) · [2](checkpoints/CHECKPOINT-PHASE-2.MD) · [3](checkpoints/CHECKPOINT-PHASE-3.MD) · [4](checkpoints/CHECKPOINT-PHASE-4.MD) · [4.5](checkpoints/CHECKPOINT-PHASE-4.5.MD) · [4.6](checkpoints/CHECKPOINT-PHASE-4.6.MD) · [4.7](checkpoints/CHECKPOINT-PHASE-4.7.MD) |
| 5 | [PHASE-5-STAGES](phases/PHASE-5-STAGES.MD) | [5.1](checkpoints/CHECKPOINT-PHASE-5.1.MD) · [5.2](checkpoints/CHECKPOINT-PHASE-5.2.MD) · [5.3](checkpoints/CHECKPOINT-PHASE-5.3.MD) · [5.4](checkpoints/CHECKPOINT-PHASE-5.4.MD) |
| 6 | [PHASE-6-STAGES](phases/PHASE-6-STAGES.MD) | [6.1](checkpoints/CHECKPOINT-PHASE-6.1.MD) · [6.2](checkpoints/CHECKPOINT-PHASE-6.2.MD) · [6.3](checkpoints/CHECKPOINT-PHASE-6.3.MD) · [6.4](checkpoints/CHECKPOINT-PHASE-6.4.MD) · [6.5](checkpoints/CHECKPOINT-PHASE-6.5.MD) · [6.6](checkpoints/CHECKPOINT-PHASE-6.6.MD) |
| 7 | [PHASE-7-STAGES](phases/PHASE-7-STAGES.MD) | [7.1](checkpoints/CHECKPOINT-PHASE-7.1.MD) · [7.2](checkpoints/CHECKPOINT-PHASE-7.2.MD) · [7.3](checkpoints/CHECKPOINT-PHASE-7.3.MD) · [7.4](checkpoints/CHECKPOINT-PHASE-7.4.MD) |
| 8 | [PHASE-8-STAGES](phases/PHASE-8-STAGES.MD) | [8.1](checkpoints/CHECKPOINT-PHASE-8.1.MD) · [8.2](checkpoints/CHECKPOINT-PHASE-8.2.MD) |
| 9 | [PHASE-9-STAGES](phases/PHASE-9-STAGES.MD) | [9.1](checkpoints/CHECKPOINT-PHASE-9.1.MD) · [9.2](checkpoints/CHECKPOINT-PHASE-9.2.MD) |

## وثائقُ خارج هذا المجلّد

تبقى بجانب ما تصفه:

| الملف | ما فيه |
|---|---|
| [apps/nuzuln/README.md](../apps/nuzuln/README.md) · [NEXT-STEPS.md](../apps/nuzuln/NEXT-STEPS.md) | تطبيقُ «نزلاً» للهاتف وخطواتُه التالية |
| [design/README.md](../design/README.md) | رموزُ الهوية ومولِّداتُها |
| [packages/nuzul_ui/README.md](../packages/nuzul_ui/README.md) | نظامُ التصميم في Flutter |
| [backend/AGENTS.md](../backend/AGENTS.md) | قواعدُ العمل في الخادم (Laravel Boost) |

## اصطلاحاتُ الكتابة

- بالعربية، والأرقامُ **لاتينية** (0–9) في كل مكان، والمعرّفاتُ والأوامرُ في `code`.
- الجداولُ بفاصل `|---|` بلا مسافات، والفقراتُ أسطرٌ طويلة لا تُكسر — قواعدُ `markdownlint` في
  [`.markdownlint.jsonc`](../.markdownlint.jsonc) على هذا.
- نقطةُ تفتيشٍ جديدة في `checkpoints/` باسم `CHECKPOINT-PHASE-<المرحلة>.MD`، وخطةُ مرحلةٍ في
  `phases/` باسم `PHASE-<المرحلة>-STAGES.MD`.
