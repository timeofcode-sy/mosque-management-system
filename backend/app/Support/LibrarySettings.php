<?php

namespace App\Support;

use App\Enums\ReadingLevel;
use App\Models\Institute;

/**
 * إعداداتُ المكتبة في `institutes.settings['library']` — م.10.2.
 *
 * - `enabled`: المكتبةُ موقوفةٌ حتى يفعّلها المعهد؛ وموقوفةً تُخفى من التطبيقات وتعيد نقاطُها 404.
 * - `count_in_total`: نقاطُ المكتبة مصدرٌ سادس في مجموع الطالب، ويُخرجها المعهد منه إن شاء.
 * - `points`: الصيغةُ المركّبة (App\Support\LibraryPoints).
 * - `reader_levels`: عتباتُ المستوى القرائي (مبتدئ < مثابر < متميّز < متقن).
 * - `leaderboard`: لوحةُ تميّز القرّاء — بالأسماء، مقسّمةً على مستويات الحلقات، وأوّلُ N من كلّ
 *   مستوى (`top_default`، ولكلّ مستوى عددُه في `top_per_level`).
 */
class LibrarySettings
{
    /**
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'enabled' => false,
        'default_loan_days' => 14,
        'max_active_loans' => 2,
        'count_in_total' => true,
        'points' => [
            'level_multiplier' => ['returned' => 0, 'read' => 1, 'summary' => 2, 'activity' => 3.5],
            'pages_per_point' => 20,
            'pages_cap' => 20,
            'on_time' => 5,
        ],
        'reader_levels' => [20, 50, 100],
        'leaderboard' => ['names' => true, 'top_default' => 5, 'top_per_level' => []],
    ];

    /**
     * أسماءُ المستويات القرائية بترتيب عتباتها.
     */
    public const READER_LEVELS = ['قارئ مبتدئ', 'قارئ مثابر', 'قارئ متميّز', 'قارئ متقن'];

    /**
     * @param  array<string, mixed>  $values
     */
    private function __construct(private readonly array $values) {}

    public static function for(?Institute $institute): self
    {
        return new self((array) data_get($institute?->settings, 'library', []));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function enabled(): bool
    {
        return (bool) $this->value('enabled');
    }

    public function defaultLoanDays(): int
    {
        return max(1, min(90, (int) $this->value('default_loan_days')));
    }

    public function maxActiveLoans(): int
    {
        return max(1, min(10, (int) $this->value('max_active_loans')));
    }

    public function countInTotal(): bool
    {
        return (bool) $this->value('count_in_total');
    }

    public function levelMultiplier(ReadingLevel $level): float
    {
        return max(0.0, (float) $this->value('points.level_multiplier.'.$level->value));
    }

    public function pagesPerPoint(): int
    {
        return max(1, (int) $this->value('points.pages_per_point'));
    }

    public function pagesCap(): int
    {
        return max(0, (int) $this->value('points.pages_cap'));
    }

    public function onTimePoints(): float
    {
        return max(0.0, (float) $this->value('points.on_time'));
    }

    /**
     * عتباتُ المستوى القرائي مرتّبةً تصاعدياً — ثلاثٌ تفصل المستويات الأربعة.
     *
     * @return list<int>
     */
    public function readerLevels(): array
    {
        $levels = array_map('intval', (array) $this->value('reader_levels'));
        sort($levels);

        return count($levels) === 3 ? $levels : self::DEFAULTS['reader_levels'];
    }

    /**
     * المستوى القرائي لنقاطٍ معطاة: اسمُه ورتبتُه (0–3) والعتبةُ التالية (أو null للمتقن).
     *
     * @return array{index: int, name: string, next_at: ?int, floor: int}
     */
    public function readerLevel(float $points): array
    {
        $thresholds = $this->readerLevels();
        $index = 0;

        foreach ($thresholds as $threshold) {
            if ($points >= $threshold) {
                $index++;
            }
        }

        return [
            'index' => $index,
            'name' => self::READER_LEVELS[$index],
            'next_at' => $thresholds[$index] ?? null,
            'floor' => $index === 0 ? 0 : $thresholds[$index - 1],
        ];
    }

    public function leaderboardShowsNames(): bool
    {
        return (bool) $this->value('leaderboard.names');
    }

    /**
     * كم يظهر من أوائل مستوى حلقاتٍ في لوحة التميّز.
     */
    public function topFor(?string $level): int
    {
        $perLevel = (array) $this->value('leaderboard.top_per_level');
        $top = $level !== null && isset($perLevel[$level]) ? $perLevel[$level] : $this->value('leaderboard.top_default');

        return max(1, min(50, (int) $top));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled(),
            'default_loan_days' => $this->defaultLoanDays(),
            'max_active_loans' => $this->maxActiveLoans(),
            'count_in_total' => $this->countInTotal(),
            'points' => [
                'level_multiplier' => collect(ReadingLevel::cases())
                    ->mapWithKeys(fn (ReadingLevel $level): array => [$level->value => $this->levelMultiplier($level)])
                    ->all(),
                'pages_per_point' => $this->pagesPerPoint(),
                'pages_cap' => $this->pagesCap(),
                'on_time' => $this->onTimePoints(),
            ],
            'reader_levels' => $this->readerLevels(),
            'leaderboard' => [
                'names' => $this->leaderboardShowsNames(),
                'top_default' => $this->topFor(null),
                'top_per_level' => (object) array_map('intval', (array) $this->value('leaderboard.top_per_level')),
            ],
        ];
    }

    private function value(string $key): mixed
    {
        return data_get($this->values, $key) ?? data_get(self::DEFAULTS, $key);
    }
}
