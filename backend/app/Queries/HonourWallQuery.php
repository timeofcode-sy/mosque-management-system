<?php

namespace App\Queries;

use App\Enums\BadgeKind;
use App\Enums\BadgePeriod;
use App\Models\Badge;
use App\Models\Institute;
use App\Models\Student;
use App\Models\StudentBadge;
use Illuminate\Support\Collection;

/**
 * جدارُ الشرف — م.10.1: أصحابُ أوسمة آخر فترةٍ أُغلقت (الأسبوع افتراضياً)، بأسمائهم.
 *
 * للّوحة: المعهد كلُّه مجمَّعاً بالحلقة (ويُطبع ليعلَّق). وللطالب ووليّ أمره: حلقتُه وحدها.
 */
class HonourWallQuery
{
    public function __construct(private readonly BadgeCohortQuery $cohorts) {}

    /**
     * @return array{period: ?string, from: ?string, to: ?string, entries: list<array<string, mixed>>}
     */
    public function forStudent(Student $student, BadgePeriod $period = BadgePeriod::Week): array
    {
        $institute = $student->institute;
        $member = $institute === null ? null : ($this->cohorts->members($institute)[$student->id] ?? null);

        if ($member === null) {
            return ['period' => $period->value, 'from' => null, 'to' => null, 'entries' => []];
        }

        $circleMates = collect($this->cohorts->members($institute))
            ->filter(fn (array $other): bool => $other['circle_id'] === $member['circle_id'])
            ->keys()
            ->all();

        return $this->build($institute, $period, $circleMates);
    }

    /**
     * @param  array<int, int>|null  $studentIds  طلابٌ بأعيانهم (حلقةٌ)، أو المعهدُ كلُّه
     * @return array{period: ?string, from: ?string, to: ?string, entries: list<array<string, mixed>>}
     */
    public function build(Institute $institute, BadgePeriod $period = BadgePeriod::Week, ?array $studentIds = null): array
    {
        $badgeIds = Badge::query()
            ->where('institute_id', $institute->id)
            ->whereIn('kind', [BadgeKind::PeriodLeader, BadgeKind::Streak])
            ->where('period', $period)
            ->pluck('id');

        $latest = StudentBadge::query()
            ->whereIn('badge_id', $badgeIds)
            ->max('period_start');

        if ($latest === null) {
            return ['period' => $period->value, 'from' => null, 'to' => null, 'entries' => []];
        }

        /** @var Collection<int, StudentBadge> $awards */
        $awards = StudentBadge::query()
            ->whereIn('badge_id', $badgeIds)
            ->whereDate('period_start', $latest)
            ->when($studentIds !== null, fn ($query) => $query->whereIn('student_id', $studentIds))
            ->with(['badge', 'student:id,uuid,first_name,father_name,family_name,photo_path'])
            ->get()
            ->sortBy(fn (StudentBadge $award): string => sprintf('%05d-%03d', $award->badge?->sort_order ?? 0, $award->rank ?? 0))
            ->values();

        return [
            'period' => $period->value,
            'from' => $awards->first()?->period_start?->toDateString(),
            'to' => $awards->first()?->period_end?->toDateString(),
            'entries' => $awards->map(fn (StudentBadge $award): array => [
                'award_uuid' => $award->uuid,
                'badge_uuid' => $award->badge?->uuid,
                'badge' => $award->badge?->name,
                'icon' => $award->badge?->icon,
                'tier' => $award->badge?->tier?->value,
                'student_uuid' => $award->student?->uuid,
                'student' => $award->student?->full_name,
                'photo_path' => $award->student?->photo_path,
                'scope' => $award->scope_label,
                'rank' => $award->rank,
                'value' => $award->value === null ? null : ($award->badge?->metric?->rounded((float) $award->value) ?? (float) $award->value),
                'unit' => $award->badge?->metric?->unit(),
            ])->all(),
        ];
    }
}
