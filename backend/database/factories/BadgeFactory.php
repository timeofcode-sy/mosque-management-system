<?php

namespace Database\Factories;

use App\Enums\BadgeCategory;
use App\Enums\BadgeKind;
use App\Enums\BadgeMetric;
use App\Enums\BadgePeriod;
use App\Enums\BadgeScope;
use App\Enums\BadgeTier;
use App\Models\Badge;
use App\Models\Institute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Badge>
 */
class BadgeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institute_id' => Institute::factory(),
            'name' => 'متطوّع',
            'icon' => 'hand',
            'tier' => BadgeTier::Bronze,
            'category' => BadgeCategory::Service,
            'kind' => BadgeKind::Manual,
            'teacher_can_award' => true,
            'is_active' => true,
        ];
    }

    public function milestone(BadgeMetric $metric, float $threshold): static
    {
        return $this->state(fn (): array => [
            'name' => 'عتبة '.$metric->label(),
            'category' => $metric->category(),
            'kind' => BadgeKind::Milestone,
            'metric' => $metric,
            'threshold' => $threshold,
            'teacher_can_award' => false,
        ]);
    }

    public function leader(BadgeMetric $metric, BadgePeriod $period = BadgePeriod::Week, BadgeScope $scope = BadgeScope::Circle, int $topN = 1): static
    {
        return $this->state(fn (): array => [
            'name' => 'الأكثر في '.$metric->label(),
            'category' => $metric->category(),
            'kind' => BadgeKind::PeriodLeader,
            'metric' => $metric,
            'period' => $period,
            'scope' => $scope,
            'top_n' => $topN,
            'teacher_can_award' => false,
        ]);
    }

    public function streak(BadgeMetric $metric, float $threshold, BadgePeriod $period = BadgePeriod::Month, int $minSessions = 1): static
    {
        return $this->state(fn (): array => [
            'name' => 'انتظام '.$metric->label(),
            'category' => $metric->category(),
            'kind' => BadgeKind::Streak,
            'metric' => $metric,
            'threshold' => $threshold,
            'period' => $period,
            'min_sessions' => $minSessions,
            'teacher_can_award' => false,
        ]);
    }
}
