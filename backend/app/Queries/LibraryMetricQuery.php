<?php

namespace App\Queries;

use App\Enums\BadgeMetric;
use App\Enums\ReadingLevel;
use App\Models\LibraryChallengeCompletion;
use App\Models\LibraryLoan;
use Illuminate\Database\Eloquent\Builder;

/**
 * مقاييسُ المكتبة لطلابٍ كثيرين ضمن مدى — م.10.2. منها شاراتُ المكتبة ولوحةُ التميّز والمصدرُ
 * السادس في مجموع النقاط.
 *
 * «المقروء» إعارةٌ أُرجعت بمستوى إنجاز (لا «إرجاعٌ دون تقييم») وتاريخُ إرجاعها في المدى.
 */
class LibraryMetricQuery
{
    /**
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    public function values(BadgeMetric $metric, array $studentIds, string $from, string $to): array
    {
        if ($studentIds === []) {
            return [];
        }

        return match ($metric) {
            BadgeMetric::LibraryBooks => $this->aggregate($this->read($studentIds, $from, $to), 'count(*)'),
            BadgeMetric::LibraryPages => $this->aggregate(
                $this->read($studentIds, $from, $to)->join('library_books', 'library_books.id', '=', 'library_loans.library_book_id'),
                'SUM(library_books.pages)',
            ),
            BadgeMetric::LibrarySummaries => $this->aggregate($this->read($studentIds, $from, $to)->where('library_loans.level', ReadingLevel::Summary->value), 'count(*)'),
            BadgeMetric::LibraryActivities => $this->aggregate($this->read($studentIds, $from, $to)->where('library_loans.level', ReadingLevel::Activity->value), 'count(*)'),
            BadgeMetric::LibraryShelves => $this->aggregate(
                $this->read($studentIds, $from, $to)->join('library_books', 'library_books.id', '=', 'library_loans.library_book_id'),
                'count(distinct library_books.library_shelf_id)',
            ),
            BadgeMetric::LibraryPoints => $this->points($studentIds, $from, $to),
            BadgeMetric::ChallengesCompleted => $this->completions($studentIds, $from, $to, 'count(*)'),
            default => [],
        };
    }

    /**
     * نقاطُ المكتبة: نقاطُ الإرجاع المجمَّدة ومكافآتُ التحدّيات المنجزة في المدى.
     *
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    public function points(array $studentIds, string $from, string $to): array
    {
        if ($studentIds === []) {
            return [];
        }

        $points = $this->aggregate(
            LibraryLoan::query()
                ->whereIn('library_loans.student_id', $studentIds)
                ->whereNotNull('library_loans.returned_on')
                ->whereBetween('library_loans.returned_on', [$from, $to]),
            'SUM(library_loans.points)',
        );

        foreach ($this->completions($studentIds, $from, $to, 'SUM(points)') as $studentId => $reward) {
            $points[$studentId] = ($points[$studentId] ?? 0.0) + $reward;
        }

        return $points;
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return Builder<LibraryLoan>
     */
    private function read(array $studentIds, string $from, string $to): Builder
    {
        return LibraryLoan::query()
            ->whereIn('library_loans.student_id', $studentIds)
            ->whereNotNull('library_loans.returned_on')
            ->whereBetween('library_loans.returned_on', [$from, $to])
            ->whereNotNull('library_loans.level')
            ->where('library_loans.level', '!=', ReadingLevel::Returned->value);
    }

    /**
     * @param  Builder<LibraryLoan>  $query
     * @return array<int, float>
     */
    private function aggregate(Builder $query, string $expression): array
    {
        return $query
            ->groupBy('library_loans.student_id')
            ->selectRaw("library_loans.student_id, $expression as aggregate")
            ->toBase()
            ->pluck('aggregate', 'student_id')
            ->map(fn ($value): float => (float) $value)
            ->all();
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return array<int, float>
     */
    private function completions(array $studentIds, string $from, string $to, string $expression): array
    {
        return LibraryChallengeCompletion::query()
            ->whereIn('student_id', $studentIds)
            ->whereBetween('completed_on', [$from, $to])
            ->groupBy('student_id')
            ->selectRaw("student_id, $expression as aggregate")
            ->toBase()
            ->pluck('aggregate', 'student_id')
            ->map(fn ($value): float => (float) $value)
            ->all();
    }
}
