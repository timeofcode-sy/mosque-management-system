<?php

namespace App\Actions;

use App\Enums\BadgeKind;
use App\Enums\BadgePeriod;
use App\Enums\BadgeScope;
use App\Models\Badge;
use App\Models\Course;
use App\Models\Institute;
use App\Models\StudentBadge;
use App\Queries\BadgeCohortQuery;
use App\Queries\BadgeMetricQuery;
use App\Support\BadgeWindow;
use Illuminate\Support\Carbon;

/**
 * يمنح شاراتِ الفترات التي أُغلقت — م.10.1. يستدعيه `mousqe:award-period-badges` كلَّ ليلة.
 *
 * - **أوائل الفترة**: في كلّ مجموعةٍ من النطاق (حلقة، مستوى، المعهد) أوّلُ `top_n` بالرتبة
 *   الكثيفة — المتعادلون يتشاركون الرتبة، فقد ينال الوسامَ أكثرُ من `top_n` طالب. ولا يُمنح
 *   من قيمتُه دون `min_value` (ولا صفرٌ أبداً): لا «أكثرَ أدباً» في أسبوعٍ بلا ثناء.
 * - **الانتظام**: كلُّ من بلغ العتبة وحضر `min_sessions` جلسةً محسوبة على الأقل.
 *
 * والفترةُ تُمنح مرّةً واحدة: إن وُجد لها منحٌ (ولو مسحوب) تُركت — فلا يعيد تصحيحٌ لاحق
 * توزيعَ أوسمة أسبوعٍ أُعلن.
 */
class AwardPeriodBadges
{
    public function __construct(
        private readonly BadgeMetricQuery $metrics,
        private readonly BadgeCohortQuery $cohorts,
        private readonly NotifyBadgeAward $notify,
    ) {}

    /**
     * @return int عددُ الأوسمة الممنوحة
     */
    public function handle(Institute $institute, ?Carbon $today = null): int
    {
        $today ??= Carbon::today();

        $badges = Badge::query()
            ->where('institute_id', $institute->id)
            ->active()
            ->whereIn('kind', [BadgeKind::PeriodLeader, BadgeKind::Streak])
            ->whereNotNull('metric')
            ->whereNotNull('period')
            ->orderBy('sort_order')
            ->get();

        $awarded = 0;
        $members = [];

        foreach ($badges as $badge) {
            $window = BadgeWindow::lastClosedBefore($badge->period, $today, $institute);

            if ($window === null || $this->alreadyAwarded($badge, $window)) {
                continue;
            }

            $course = $badge->period === BadgePeriod::Course ? $this->courseOf($institute, $window) : null;
            $cohortKey = $course?->id ?? 'current';
            $members[$cohortKey] ??= $this->cohorts->members($institute, $course);

            $awarded += $badge->kind === BadgeKind::PeriodLeader
                ? $this->awardLeaders($badge, $window, $members[$cohortKey], $institute, $today)
                : $this->awardStreaks($badge, $window, $members[$cohortKey], $institute, $today);
        }

        return $awarded;
    }

    /**
     * @param  array<int, array{circle_id: int, circle: string, level: string}>  $members
     */
    private function awardLeaders(Badge $badge, BadgeWindow $window, array $members, Institute $institute, Carbon $today): int
    {
        if ($members === []) {
            return 0;
        }

        $values = $this->metrics->values($badge->metric, array_keys($members), $window->from(), $window->to(), $institute);
        $floor = max((float) ($badge->min_value ?? 0), 0.01);
        $awarded = 0;

        foreach ($this->cohorts->groups($members, $badge->scope ?? BadgeScope::Circle, $institute) as $group) {
            $ranked = collect($group['students'])
                ->mapWithKeys(fn (int $studentId): array => [$studentId => (float) ($values[$studentId] ?? 0)])
                ->filter(fn (float $value): bool => $value >= $floor)
                ->sortDesc();

            $rank = 0;
            $previous = null;

            foreach ($ranked as $studentId => $value) {
                if ($value !== $previous) {
                    $rank++;
                    $previous = $value;
                }

                if ($rank > max(1, $badge->top_n)) {
                    break;
                }

                $awarded += $this->grant($badge, $studentId, $window, $group['label'], $rank, $value, $today);
            }
        }

        return $awarded;
    }

    /**
     * @param  array<int, array{circle_id: int, circle: string, level: string}>  $members
     */
    private function awardStreaks(Badge $badge, BadgeWindow $window, array $members, Institute $institute, Carbon $today): int
    {
        if ($members === [] || $badge->threshold === null) {
            return 0;
        }

        $studentIds = array_keys($members);
        $values = $this->metrics->values($badge->metric, $studentIds, $window->from(), $window->to(), $institute);
        $sessions = $this->metrics->countableSessions($studentIds, $window->from(), $window->to());
        $minimum = max(1, (int) ($badge->min_sessions ?? 1));
        $awarded = 0;

        foreach ($values as $studentId => $value) {
            if ($value < (float) $badge->threshold || ($sessions[$studentId] ?? 0) < $minimum) {
                continue;
            }

            $awarded += $this->grant($badge, $studentId, $window, BadgeCohortQuery::circleLabel($members[$studentId]['circle']), null, $value, $today);
        }

        return $awarded;
    }

    private function grant(Badge $badge, int $studentId, BadgeWindow $window, string $scopeLabel, ?int $rank, float $value, Carbon $today): int
    {
        $award = StudentBadge::create([
            'badge_id' => $badge->id,
            'student_id' => $studentId,
            'period_start' => $window->from(),
            'period_end' => $window->to(),
            'scope_label' => $scopeLabel,
            'rank' => $rank,
            'value' => round($value, 2),
            'awarded_on' => $today->toDateString(),
        ]);

        $this->notify->handle($award);

        return 1;
    }

    private function alreadyAwarded(Badge $badge, BadgeWindow $window): bool
    {
        return StudentBadge::withTrashed()
            ->where('badge_id', $badge->id)
            ->whereDate('period_start', $window->from())
            ->exists();
    }

    private function courseOf(Institute $institute, BadgeWindow $window): ?Course
    {
        return Course::query()
            ->where('institute_id', $institute->id)
            ->whereDate('ends_on', $window->to())
            ->first();
    }
}
