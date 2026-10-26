<?php

namespace App\Enums;

/**
 * الطلابُ الذين يستهدفهم المسجدُ في طلب التسجيل: ذكورٌ أو إناث.
 */
enum RegistrationAudience: string
{
    case Male = 'male';
    case Female = 'female';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'ذكور',
            self::Female => 'إناث',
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
