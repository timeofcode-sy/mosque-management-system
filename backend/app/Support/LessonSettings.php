<?php

namespace App\Support;

use App\Enums\AttendanceStatus;
use App\Models\Institute;
use App\Models\Lesson;

/**
 * ✅ م.12.1 — إعداداتُ الدروس الجماعية في `institutes.settings['lessons']`.
 *
 * - `points`: نقاطُ حالات الحضور في الدرس، ولكلّ درسٍ أن يتجاوزها (`lessons.points`). تُحسب ولا تُخزَّن، كنقاط
 *   تفقّد الحلقة (StudentPointsQuery)، فتعديلُها يسري على ما مضى.
 */
class LessonSettings
{
    /**
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'points' => ['present' => 2, 'late' => 1, 'excused' => 0, 'absent' => 0],
    ];

    /**
     * @param  array<string, mixed>  $values
     */
    private function __construct(private readonly array $values) {}

    public static function for(?Institute $institute): self
    {
        return new self((array) data_get($institute?->settings, 'lessons', []));
    }

    /**
     * نقاطُ الحالات كاملةً بعد دمجها بالافتراض.
     *
     * @return array<string, float>
     */
    public function points(): array
    {
        return self::pointsFrom((array) ($this->values['points'] ?? []));
    }

    /**
     * نقاطُ حالةٍ في درسٍ بعينه: ما ضبطه الدرس، وإلا فإعدادُ المعهد.
     */
    public function pointsFor(?Lesson $lesson, AttendanceStatus $status): float
    {
        $own = $lesson?->points;

        if (is_array($own) && array_key_exists($status->value, $own) && $own[$status->value] !== null) {
            return (float) $own[$status->value];
        }

        return $this->points()[$status->value];
    }

    /**
     * @param  array<string, mixed>  $points
     * @return array<string, float>
     */
    public static function pointsFrom(array $points): array
    {
        return collect(AttendanceStatus::cases())
            ->mapWithKeys(fn (AttendanceStatus $status): array => [
                $status->value => (float) ($points[$status->value] ?? self::DEFAULTS['points'][$status->value]),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['points' => $this->points()];
    }
}
