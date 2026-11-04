<?php

namespace App\Queries;

use App\Enums\BadgeMetric;
use App\Models\LibraryChallenge;
use App\Models\LibraryLoan;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Support\LibrarySettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * الملفُّ القرائي لطالب — م.10.2: «مكتبتي» في تطبيق الطالب وبطاقةُ «القراءة» عند وليّ أمره.
 *
 * نقاطُه ومستواه القرائي وتقدّمُه إلى التالي، وما يقرؤه الآن بموعده، ورفُّ ما أنجزه، والتحدّياتُ
 * الجارية بتقدّمه فيها، ورتبتُه في لوحة مستواه.
 */
class ReaderProfileQuery
{
    public function __construct(
        private readonly LibraryMetricQuery $metrics,
        private readonly BadgeCohortQuery $cohorts,
        private readonly LibraryLeaderboardQuery $leaderboard,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Student $student, bool $withLeaderboard = true): array
    {
        $institute = $student->institute;
        $settings = LibrarySettings::for($institute);
        $today = Carbon::today()->toDateString();
        $ids = [$student->id];

        $points = (float) ($this->metrics->points($ids, StudentBadge::LIFETIME, $today)[$student->id] ?? 0);
        $level = $settings->readerLevel($points);
        $span = max(1, ($level['next_at'] ?? $level['floor']) - $level['floor']);

        $loans = LibraryLoan::query()
            ->where('student_id', $student->id)
            ->with('book.shelf')
            ->orderByDesc('loaned_on')
            ->orderByDesc('id')
            ->get();

        $board = $withLeaderboard && $institute !== null
            ? $this->leaderboard->build($institute, 'month', $student, $this->cohorts->members($institute)[$student->id]['level'] ?? null)
            : null;

        return [
            'points' => round($points, 2),
            'reader_level' => [
                ...$level,
                'progress' => $level['next_at'] === null ? 100 : (int) min(100, floor(($points - $level['floor']) / $span * 100)),
            ],
            'books_read' => (int) ($this->metrics->values(BadgeMetric::LibraryBooks, $ids, StudentBadge::LIFETIME, $today)[$student->id] ?? 0),
            'pages_read' => (int) ($this->metrics->values(BadgeMetric::LibraryPages, $ids, StudentBadge::LIFETIME, $today)[$student->id] ?? 0),
            'current' => $loans->filter->isOpen()->values(),
            'shelf' => $loans->reject->isOpen()->filter(fn (LibraryLoan $loan): bool => (bool) $loan->level?->counts())->values(),
            'challenges' => $this->challenges($student, $loans, $today),
            'leaderboard' => $board,
        ];
    }

    /**
     * التحدّياتُ الجارية التي تخصّه (مستواه أو المعهد كلّه)، وتقدّمُه فيها.
     *
     * @param  Collection<int, LibraryLoan>  $loans
     * @return list<array<string, mixed>>
     */
    private function challenges(Student $student, Collection $loans, string $today): array
    {
        $institute = $student->institute;

        if ($institute === null) {
            return [];
        }

        $level = $this->cohorts->members($institute)[$student->id]['level'] ?? null;

        return LibraryChallenge::query()
            ->where('institute_id', $institute->id)
            ->runningOn($today)
            ->where(fn ($query) => $query->whereNull('circle_level')->orWhere('circle_level', $level))
            ->with(['shelf', 'completions' => fn ($query) => $query->where('student_id', $student->id)])
            ->orderBy('ends_on')
            ->get()
            ->map(function (LibraryChallenge $challenge) use ($loans): array {
                $done = $loans->filter(fn (LibraryLoan $loan): bool => $loan->returned_on !== null
                    && (bool) $loan->level?->counts()
                    && $loan->returned_on->betweenIncluded($challenge->starts_on, $challenge->ends_on)
                    && ($challenge->library_shelf_id === null || $loan->book?->library_shelf_id === $challenge->library_shelf_id));

                return [
                    'uuid' => $challenge->uuid,
                    'title' => $challenge->title,
                    'description' => $challenge->description,
                    'starts_on' => $challenge->starts_on->toDateString(),
                    'ends_on' => $challenge->ends_on->toDateString(),
                    'days_left' => (int) Carbon::today()->diffInDays($challenge->ends_on, false),
                    'shelf' => $challenge->shelf?->name,
                    'target_books' => $challenge->target_books,
                    'target_pages' => $challenge->target_pages,
                    'books_done' => $done->count(),
                    'pages_done' => (int) $done->sum(fn (LibraryLoan $loan): int => (int) $loan->book?->pages),
                    'reward_points' => (float) $challenge->reward_points,
                    'completed' => $challenge->completions->isNotEmpty(),
                ];
            })
            ->all();
    }
}
