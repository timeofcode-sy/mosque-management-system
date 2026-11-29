<?php

namespace App\Enums;

/**
 * ✅ م.12.1 — جمهورُ الدرس الجماعي: المعهدُ كلُّه، أو حلقاتٌ بعينها (`lesson_circles`).
 */
enum LessonAudience: string
{
    case Institute = 'institute';
    case Circles = 'circles';

    public function label(): string
    {
        return match ($this) {
            self::Institute => 'كل المعهد',
            self::Circles => 'حلقات محدّدة',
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
