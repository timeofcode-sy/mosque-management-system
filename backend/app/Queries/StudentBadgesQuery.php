<?php

namespace App\Queries;

use App\Enums\BadgeKind;
use App\Models\Badge;
use App\Models\Student;
use App\Models\StudentBadge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * خزانةُ أوسمة طالب — م.10.1. يقرؤها الطالب ووليّ أمره وطاقمُ المعهد.
 *
 * - `earned`: ما ناله، الأحدثُ أولاً، مجمَّداً كما مُنح.
 * - `next`: شاراتُ العتبة التي لم ينلها بعد، ومعها تقدّمه نحوها («بقيت 3 أجزاء»)، الأقربُ أولاً.
 * - `honour_wall`: أصحابُ أوسمة آخر أسبوعٍ أُغلق في حلقته — بالأسماء (قرار المالك 2026-11-04).
 */
class StudentBadgesQuery
{
    public function __construct(
        private readonly BadgeMetricQuery $metrics,
        private readonly HonourWallQuery $honourWall,
    ) {}

    /**
     * @return array{earned: Collection<int, StudentBadge>, next: list<array{badge: Badge, current: float, threshold: float, remaining: float, percent: int}>, honour_wall: array<string, mixed>, counts: array<string, int>}
     */
    public function for(Student $student, bool $withHonourWall = true): array
    {
        $earned = StudentBadge::query()
            ->where('student_id', $student->id)
            ->with(['badge', 'awardedBy:id,first_name,last_name'])
            ->orderByDesc('awarded_on')
            ->orderByDesc('id')
            ->get();

        $next = $this->next($student, $earned);
        $this->countHolders($student, [...$earned->pluck('badge')->filter()->all(), ...array_column($next, 'badge')]);

        return [
            'earned' => $earned,
            'next' => $next,
            'honour_wall' => $withHonourWall ? $this->honourWall->forStudent($student) : [],
            'counts' => $earned
                ->groupBy(fn (StudentBadge $award): string => (string) $award->badge?->category?->value)
                ->map->count()
                ->all(),
        ];
    }

    /**
     * كم طالباً في المعهد نال كلَّ شارة — 1.2.1، لصفحة الوسام («نالها 12 طالباً»). استعلامٌ واحد
     * للشارات كلّها، والنتيجةُ على الشارة نفسها فيقرؤها `BadgeResource`.
     *
     * @param  list<Badge>  $badges
     */
    private function countHolders(Student $student, array $badges): void
    {
        $ids = array_values(array_unique(array_map(fn (Badge $badge): int => $badge->id, $badges)));

        if ($ids === []) {
            return;
        }

        $counts = StudentBadge::query()
            ->whereIn('badge_id', $ids)
            ->whereHas('student', fn ($query) => $query->where('institute_id', $student->institute_id))
            ->selectRaw('badge_id, count(distinct student_id) as holders')
            ->groupBy('badge_id')
            ->pluck('holders', 'badge_id');

        foreach ($badges as $badge) {
            $badge->setAttribute('holders_count', (int) ($counts[$badge->id] ?? 0));
        }
    }

    /**
     * @param  Collection<int, StudentBadge>  $earned
     * @return list<array{badge: Badge, current: float, threshold: float, remaining: float, percent: int}>
     */
    private function next(Student $student, Collection $earned): array
    {
        $institute = $student->institute;

        if ($institute === null) {
            return [];
        }

        $held = $earned->pluck('badge_id')->flip();

        $pending = Badge::query()
            ->where('institute_id', $student->institute_id)
            ->active()
            ->ofKind(BadgeKind::Milestone)
            ->whereNotNull('metric')
            ->whereNotNull('threshold')
            ->orderBy('threshold')
            ->get()
            ->reject(fn (Badge $badge): bool => $held->has($badge->id));

        $next = [];
        $today = Carbon::today()->toDateString();

        foreach ($pending->groupBy(fn (Badge $badge): string => $badge->metric->value) as $group) {
            $current = (float) ($this->metrics->values($group->first()->metric, [$student->id], StudentBadge::LIFETIME, $today, $institute)[$student->id] ?? 0);

            // الأقربُ من كل مقياس وحده: «خمسة أجزاء» قبل «عشرة»، فلا تُعرض العتباتُ كلُّها معاً.
            $badge = $group->sortBy(fn (Badge $badge): float => (float) $badge->threshold)->first();
            $threshold = (float) $badge->threshold;

            $next[] = [
                'badge' => $badge,
                'current' => round($current, 2),
                'threshold' => $threshold,
                'remaining' => round(max(0, $threshold - $current), 2),
                'percent' => (int) min(100, floor($current / max($threshold, 0.01) * 100)),
            ];
        }

        usort($next, fn (array $a, array $b): int => $b['percent'] <=> $a['percent']);

        return $next;
    }
}
