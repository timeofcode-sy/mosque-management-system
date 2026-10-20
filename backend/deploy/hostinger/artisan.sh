#!/bin/bash
# ‏artisan بنسخة PHP الصحيحة — لمهامّ Cron في hPanel حين لا يتاح SSH:
#   bash /home/<مستخدم>/domains/nuzuln.com/nuzuln/deploy/hostinger/artisan.sh schedule:run
APP="$(cd "$(dirname "$0")/../.." && pwd)"
PHP="$(bash "$APP/deploy/hostinger/php.sh")" || { echo "لا توجد PHP 8.3 أو أحدث" >&2; exit 1; }
cd "$APP" && exec "$PHP" artisan "$@"
