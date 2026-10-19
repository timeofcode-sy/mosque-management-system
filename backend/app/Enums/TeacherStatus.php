<?php

namespace App\Enums;

/**
 * حالُ الأستاذ: مستمرٌّ في المعهد أو أستاذٌ سابق — والسابقُ يُقفَل حسابُ دخوله.
 */
enum TeacherStatus: string
{
    case Active = 'active';
    case Left = 'left';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'مستمر',
            self::Left => 'أستاذ سابق',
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
