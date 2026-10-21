#!/bin/bash
# تحويلُ التثبيت الحالي (مجلّد nuzuln واحد) إلى:
#   shared/   ← .env + database.sqlite + storage
#   releases/<ختم>/  ← نسخة الكود الحالية
#   nuzuln → releases/<ختم>
# يُشغَّل مرّةً واحدة عبر SSH. لا يمسح البيانات.
set -euo pipefail

DOMAIN="${DEPLOY_DOMAIN:-$HOME/domains/nuzuln.com}"
APP="$DOMAIN/nuzuln"
SHARED="$DOMAIN/shared"
RELEASES="$DOMAIN/releases"
STAMP="${1:-$(date +%Y%m%d-%H%M%S)-initial}"

echo "DOMAIN=$DOMAIN STAMP=$STAMP"

[ -d "$APP" ] || { echo "FAIL: لا يوجد $APP"; exit 1; }
[ ! -d "$SHARED" ] || { echo "FAIL: $SHARED موجود مسبقاً — أُلغي لتجنّب التكرار"; exit 1; }

PHP=""
for candidate in /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /usr/bin/php8.4 /usr/bin/php8.3 /usr/local/bin/php /usr/bin/php php; do
    if command -v "$candidate" >/dev/null 2>&1 && "$candidate" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null; then
        PHP="$(command -v "$candidate")"
        break
    fi
done
[ -n "$PHP" ] || { echo "FAIL: PHP"; exit 1; }

cd "$APP"
echo "backup…"
"$PHP" artisan mousqe:backup --no-interaction || echo "WARN: backup failed (نواصل)"

mkdir -p "$SHARED" "$RELEASES" "$SHARED/logs"

echo "نقل البيانات المشتركة…"
cp -a .env "$SHARED/.env"
# ما في ملف -wal لم يُدمج بعد في القاعدة: يُدمج أولاً، وإلا نُسخت القاعدةُ ناقصةً آخرَ ما كُتب فيها.
"$PHP" -r '$db = new PDO("sqlite:database/database.sqlite"); $db->exec("PRAGMA busy_timeout = 10000"); var_dump($db->query("PRAGMA wal_checkpoint(TRUNCATE)")->fetch(PDO::FETCH_NUM));'
cp -a database/database.sqlite "$SHARED/database.sqlite"
for side in database/database.sqlite-wal database/database.sqlite-shm; do
    [ -s "$side" ] && cp -a "$side" "$SHARED/$(basename "$side")"
done
cp -a storage "$SHARED/storage"

echo "نقل التطبيق إلى releases/$STAMP…"
# إن كان nuzuln رابطاً رمزياً مسبقاً نتوقف
if [ -L "$APP" ]; then
    echo "FAIL: $APP رابط رمزي مسبقاً"
    exit 1
fi
mv "$APP" "$RELEASES/$STAMP"
ln -sfn "releases/$STAMP" "$APP"

cd "$RELEASES/$STAMP"
rm -f .env
ln -sfn ../../shared/.env .env
rm -f database/database.sqlite
ln -sfn ../../../shared/database.sqlite database/database.sqlite
rm -rf storage
ln -sfn ../../shared/storage storage

"$PHP" artisan storage:link --force --no-interaction 2>/dev/null || "$PHP" artisan storage:link --no-interaction || true
"$PHP" artisan about --only=environment 2>&1 | head -20 || true

echo "public_html -> $(readlink "$DOMAIN/public_html" 2>/dev/null || echo '?')"
echo "nuzuln -> $(readlink "$APP")"
echo "=== bootstrap ok ==="
