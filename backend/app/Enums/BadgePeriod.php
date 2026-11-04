<?php

namespace App\Enums;

enum BadgePeriod: string
{
    case Week = 'week';
    case Month = 'month';
    case Course = 'course';

    public function label(): string
    {
        return match ($this) {
            self::Week => 'الأسبوع',
            self::Month => 'الشهر',
            self::Course => 'الدورة',
        };
    }

    /**
     * «هذا الأسبوع» · «هذا الشهر» · «هذه الدورة» — لنصّ الإشعار وجدار الشرف.
     */
    public function phrase(): string
    {
        return match ($this) {
            self::Week => 'هذا الأسبوع',
            self::Month => 'هذا الشهر',
            self::Course => 'هذه الدورة',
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
