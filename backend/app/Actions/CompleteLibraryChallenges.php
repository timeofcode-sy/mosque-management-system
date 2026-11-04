<?php

namespace App\Actions;

use App\Enums\ReadingLevel;
use App\Models\LibraryChallenge;
use App\Models\LibraryChallengeCompletion;
use App\Models\LibraryLoan;
use App\Models\Student;
use App\Queries\BadgeCohortQuery;

/**
 * يسجّل ما أنجزه طالبٌ من تحدّيات القراءة الجارية يومَ الإرجاع — م.10.2. يُعاد بلا ضرر.
 *
 * التحدّي يُحسب بما أرجعه الطالب مقروءاً **داخل مداه** (من التصنيف المطلوب إن حُدّد)، ولمستوى
 * حلقته إن خُصّ بمستوى. وإنجازُه مرّةً واحدة، ومكافأتُه نقاطُ مكتبة مجمَّدة.
 */
class CompleteLibraryChallenges
{
    public function __construct(private readonly BadgeCohortQuery $cohorts) {}

    /**
     * @return int عددُ التحدّيات المنجزة الآن
     */
    public function handle(Student $student, string $day): int
    {
        $challenges = LibraryChallenge::query()
            ->where('institute_id', $student->institute_id)
            ->runningOn($day)
            ->whereDoesntHave('completions', fn ($query) => $query->where('student_id', $student->id))
            ->get();

        if ($challenges->isEmpty()) {
            return 0;
        }

        $level = $this->cohorts->members($student->institute)[$student->id]['level'] ?? null;
        $completed = 0;

        foreach ($challenges as $challenge) {
            if ($challenge->circle_level !== null && $challenge->circle_level !== $level) {
                continue;
            }

            $loans = LibraryLoan::query()
                ->where('student_id', $student->id)
                ->whereNotNull('returned_on')
                ->whereBetween('returned_on', [$challenge->starts_on->toDateString(), $challenge->ends_on->toDateString()])
                ->where('level', '!=', ReadingLevel::Returned->value)
                ->when($challenge->library_shelf_id !== null, fn ($query) => $query->whereHas('book', fn ($book) => $book->where('library_shelf_id', $challenge->library_shelf_id)))
                ->with('book:id,pages')
                ->get();

            $pages = (int) $loans->sum(fn (LibraryLoan $loan): int => (int) $loan->book?->pages);

            if ($loans->count() < $challenge->target_books || ($challenge->target_pages !== null && $pages < $challenge->target_pages)) {
                continue;
            }

            LibraryChallengeCompletion::create([
                'library_challenge_id' => $challenge->id,
                'student_id' => $student->id,
                'completed_on' => $day,
                'points' => $challenge->reward_points,
            ]);

            $completed++;
        }

        return $completed;
    }
}
