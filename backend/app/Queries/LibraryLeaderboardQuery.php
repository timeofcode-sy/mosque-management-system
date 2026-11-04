<?php

namespace App\Queries;

use App\Enums\BadgeMetric;
use App\Models\Circle;
use App\Models\Course;
use App\Models\Institute;
use App\Models\LibraryLoan;
use App\Models\Student;
use App\Support\LibrarySettings;
use Illuminate\Support\Carbon;

/**
 * لوحةُ تميّز القرّاء — م.10.2، بقرار المالك (2026-11-04): **بالأسماء، مقسّمةً على مستويات
 * الحلقات**، ولا يظهر من كلّ مستوى إلا أوّلُ N (5 افتراضياً، ولكلّ مستوى عددُه).
 *
 * ومن هو خارج الأوائل يرى رتبتَه في مستواه رقماً (`me`) لا أسماءَ من فوقه. والمعهدُ يخفي
 * الأسماءَ كلَّها إن شاء (`leaderboard.names`)، فتبقى الأرقامُ والرتب.
 */
class LibraryLeaderboardQuery
{
    public const PERIODS = ['month', 'course', 'all'];

    public function __construct(
        private readonly BadgeCohortQuery $cohorts,
        private readonly LibraryMetricQuery $metrics,
    ) {}

    /**
     * @param  string|null  $onlyLevel  مستوى بعينه (لوحةُ الطالب)، أو كلُّ المستويات (اللوحة)
     * @return array{period: string, from: string, to: string, names: bool, levels: list<array<string, mixed>>, me: ?array<string, mixed>}
     */
    public function build(Institute $institute, string $period = 'month', ?Student $viewer = null, ?string $onlyLevel = null, bool $forStaff = false): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'month';
        [$from, $to] = $this->range($institute, $period);

        $settings = LibrarySettings::for($institute);
        $names = $forStaff || $settings->leaderboardShowsNames();
        $members = $this->cohorts->members($institute);
        $ids = array_keys($members);

        $points = $this->metrics->points($ids, $from, $to);
        $books = $this->metrics->values(BadgeMetric::LibraryBooks, $ids, $from, $to);

        $byLevel = [];

        foreach ($members as $studentId => $member) {
            $value = (float) ($points[$studentId] ?? 0);

            if ($value <= 0) {
                continue;
            }

            $byLevel[$member['level']][$studentId] = $value;
        }

        $students = Student::query()
            ->whereIn('id', collect($byLevel)->flatMap(fn (array $rows): array => array_keys($rows))->all())
            ->get(['id', 'uuid', 'first_name', 'father_name', 'family_name', 'photo_path'])
            ->keyBy('id');

        $levels = [];
        $me = null;

        foreach ($byLevel as $level => $rows) {
            if ($onlyLevel !== null && $level !== $onlyLevel) {
                continue;
            }

            arsort($rows);
            $top = $forStaff ? count($rows) : $settings->topFor($level);
            $entries = [];
            $rank = 0;
            $previous = null;
            $position = 0;

            foreach ($rows as $studentId => $value) {
                $position++;

                if ($value !== $previous) {
                    $rank = $position;
                    $previous = $value;
                }

                if ($viewer?->id === $studentId) {
                    $me = ['level' => $level, 'rank' => $rank, 'of' => count($rows), 'points' => $value, 'books' => (int) ($books[$studentId] ?? 0)];
                }

                if ($rank > $top) {
                    continue;
                }

                $student = $students->get($studentId);

                $entries[] = [
                    'rank' => $rank,
                    'student_uuid' => $student?->uuid,
                    'name' => $names ? $student?->full_name : null,
                    'photo_path' => $names ? $student?->photo_path : null,
                    'points' => round($value, 2),
                    'books' => (int) ($books[$studentId] ?? 0),
                    'is_me' => $viewer?->id === $studentId,
                ];
            }

            $levels[] = ['level' => $level, 'top' => $top, 'readers' => count($rows), 'entries' => $entries];
        }

        usort($levels, fn (array $a, array $b): int => $this->levelOrder($a['level']) <=> $this->levelOrder($b['level']));

        if ($viewer !== null && $me === null && isset($members[$viewer->id])) {
            $me = ['level' => $members[$viewer->id]['level'], 'rank' => null, 'of' => count($byLevel[$members[$viewer->id]['level']] ?? []), 'points' => 0.0, 'books' => 0];
        }

        return ['period' => $period, 'from' => $from, 'to' => $to, 'names' => $names, 'levels' => $levels, 'me' => $me];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Institute $institute, string $period): array
    {
        $today = Carbon::today();

        if ($period === 'course') {
            $course = Course::query()->where('institute_id', $institute->id)->current()->first();

            if ($course?->starts_on !== null) {
                return [$course->starts_on->toDateString(), ($course->ends_on ?? $today)->toDateString()];
            }
        }

        if ($period === 'all') {
            $first = LibraryLoan::query()
                ->whereHas('student', fn ($query) => $query->where('institute_id', $institute->id))
                ->min('returned_on');

            return [$first ?? $today->toDateString(), $today->toDateString()];
        }

        return [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()];
    }

    private function levelOrder(string $level): int
    {
        $index = array_search($level, Circle::LEVELS, true);

        return $index === false ? 99 : $index;
    }
}
