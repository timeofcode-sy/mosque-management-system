#!/bin/bash
# يعيد الموقع إلى النسخة التي سبقت آخر نشر (shared/previous-release) — يدوياً، أو من GitHub Actions
# إن لم يُجب الموقع بعد التبديل.
#
#   bash ~/domains/nuzuln.com/nuzuln/deploy/hostinger/rollback.sh            # إلى السابقة
#   bash ~/domains/nuzuln.com/nuzuln/deploy/hostinger/rollback.sh <الاسم>    # إلى نسخةٍ بعينها
#
# الكودُ وحده يرجع: الترحيلاتُ تبقى (وكلُّها إضافةٌ لا حذف)، والقاعدةُ قبلها في نسخة deploy-release.sh الاحتياطية.
set -euo pipefail

DOMAIN="${DEPLOY_DOMAIN:-$HOME/domains/nuzuln.com}"
SHARED="$DOMAIN/shared"
APP_LINK="$DOMAIN/nuzuln"

TARGET="${1:-$(basename "$(cat "$SHARED/previous-release" 2>/dev/null || true)")}"
[ -n "$TARGET" ] || { echo "FAIL: لا نسخةَ سابقة مسجّلة — مرّر اسمها: ls $DOMAIN/releases"; exit 1; }
[ -d "$DOMAIN/releases/$TARGET" ] || { echo "FAIL: لا يوجد $DOMAIN/releases/$TARGET"; exit 1; }

FROM="$(readlink "$APP_LINK")"
ln -sfn "releases/$TARGET" "$APP_LINK.next"
mv -Tf "$APP_LINK.next" "$APP_LINK"
echo "$FROM" > "$SHARED/previous-release"

echo "=== rollback $(date '+%F %T'): $FROM -> releases/$TARGET ===" | tee -a "$SHARED/logs/deploy.log"
