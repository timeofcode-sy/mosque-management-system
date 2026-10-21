# سجل إعداد النشر على Hostinger + GitHub

تاريخ البدء: 2026-10-21 · المنفِّذ: Cursor Agent

هذا الملف يسجّل **ما نُفِّذ فعلياً** على السيرفر والمستودع، خطوة بخطوة. ليس بديلاً عن [DEPLOYMENT.md](DEPLOYMENT.md).

## الهدف

1. ربط موقع `nuzuln.com` بالمستودع بحيث يُحدَّث من GitHub عند إصدار نسخة جديدة.
2. الاحتفاظ بآخر **5** نسخ كود على السيرفر للرجوع عند الحاجة.
3. عدم المساس بـ `.env` وقاعدة SQLite وملفات `storage/app/public`.

## بيانات السيرفر (مرجعية)

| البند                        | القيمة                                                                              |
| ---------------------------- | ----------------------------------------------------------------------------------- |
| SSH                          | `ssh -p 65002 u683697138@72.62.118.245`                                             |
| مفتاح الجهاز                 | `C:\Users\Alaa\.ssh\nuzuln_hostinger` (تعليق المفتاح العام: `nuzuln-deploy-claude`) |
| مسار التطبيق الحي            | `/home/u683697138/domains/nuzuln.com/nuzuln`                                        |
| `public_html`                | رابط رمزي → `…/nuzuln/public`                                                       |
| PHP في SSH                   | 8.5.11                                                                              |
| Composer                     | 2.9.8                                                                               |
| Git                          | 2.43.7                                                                              |
| Node على السيرفر             | غير متوفر → بناء الواجهة في GitHub Actions                                          |
| قبل التحويل                  | رفع بـ zip، **بدون** `.git`                                                         |
| فرع العمل المحلي عند الإعداد | `security/hardening-load-demo`                                                      |
| المستودع                     | `timeofcode-sy/mosque-management-system`                                            |

## الحالة قبل أي تغيير (فحص 2026-10-21)

- `.env` موجود (مفاتيح منها: `APP_`*, `DB_CONNECTION=sqlite`, `BACKUP_PATH`, …).
- `database/database.sqlite` ≈ 4.0M (آخر تعديل ظهر وقت الفحص).
- `vendor/` و`public/build/` موجودان.
- `storage/app/public`: `institutes`, `students`.
- نسخة احتياطية سابقة: `~/nuzuln-backups/mousqe-2026-10-21_020006.zip`.
- ملف قديم: `~/domains/nuzuln.com/nuzuln-server.zip` (~22M).

---

## السجل التنفيذي

### 1) اتصال SSH

- نجح بعد إضافة عنوان الـ VPN / المفتاح في hPanel.
- الأمر المستخدم من الجهاز: `ssh -i ~/.ssh/nuzuln_hostinger -p 65002 u683697138@72.62.118.245`

### 2) نسخة احتياطية قبل التحويل

- على السيرفر: `php artisan mousqe:backup`
- الناتج: `/home/u683697138/nuzuln-backups/mousqe-2026-10-22_001530.zip` (≈ 2.7 م.ب)

### 3) تحويل التخطيط إلى `shared` + `releases` (2026-10-21 ≈ 00:15 UTC+3)

- رُفع ثم شُغِّل: `~/bootstrap-shared-releases.sh 20261021-initial`
- النتيجة:
  - `…/shared/.env`
  - `…/shared/database.sqlite`
  - `…/shared/storage/`
  - `…/releases/20261021-initial/` ← كود التطبيق السابق
  - `…/nuzuln` → رابط رمزي إلى `releases/20261021-initial`
- `artisan about` بعد التحويل: Laravel 13.36 · production · `nuzuln.com` · Debug OFF
- نُسخ `deploy-release.sh` إلى `releases/20261021-initial/deploy/hostinger/`

### 4) ملفات أُضيفت في المستودع

| الملف                                                   | الغرض                                                                                                                    |
| ------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| `.github/workflows/deploy-hostinger.yml`                | عند **GitHub Release** (أو تشغيل يدوي): بناء PHP/JS ثم `rsync` إلى `releases/<وسم>/` وتشغيل السكربت مع الإبقاء على 5 نسخ |
| `backend/deploy/hostinger/bootstrap-shared-releases.sh` | تحويل لمرة واحدة (نُفِّذ على السيرفر)                                                                                    |
| `backend/deploy/hostinger/deploy-release.sh`            | تفعيل إصدار: ربط `shared`، migrate، optimize، prune لـ 5                                                                 |
| `docs/DEPLOYMENT-SETUP-LOG.md`                          | هذا السجل                                                                                                                |

### 5) مراجعة النشر وتحصينه (2026-10-22، Claude)

- **الاختبارات وفحص التنسيق قبل أي رفع**، وأيُّ فشلٍ يوقف النشر.
- **نسخة احتياطية قبل الترحيل** في `deploy-release.sh` (كان يرحّل بلا نسخة).
- **طلب الموقع فعلاً** بعد التبديل (`/up` و`/login`)، و**الرجوع التلقائي** إلى السابقة إن لم يُجب (`rollback.sh` الجديد).
- **التبديل بخطوةٍ واحدة** (`mv -T`)، والتنظيف لا يمسّ الحاليةَ ولا السابقة.
- **بصمة السيرفر مثبّتة** في سرّ `HOSTINGER_KNOWN_HOSTS` بدل قبول أيّ بصمة.
- **أنماط استبعاد rsync مثبّتة بالجذر** (`/storage/` لا `storage/`).
- **المخرجات في سجلّ Actions** أيضاً لا في ملفّ السيرفر وحده.
- `bootstrap-shared-releases.sh` يدمج ملف `-wal` قبل نسخ القاعدة. نسختُه التي نُفّذت في 2026-10-21 لم تفعل؛ والتحقّق في الخطوة 1 أدناه.
- جُرّبت السكربتات على محاكاةٍ للسيرفر في لينكس: سبعة إصدارات، والتنظيف، والرجوع مرّتين، وترحيلٌ فاشل يُبقي القديم.

### 6) ما بقي على صاحب المشروع

انظر الخطوات في DEPLOYMENT.md §ب.9: مفتاح نشر جديد، والأسرار الخمسة، وإضافات `.env`، ثم أوّل نشر.
