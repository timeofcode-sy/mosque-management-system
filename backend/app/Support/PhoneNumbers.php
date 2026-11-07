<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * أرقامُ الهاتف في الاستمارتين العامّتين: تُفهم مع دولتها، وتُحفظ بصيغةٍ دولية واحدة (+963…).
 *
 * والرقمُ المكتوب بعلامة + أو 00 يحمل دولته بنفسه فتُقدَّم على المختارة في القائمة.
 */
final class PhoneNumbers
{
    public const DEFAULT_COUNTRY = 'SY';

    /**
     * الصيغةُ الدولية للرقم، أو null إن لم يكن رقماً صحيحاً في دولته.
     */
    public static function e164(?string $number, mixed $country): ?string
    {
        if (blank($number)) {
            return null;
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $parsed = $util->parse($number, self::country($country));
        } catch (NumberParseException) {
            return null;
        }

        $e164 = $util->format($parsed, PhoneNumberFormat::E164);

        return $util->isValidNumber($parsed) || self::isSyrianMobileShape($e164) ? $e164 : null;
    }

    /**
     * دولةٌ من القائمة، وإلا فسوريا: حقلٌ لم يُرسَل أو عُبث به لا يُسقط الرسالة وحده.
     */
    public static function country(mixed $country): string
    {
        return is_string($country) && array_key_exists($country, config('phone_countries'))
            ? $country
            : self::DEFAULT_COUNTRY;
    }

    /**
     * جدولُ المكتبة لا يعرف 091 و092 و097، فلا يُردّ زائرٌ لأنّ مقدّمةَ مشغّله أحدثُ منه.
     */
    private static function isSyrianMobileShape(string $e164): bool
    {
        return preg_match('/^\+9639\d{8}$/', $e164) === 1;
    }
}
