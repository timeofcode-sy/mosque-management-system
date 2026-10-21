#!/bin/bash
# نشرُ نسخةٍ جديدة على Hostinger مع الاحتفاظ بآخر 5 إصدارات.
#
# الاستخدام:
#   DEPLOY_DOMAIN=$HOME/domains/nuzuln.com bash deploy-release.sh <اسم-الإصدار>
# يفترض أن ملفّات الإصدار رُفعت مسبقاً إلى $DEPLOY_DOMAIN/releases/<الاسم>/
set -euo pipefail

RELEASE_NAME="${1:?اسم الإصدار مطلوب}"
KEEP="${DEPLOY_KEEP_RELEASES:-5}"
DOMAIN="${DEPLOY_DOMAIN:-$HOME/domains/nuzuln.com}"

SHARED="$DOMAIN/shared"
RELEASES="$DOMAIN/releases"
APP_LINK="$DOMAIN/nuzuln"
NEW="$RELEASES/$RELEASE_NAME"
LOG_DIR="$SHARED/logs"
mkdir -p "$LOG_DIR" "$RELEASES"
LOG="$LOG_DIR/deploy.log"

exec >>"$LOG" 2>&1
echo "=== deploy $RELEASE_NAME $(date '+%F %T') ==="

PHP=""
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
if [ -x "$SCRIPT_DIR/php.sh" ]; then
    PHP="$(bash "$SCRIPT_DIR/php.sh")" || true
fi
if [ -z "${PHP:-}" ]; then
    for candidate in /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /usr/bin/php8.4 /usr/bin/php8.3 /usr/local/bin/php /usr/bin/php php; do
        if command -v "$candidate" >/dev/null 2>&1 && "$candidate" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null; then
            PHP="$(command -v "$candidate")"
            break
        fi
    done
fi
[ -n "${PHP:-}" ] || { echo "FAIL: لا توجد PHP 8.3+"; exit 1; }

[ -d "$NEW" ] || { echo "FAIL: لا يوجد $NEW"; exit 1; }
[ -f "$SHARED/.env" ] || { echo "FAIL: لا يوجد $SHARED/.env"; exit 1; }
[ -f "$SHARED/database.sqlite" ] || { echo "FAIL: لا يوجد $SHARED/database.sqlite"; exit 1; }
[ -d "$SHARED/storage" ] || { echo "FAIL: لا يوجد $SHARED/storage"; exit 1; }

cd "$NEW"
rm -f .env
ln -sfn ../../shared/.env .env
rm -f database/database.sqlite
ln -sfn ../../../shared/database.sqlite database/database.sqlite
if [ -L storage ]; then
    ln -sfn ../../shared/storage storage
else
    rm -rf storage
    ln -sfn ../../shared/storage storage
fi

chmod -R u+rwX,g+rwX "$SHARED/storage" 2>/dev/null || true
chmod u+rwX "$SHARED" || true

if [ ! -d vendor ]; then
    echo "composer install…"
    command -v composer >/dev/null || { echo "FAIL: composer"; exit 1; }
    composer install --no-dev --optimize-autoloader --no-interaction
fi

"$PHP" artisan migrate --force --no-interaction
[ -e public/storage ] || "$PHP" artisan storage:link --no-interaction
"$PHP" artisan optimize --no-interaction

ln -sfn "releases/$RELEASE_NAME" "$APP_LINK"
echo "current -> $(readlink "$APP_LINK")"

cd "$RELEASES"
mapfile -t ALL < <(ls -1dt */ 2>/dev/null | sed 's|/$||' || true)
COUNT="${#ALL[@]}"
if [ "$COUNT" -gt "$KEEP" ]; then
    for old in "${ALL[@]:$KEEP}"; do
        if [ "$old" = "$RELEASE_NAME" ]; then
            continue
        fi
        echo "prune: $old"
        rm -rf "$old"
    done
fi

echo "=== done $RELEASE_NAME $(date '+%F %T') ==="
