<?php

namespace App\Actions;

use App\Enums\BadgeKind;
use App\Models\Badge;
use App\Models\Institute;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Queries\BadgeMetricQuery;
use Illuminate\Support\Carbon;

/**
 * يمنح شاراتِ العتبة لمن بلغها — م.10.1. عمليةٌ تُعاد بلا ضرر.
 *
 * تُستدعى لطالبٍ واحد بعد كلّ ما يغيّر مقياساً له (تسميع، تقدّم منهج، اختبار جزء، إرجاع كتاب)،
 * وللمعهد كلّه في المسح الليلي احتياطاً لما فات. وما مُنح ثم سُحب لا يُعاد: البحثُ عن المنح
 * القائم يشمل المحذوف.
 */
class EvaluateMilestoneBadges
{
    public function __construct(
        private readonly BadgeMetricQuery $metrics,
        private readonly NotifyBadgeAward $notify,
    ) {}

    /**
     * @return int عددُ الأوسمة الممنوحة
     */
    public function forStudent(Student $student): int
    {
        $institute = $student->institute;

        return $institute === null ? 0 : $this->handle($institute, [$student->id]);
    }

    /**
     * @param  array<int, int>|null  $studentIds  طلابٌ بأعيانهم، أو طلابُ المعهد كلُّهم
     * @return int عددُ الأوسمة الممنوحة
     */
    public function handle(Institute $institute, ?array $studentIds = null, ?Carbon $today = null): int
    {
        $badges = Badge::query()
            ->where('institute_id', $institute->id)
            ->active()
            ->ofKind(BadgeKind::Milestone)
            ->whereNotNull('metric')
            ->whereNotNull('threshold')
            ->get();

        if ($badges->isEmpty()) {
            return 0;
        }

        $studentIds ??= Student::query()->where('institute_id', $institute->id)->pluck('id')->all();

        if ($studentIds === []) {
            return 0;
        }

        $today ??= Carbon::today();
        $to = $today->toDateString();

        $held = StudentBadge::withTrashed()
            ->whereIn('badge_id', $badges->modelKeys())
            ->whereIn('student_id', $studentIds)
            ->get(['badge_id', 'student_id'])
            ->map(fn (StudentBadge $award): string => $award->badge_id.':'.$award->student_id)
            ->flip();

        $awarded = 0;

        foreach ($badges->groupBy(fn (Badge $badge): string => $badge->metric->value) as $group) {
            $values = $this->metrics->values($group->first()->metric, $studentIds, StudentBadge::LIFETIME, $to, $institute);

            foreach ($group as $badge) {
                foreach ($values as $studentId => $value) {
                    if ($value < (float) $badge->threshold || $held->has($badge->id.':'.$studentId)) {
                        continue;
                    }

                    $award = StudentBadge::create([
                        'badge_id' => $badge->id,
                        'student_id' => $studentId,
                        'period_start' => StudentBadge::LIFETIME,
                        'value' => round($value, 2),
                        'awarded_on' => $to,
                    ]);

                    $this->notify->handle($award);
                    $awarded++;
                }
            }
        }

        return $awarded;
    }
}
