<?php

namespace App\Support;

use App\Enums\Gender;
use App\Models\Institute;

/**
 * 🔄 1.6.5 — إعداداتُ استمارة الطالب لمعهد، مقروءةٌ من institutes.settings['students'] بقيمٍ افتراضية.
 *
 * الجنسُ الافتراضي: معهدُ إناثٍ يختار «أنثى» مرّةً فتأتي به كلُّ استمارةٍ جديدة في اللوحة والتطبيق،
 * بدل أن يُغيَّر في كل طالبة. والجنسُ خياران لا ثالث لهما، فلا يُحفظ طالبٌ بلا جنس.
 */
class StudentSettings
{
    /**
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'default_gender' => 'male',
    ];

    /**
     * @param  array<string, mixed>  $values
     */
    private function __construct(private readonly array $values) {}

    public static function for(?Institute $institute): self
    {
        return new self((array) data_get($institute?->settings, 'students', []));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function defaultGender(): Gender
    {
        return Gender::tryFrom((string) ($this->values['default_gender'] ?? '')) ?? Gender::Male;
    }

    /**
     * الإعدادات كاملةً بعد دمجها بالافتراضيات — تعبّئ بها شاشة المعهد حقولها.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['default_gender' => $this->defaultGender()->value];
    }
}
