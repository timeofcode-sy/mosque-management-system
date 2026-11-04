<?php

namespace App\Support;

use App\Enums\Weekday;
use App\Models\Institute;

/**
 * إعدادات الشارات في `institutes.settings['badges']` — م.10.1.
 *
 * - `week_ends_on`: آخرُ يوم في أسبوع المعهد (`Weekday`، الجمعة افتراضياً) — بعده يُغلق
 *   الأسبوع وتُمنح شاراتُ أوائله.
 * - `notify`: إشعارُ الطالب ووليّ أمره فور المنح.
 */
class BadgeSettings
{
    /**
     * @var array{week_ends_on: int, notify: bool}
     */
    public const DEFAULTS = [
        'week_ends_on' => 5,
        'notify' => true,
    ];

    /**
     * @param  array<string, mixed>  $values
     */
    private function __construct(private readonly array $values) {}

    public static function for(?Institute $institute): self
    {
        return new self((array) data_get($institute?->settings, 'badges', []));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function weekEndsOn(): Weekday
    {
        return Weekday::tryFrom((int) ($this->values['week_ends_on'] ?? self::DEFAULTS['week_ends_on']))
            ?? Weekday::Friday;
    }

    public function notify(): bool
    {
        return (bool) ($this->values['notify'] ?? self::DEFAULTS['notify']);
    }

    /**
     * @return array{week_ends_on: int, notify: bool}
     */
    public function toArray(): array
    {
        return ['week_ends_on' => $this->weekEndsOn()->value, 'notify' => $this->notify()];
    }
}
