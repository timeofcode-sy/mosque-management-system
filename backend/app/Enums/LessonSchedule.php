<?php

namespace App\Enums;

/**
 * ✅ م.12.1 — موعدُ الدرس: لمرة واحدة في `starts_on`، أو أسبوعيٌّ في أيام `weekdays` بين `starts_on` و`ends_on`.
 */
enum LessonSchedule: string
{
    case Once = 'once';
    case Weekly = 'weekly';

    public function label(): string
    {
        return match ($this) {
            self::Once => 'لمرة واحدة',
            self::Weekly => 'أسبوعي',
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
