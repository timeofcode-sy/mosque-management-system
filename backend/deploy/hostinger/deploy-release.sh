#!/bin/bash
# يفعّل نسخةً رُفعت إلى releases/<الاسم>/ ويُبقي آخر 5 — يستدعيه .github/workflows/deploy-hostinger.yml.
#
#   DEPLOY_DOMAIN=$HOME/domains/nuzuln.com bash deploy-release.sh <اسم-الإصدار>
#
# بالترتيب، ويقف عند أوّل خطأ والموقعُ على نسخته السابقة:
#   ربطُ shared (.env والقاعدة والرفوعات) ← نسخةٌ احتياطية ← الترحيل ← optimize ← التبديل ← تنظيف القديم.
# المخرجاتُ في سجلّ GitHub Actions وفي shared/logs/deploy.log معاً.
set -euo pipefail

RELEASE_NAME="${1:?اسم الإصدار مطلوب}"
KEEP="${DEPLOY_KEEP_RELEASES:-5}"
DOMAIN="${DEPLOY_DOMAIN:-$HOME/domains/nuzuln.com}"

SHARED="$DOMAIN/shared"
RELEASES="$DOMAIN/releases"
APP_LINK="$DOMAIN/nuzuln"
NEW="$RELEASES/$RELEASE_NAME"
mkdir -p "$SHARED/logs" "$RELEASES"

# المخرجاتُ إلى السجلّ وإلى Actions معاً. لا `exec > >(tee …)`: يحتاج /dev/fd، وبيئةُ Hostinger
# المعزولة (CageFS) بلا /dev/fd فيسقط السكربت في سطره هذا. فيعيد السكربتُ تشغيلَ نفسه في أنبوبٍ عادي.
if [ -z "${DEPLOY_LOGGING:-}" ]; then
    set +e
    DEPLOY_LOGGING=1 bash "$0" "$@" 2>&1 | tee -a "$SHARED/logs/deploy.log"
    exit "${PIPESTATUS[0]}"
fi
echo "=== deploy $RELEASE_NAME $(date '+%F %T') ==="

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PHP="$(bash "$SCRIPT_DIR/php.sh")" || { echo "FAIL: لا توجد PHP 8.3 أو أحدث"; exit 1; }
echo "php: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

[ -d "$NEW" ] || { echo "FAIL: لا يوجد $NEW"; exit 1; }
[ -f "$SHARED/.env" ] || { echo "FAIL: لا يوجد $SHARED/.env"; exit 1; }
# الملفُّ شرطٌ على SQLite وحدها: بعد الانتقال إلى MySQL تبقى بياناتُ القاعدة في .env.
DB_DRIVER="$(sed -nE 's/^DB_CONNECTION=["'"'"']?([a-z]+).*/\1/p' "$SHARED/.env" | tail -1)"
DB_DRIVER="${DB_DRIVER:-sqlite}"
# المرحلة 11: per_institute = مركزيةٌ في shared/databases/central.sqlite وملفٌّ لكل معهد في shared/databases/institutes/
# (docs/per-institute-db/CUTOVER.md). مسارُهما مطلقٌ في .env، فلا رابطَ لهما داخل النسخة.
DB_LAYOUT="$(sed -nE 's/^DB_LAYOUT=["'"'"']?([a-z_]+).*/\1/p' "$SHARED/.env" | tail -1)"
DB_LAYOUT="${DB_LAYOUT:-single}"
echo "قاعدة البيانات: $DB_DRIVER · التخطيط: $DB_LAYOUT"
if [ "$DB_LAYOUT" = "per_institute" ]; then
    [ -f "$SHARED/databases/central.sqlite" ] || { echo "FAIL: لا يوجد $SHARED/databases/central.sqlite"; exit 1; }
    [ -d "$SHARED/databases/institutes" ] || { echo "FAIL: لا يوجد $SHARED/databases/institutes"; exit 1; }
elif [ "$DB_DRIVER" = "sqlite" ]; then
    [ -f "$SHARED/database.sqlite" ] || { echo "FAIL: لا يوجد $SHARED/database.sqlite"; exit 1; }
fi
[ -d "$SHARED/storage" ] || { echo "FAIL: لا يوجد $SHARED/storage"; exit 1; }
[ -d "$NEW/vendor" ] || { echo "FAIL: النسخة بلا vendor — تُبنى في GitHub Actions"; exit 1; }

CURRENT="$(readlink "$APP_LINK" 2>/dev/null || true)"
echo "الحالية: ${CURRENT:-لا شيء}"

cd "$NEW"
ln -sfn ../../shared/.env .env
if [ "$DB_LAYOUT" = "single" ] && [ "$DB_DRIVER" = "sqlite" ]; then
    ln -sfn ../../../shared/database.sqlite database/database.sqlite
fi
rm -rf storage
ln -sfn ../../shared/storage storage
chmod -R u+rwX,g+rwX "$SHARED/storage" 2>/dev/null || true
if [ "$DB_LAYOUT" = "per_institute" ]; then
    # كلُّ ملفٍّ يكتب -wal و-shm بجانبه: المجلّدان قابلان للكتابة.
    chmod -R u+rwX,g+rwX "$SHARED/databases" 2>/dev/null || true
elif [ "$DB_DRIVER" = "sqlite" ]; then
    chmod u+rw,g+rw "$SHARED/database.sqlite" 2>/dev/null || true
fi
# SQLite يكتب ملفّي -wal و-shm بجانب القاعدة: المجلّدُ نفسُه قابلٌ للكتابة.
chmod u+rwX "$SHARED"

# 🔴 كاشُ إعداداتٍ جاء مع الكود من تثبيتٍ آخر يحمل مسارَ قاعدته: لو بقي لرحّل artisan قاعدةَ ذلك
# التثبيت لا هذه (setup-demo.sh ينسخ نسخةَ الموقع إلى نسخة العرض). يُبنى من جديد في optimize أدناه.
rm -f bootstrap/cache/config.php bootstrap/cache/routes-*.php bootstrap/cache/events.php

# نسخةٌ قبل الترحيل: إن أفسد ترحيلٌ شيئاً فالرجوعُ إلى هذه لا إلى نسخة الليلة الماضية.
# ونسخةُ العرض بلا نسخ: بياناتُها تُولَّد من جديد كلَّ ليلة.
if grep -q '^NUZULN_DEMO=true' "$SHARED/.env"; then
    echo "نسخة العرض: بلا نسخة احتياطية"
else
    "$PHP" artisan mousqe:backup --no-interaction
fi

"$PHP" artisan migrate --force --no-interaction
# ملفُّ كلِّ معهد بعد المركزية. فشلُ ملفٍّ يوقف النشرَ هنا والموقعُ على نسخته السابقة (set -e).
if [ "$DB_LAYOUT" = "per_institute" ]; then
    "$PHP" artisan institutes:migrate --no-interaction
fi
"$PHP" artisan storage:link --force --no-interaction
"$PHP" artisan optimize --no-interaction

# التبديل: الرابطُ الجديد يُكتب بجانب القديم ثم يُنقل فوقه بخطوةٍ واحدة، فلا لحظةَ بلا موقع.
ln -sfn "releases/$RELEASE_NAME" "$APP_LINK.next"
mv -Tf "$APP_LINK.next" "$APP_LINK"

# ما كتبته النسخةُ السابقة بين الترحيل والتبديل يُرقَّم الآن، وإلا لم يره جهاز (SyncAuditCommand).
"$PHP" artisan sync:audit --no-interaction || echo "تنبيه: فحصُ المزامنة أبلغ عن خلل، راجع Sentry"
# 🔄 1.5.0 — تسجيلاتُ من خرج من حلقته تُنهى فوراً، لا في أوّل ليلة (RepairEnrollmentsCommand). وتكرارُه لا يغيّر شيئاً.
"$PHP" artisan enrollments:repair --no-interaction || echo "تنبيه: تعذّر إصلاحُ التسجيلات، ويُعاد ليلاً"
[ -n "$CURRENT" ] && [ "$CURRENT" != "releases/$RELEASE_NAME" ] && echo "$CURRENT" > "$SHARED/previous-release"
touch "$NEW"
echo "الآن: $(readlink "$APP_LINK")"

# التنظيف: الأحدثُ أولاً بوقت التفعيل (touch أعلاه)، ولا تُمسّ الحاليةُ ولا السابقةُ أبداً.
PREVIOUS="$(basename "$(cat "$SHARED/previous-release" 2>/dev/null || echo none)")"
# بلا `< <(…)` لِما سبق (/dev/fd)؛ والأسماءُ منقّاةٌ في Actions (A-Za-z0-9._-) فلا مسافاتَ تُقسَم عليها.
# shellcheck disable=SC2207
ALL=($(cd "$RELEASES" && ls -1dt -- */ 2>/dev/null | sed 's|/$||'))
for old in "${ALL[@]:$KEEP}"; do
    if [ "$old" = "$RELEASE_NAME" ] || [ "$old" = "$PREVIOUS" ]; then
        continue
    fi
    echo "حذف نسخة قديمة: $old"
    rm -rf -- "${RELEASES:?}/$old"
done

echo "=== done $RELEASE_NAME $(date '+%F %T') ==="
