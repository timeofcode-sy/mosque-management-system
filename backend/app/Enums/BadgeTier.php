<?php

namespace App\Enums;

/**
 * رتبة الوسام — تحكم لونه وحده (برونزي · فضّي · ذهبي)، لا قيمته.
 */
enum BadgeTier: string
{
    case Bronze = 'bronze';
    case Silver = 'silver';
    case Gold = 'gold';

    public function label(): string
    {
        return match ($this) {
            self::Bronze => 'برونزي',
            self::Silver => 'فضّي',
            self::Gold => 'ذهبي',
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
