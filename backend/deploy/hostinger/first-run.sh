#!/bin/bash
# أولُ تشغيلٍ على Hostinger بلا SSH: يُستدعى من مهمّة Cron مؤقّتة كلَّ دقيقة، ويعمل مرّةً واحدة.
# المشروع مفكوكٌ في domains/<النطاق>/nuzuln بجانب public_html. لإعادة التشغيل احذف storage/deploy-first-run.done.
#
#   bash /home/<مستخدم>/domains/nuzuln.com/nuzuln/deploy/hostinger/first-run.sh
APP="$(cd "$(dirname "$0")/../.." && pwd)"
DOMAIN="$(dirname "$APP")"
DONE="$APP/storage/deploy-first-run.done"
LOG="$APP/storage/logs/deploy.log"

[ -f "$DONE" ] && exit 0
touch "$DONE"
mkdir -p "$APP/storage/logs"
exec >>"$LOG" 2>&1

# نسخةٌ من السجلّ في المجلّد العام باسمٍ لا يُخمَّن، يقرؤه المطوّر من المتصفّح؛ وتُحذف بعد الإعداد.
publish_log() {
    if [ -f "$APP/deploy/hostinger/log-token" ]; then
        cp "$LOG" "$APP/public/_deploy-$(cat "$APP/deploy/hostinger/log-token").txt"
    fi
}
trap publish_log EXIT

echo "=== first-run $(date '+%F %T') · $(whoami) · $APP"
PHP="$(bash "$APP/deploy/hostinger/php.sh")" || { echo "FAIL: لا توجد PHP 8.3 أو أحدث"; exit 1; }
echo "php: $PHP · $("$PHP" -r 'echo PHP_VERSION;')"
"$PHP" -m | tr '\n' ' ' | grep -oE 'pdo_sqlite|sqlite3|intl|zip|mbstring|fileinfo' | tr '\n' ' '; echo

cd "$APP" || exit 1
chmod -R u+rwX,g+rwX storage bootstrap/cache database

# جذرُ الموقع = nuzuln/public. القديمُ يُعاد تسميته لا يُحذف.
if [ -d "$DOMAIN/public_html" ] && [ ! -L "$DOMAIN/public_html" ]; then
    mv "$DOMAIN/public_html" "$DOMAIN/public_html.old-$(date +%Y%m%d%H%M%S)"
    echo "public_html القديم أُعيدت تسميته"
fi
[ -L "$DOMAIN/public_html" ] || ln -s "$APP/public" "$DOMAIN/public_html"
echo "public_html -> $(readlink "$DOMAIN/public_html")"

"$PHP" artisan migrate --force --no-interaction && echo "migrate: ok" || echo "FAIL: migrate"
# نسخةُ العرض (demo.nuzuln.com) تُملأ ببياناتها الوهمية؛ والأمرُ يرفض العمل على غيرها.
if grep -q '^NUZULN_DEMO=true' .env 2>/dev/null; then
    "$PHP" artisan demo:reset --no-interaction && echo "demo: ok" || echo "FAIL: demo"
fi
[ -e public/storage ] || "$PHP" artisan storage:link --no-interaction
"$PHP" artisan optimize --no-interaction && echo "optimize: ok" || echo "FAIL: optimize"
"$PHP" artisan about --only=environment,drivers 2>&1 | head -30
echo "=== done $(date '+%F %T')"
