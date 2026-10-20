#!/bin/bash
# يطبع مسارَ PHP 8.3 أو أحدث على Hostinger. بيئةُ Cron فقيرةٌ في PATH، و`php` فيها قد يكون نسخةً أقدم
# مما اختير في hPanel؛ فنجرّب المسارات المعروفة من الأحدث.
for candidate in /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /usr/bin/php8.4 /usr/bin/php8.3 /usr/local/bin/php /usr/bin/php php; do
    if command -v "$candidate" >/dev/null 2>&1 && "$candidate" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null; then
        command -v "$candidate"
        exit 0
    fi
done
exit 1
