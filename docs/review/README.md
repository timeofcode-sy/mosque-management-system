# Review pack · حزمةُ المراجعة

Reports on the system and its database, for human review. Generated from the code by
`python -I scripts/review/generate_review.py` (migrations on a scratch SQLite, nothing touches the real
database); rerun it after a schema change. Each document comes in **English** (`.en`) and in
**English with Arabic notes and translations** (`.en-ar`), as HTML and PDF.

تقاريرُ عن النظام وقاعدة بياناته للمراجعة البشرية، مولَّدةٌ من الكود نفسه (هجراتٌ على قاعدة SQLite مؤقتة، فلا تُمسّ
القاعدةُ الحقيقية)، ويُعاد توليدُها بعد أيّ تغييرٍ في المخطّط بالأمر أعلاه. لكلّ مستندٍ نسختان: **إنجليزية**،
و**إنجليزية مع شرحٍ وترجماتٍ بالعربية**، بصيغتي HTML وPDF.

| File · الملف | Contents · المحتوى |
|---|---|
| `system-overview.en.pdf` · `system-overview.en-ar.pdf` | What Nuzuln is, architecture, roles × permissions matrix, modules, API surface, offline sync, scheduled jobs, release · النظامُ ومعماريتُه ومصفوفةُ الأدوار والصلاحيات والوحداتُ والـAPI والمزامنةُ والمهامُّ المجدولة والإصدار |
| `database-report.en.pdf` · `database-report.en-ar.pdf` | Data dictionary: every table by domain, its purpose, columns (type, null, default, keys, references), indexes, with the domain's diagram · قاموسُ البيانات: كلُّ جدولٍ بمجاله وغرضه وأعمدته ومفاتيحه وفهارسه مع مخطّط المجال |
| `erd/ERD.en.pdf` · `erd/ERD.en-ar.pdf` | The ERDs: an overview by domain, then one diagram per domain (A3 landscape) · مخطّطاتُ الكيانات والعلاقات: نظرةٌ عامّة ثم مخطّطٌ لكلّ مجال |
| `erd/en/*.svg|png` · `erd/en-ar/*.svg|png` | Each diagram as an image (the `en-ar` ones label every column in Arabic) · كلُّ مخطّطٍ صورةً مستقلّة، وفي `en-ar` تسميةٌ عربية لكلّ عمود |

The written parts (table purposes, Arabic labels, domain split, narrative) live in
`scripts/review/catalog.py` and `scripts/review/narrative.py`; the generator refuses to run if a table or
column in the schema is missing from the catalog.
