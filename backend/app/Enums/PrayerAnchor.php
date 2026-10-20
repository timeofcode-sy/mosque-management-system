<?php

namespace App\Enums;

/**
 * ما يُربط به طرفُ الدوام حين لا يكون ساعةً ثابتة: وقتُ صلاةٍ (أو الشروق) ذلك اليوم.
 */
enum PrayerAnchor: string
{
    case Fajr = 'fajr';
    case Sunrise = 'sunrise';
    case Dhuhr = 'dhuhr';
    case Asr = 'asr';
    case Maghrib = 'maghrib';
    case Isha = 'isha';

    public function label(): string
    {
        return match ($this) {
            self::Fajr => 'الفجر',
            self::Sunrise => 'الشروق',
            self::Dhuhr => 'الظهر',
            self::Asr => 'العصر',
            self::Maghrib => 'المغرب',
            self::Isha => 'العشاء',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
