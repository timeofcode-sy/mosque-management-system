<?php

namespace App\Enums;

/**
 * النطاق الذي يتنافس فيه الطلاب على شارة أوائل الفترة.
 *
 * المستوى هو `circles.level` (ابتدائي، إعدادي…): طالبُ الإعدادي لا يُقاس بطالب التمهيدي.
 */
enum BadgeScope: string
{
    case Circle = 'circle';
    case Level = 'level';
    case Institute = 'institute';

    public function label(): string
    {
        return match ($this) {
            self::Circle => 'الحلقة',
            self::Level => 'مستوى الحلقات',
            self::Institute => 'المعهد',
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
