<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * رمزُ التطبيق — نموذج Sanctum نفسُه، لكنّ «آخر استعمال» يُكتب مرّةً كلَّ عشر دقائق لا مع كل طلب.
 *
 * 🔑 Sanctum يحدّث `last_used_at` مع **كل** طلبٍ إلى الـ API: كتابةٌ في القاعدة لكل قراءة. وعلى SQLite
 * كاتبٌ واحد في اللحظة، فصار كلُّ طلبٍ ينتظر قفلَ الكتابة خلف الآخرين — كشفه اختبارُ الحمل (loadtest/):
 * عند خمسمئة مستخدمٍ متزامن قفز زمنُ كل الشاشات إلى ثلاث ثوانٍ والمعالجُ في ثلثه.
 *
 * ولا شيء يحتاج الدقيقةَ بعينها: صفحةُ الأجهزة تقرأ `sync_devices`، وانتهاءُ الرمز يُحسب من إنشائه.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    public const LAST_USED_RESOLUTION_SECONDS = 600;

    public function save(array $options = []): bool
    {
        if ($this->exists && array_keys($this->getDirty()) === ['last_used_at']) {
            $previous = $this->getOriginal('last_used_at');

            if ($previous !== null && $previous->diffInSeconds(now(), true) < self::LAST_USED_RESOLUTION_SECONDS) {
                $this->discardChanges();

                return true;
            }
        }

        return parent::save($options);
    }
}
