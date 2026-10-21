#!/bin/bash
# يجهّز نسخة العرض (demo.nuzuln.com) مرّةً واحدة بجانب الموقع، بقاعدتها ومفتاحها وملفّاتها — docs/DEPLOYMENT.md §ج.
#
#   bash ~/domains/nuzuln.com/nuzuln/deploy/hostinger/setup-demo.sh [جذر-الويب-للنطاق-الفرعي]
#
# قبله: أضف demo.nuzuln.com في hPanel موقعاً مستقلاً، فيصير له مجلّدُه domains/demo.nuzuln.com/public_html.
# ثم يجري هذا:
#   1. demo.nuzuln.com/shared/: .env جديد بمفتاحٍ جديد و NUZULN_DEMO=true، وقاعدةٌ فارغة، وstorage.
#   2. releases/<اسم نسخة الموقع الحالية>/: نسخةٌ من كود الموقع الحيّ، ثم deploy-release.sh عليها.
#   3. demo:reset: ثلاثةُ معاهد وهمية.
#   4. جذرُ الويب للنطاق الفرعي رابطٌ إلى nuzuln/public (والقديمُ يُعاد تسميته لا يُحذف).
# وبعده يحدّثها كلُّ نشرٍ من GitHub مع الموقع وحده.
set -euo pipefail

MAIN="${MAIN_DOMAIN:-$HOME/domains/nuzuln.com}"
DEMO="${DEMO_DOMAIN:-$HOME/domains/demo.nuzuln.com}"
DOCROOT="${1:-$DEMO/public_html}"
URL="${DEMO_URL:-https://demo.nuzuln.com}"
PASSWORD="${DEMO_PASSWORD:-demo1234}"

fail() { echo "FAIL: $*"; exit 1; }

[ -f "$DEMO/shared/.env" ] && fail "نسخة العرض مجهّزة من قبل ($DEMO/shared/.env). التحديثُ بعدها من GitHub."
[ -L "$MAIN/nuzuln" ] || fail "لا يوجد $MAIN/nuzuln: انشر الموقع من GitHub أولاً."
[ -e "$DOCROOT" ] || fail "لا يوجد $DOCROOT. أضف demo.nuzuln.com في hPanel موقعاً مستقلاً، أو مرّر جذر الويب الذي أنشأه."

# جذرٌ داخل نسخةٍ من الموقع يُمحى مع أوّل نشر: hPanel يضع النطاقَ الفرعي أحياناً في public_html/<الاسم>.
case "$(cd "$DOCROOT" && pwd -P)" in
    */releases/*) fail "جذر الويب $DOCROOT داخل نسخةٍ من الموقع. احذف النطاق الفرعي وأضف demo.nuzuln.com موقعاً مستقلاً (Websites ← Add website)." ;;
esac

CURRENT="$(cd "$MAIN/nuzuln" && pwd -P)"
NAME="$(basename "$CURRENT")"
PHP="$(bash "$CURRENT/deploy/hostinger/php.sh")" || fail "لا توجد PHP 8.3 أو أحدث"
echo "الكود من: $CURRENT ($NAME) · php: $PHP"

echo "== shared"
mkdir -p "$DEMO/releases" "$DEMO/shared/logs" \
    "$DEMO/shared/storage/app/public" "$DEMO/shared/storage/app/private" "$DEMO/shared/storage/logs" \
    "$DEMO/shared/storage/framework/cache/data" "$DEMO/shared/storage/framework/sessions" "$DEMO/shared/storage/framework/views"
touch "$DEMO/shared/database.sqlite"

KEY="base64:$("$PHP" -r 'echo base64_encode(random_bytes(32));')"
cat > "$DEMO/shared/.env" <<EOF
APP_NAME=نزلاً
APP_ENV=production
APP_KEY=$KEY
APP_DEBUG=false
APP_URL=$URL
APP_TIMEZONE=Asia/Damascus
APP_LOCALE=ar
APP_FALLBACK_LOCALE=ar

DB_CONNECTION=sqlite
DB_JOURNAL_MODE=wal
DB_BUSY_TIMEOUT=5000
DB_SYNCHRONOUS=normal
DB_TRANSACTION_MODE=IMMEDIATE

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync

LOG_CHANNEL=single
LOG_LEVEL=warning
MAIL_MAILER=log
BACKUP_PATH=
FIREBASE_CREDENTIALS=

# نسخة العرض: بياناتٌ وهمية تُعاد كلَّ ليلة (demo:reset)، ودخولٌ بنقرة لكل دور بهذه الكلمة.
NUZULN_DEMO=true
NUZULN_DEMO_PASSWORD=$PASSWORD
EOF
chmod 600 "$DEMO/shared/.env"

echo "== releases/$NAME"
# الكودُ من الموقع الحيّ بلا روابطه إلى shared الموقع ولا كاشِ إعداداته (rsync-excludes.txt).
rsync -a --exclude-from="$CURRENT/deploy/hostinger/rsync-excludes.txt" "$CURRENT/" "$DEMO/releases/$NAME/"

echo "== تفعيل"
DEPLOY_DOMAIN="$DEMO" DEPLOY_KEEP_RELEASES=3 bash "$DEMO/releases/$NAME/deploy/hostinger/deploy-release.sh" "$NAME"

echo "== البيانات الوهمية (نحو دقيقتين)"
(cd "$DEMO/nuzuln" && "$PHP" artisan demo:reset --no-interaction)

echo "== جذر الويب"
if [ ! -L "$DOCROOT" ]; then
    mv "$DOCROOT" "$DOCROOT.hostinger-$(date +%Y%m%d%H%M%S)"
fi
ln -sfn "$DEMO/nuzuln/public" "$DOCROOT"
echo "$DOCROOT -> $(readlink "$DOCROOT")"

cat <<EOF

=== نسخة العرض جاهزة: $URL ===
بقي سطرٌ في hPanel ← Advanced ← Cron Jobs، كلَّ دقيقة (يعيد البيانات كلَّ ليلة في الرابعة):
  bash $DEMO/nuzuln/deploy/hostinger/artisan.sh schedule:run
وكلمة مرور حسابات العرض: $PASSWORD
EOF
