<?php

namespace App\Queries;

use App\Enums\ReadingLevel;
use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryChallenge;
use App\Models\LibraryLoan;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ما تعرضه بوّابةُ المكتبة ومكتبُ الإعارة — 1.2.3: مصدرٌ واحد للّوحة و`/admin/library/hub`،
 * فلا يختلف رقمٌ بين الموقع والتطبيق.
 */
class LibraryHubQuery
{
    public function __construct(private readonly LibraryLeaderboardQuery $leaderboard) {}

    /**
     * @return array{books: int, pages: int}
     */
    public function month(Institute $institute): array
    {
        $loans = $this->loans($institute)->returned()
            ->whereNot('level', ReadingLevel::Returned->value)
            ->whereDate('returned_on', '>=', Carbon::today()->startOfMonth());

        return [
            'books' => (clone $loans)->count(),
            'pages' => (int) (clone $loans)->join('library_books', 'library_books.id', '=', 'library_loans.library_book_id')->sum('library_books.pages'),
        ];
    }

    /**
     * @return Collection<int, LibraryLoan>
     */
    public function dueSoon(Institute $institute): Collection
    {
        return $this->loans($institute)->open()
            ->whereDate('due_on', '<=', Carbon::today()->addDays(3))
            ->with(['book.shelf', 'student'])
            ->orderBy('due_on')
            ->limit(6)
            ->get();
    }

    /**
     * @return Collection<int, LibraryLoan>
     */
    public function recent(Institute $institute): Collection
    {
        return $this->loans($institute)->returned()->with(['book.shelf', 'student'])->latest('returned_on')->latest('id')->limit(6)->get();
    }

    /**
     * @return Collection<int, LibraryBook>
     */
    public function popular(Institute $institute): Collection
    {
        return LibraryBook::query()
            ->where('institute_id', $institute->id)
            ->with('shelf')
            ->whereHas('loans', $read = fn ($loans) => $loans->whereNotNull('returned_on')->whereNot('level', ReadingLevel::Returned->value))
            ->withCount(['loans as reads_count' => $read])
            ->orderByDesc('reads_count')
            ->limit(8)
            ->get();
    }

    /**
     * أوائلُ الشهر من كلّ المستويات، الأعلى نقاطاً أوّلاً.
     *
     * @return list<array<string, mixed>>
     */
    public function leaders(Institute $institute): array
    {
        $board = $this->leaderboard->build($institute, 'month', forStaff: true);

        return collect($board['levels'])
            ->flatMap(fn (array $level) => collect($level['entries'])->take(1)->map(fn (array $entry) => [...$entry, 'level' => $level['level']]))
            ->sortByDesc('points')
            ->take(3)
            ->values()
            ->all();
    }

    public function challenge(Institute $institute): ?LibraryChallenge
    {
        return LibraryChallenge::query()
            ->where('institute_id', $institute->id)
            ->runningOn(Carbon::today()->toDateString())
            ->withCount('completions')
            ->orderBy('ends_on')
            ->first();
    }

    /**
     * مَن استعار في الأيام الأخيرة — يُختار بنقرةٍ قبل أن يُكتب اسمُه: أكثرُ المستعيرين يعودون.
     *
     * @return Collection<int, Student>
     */
    public function recentReaders(Institute $institute): Collection
    {
        $ids = $this->loans($institute)
            ->latest('loaned_on')
            ->latest('id')
            ->limit(40)
            ->pluck('student_id')
            ->unique()
            ->take(8);

        return Student::query()->whereIn('id', $ids)->get()->sortBy(fn (Student $student) => $ids->search($student->id))->values();
    }

    /**
     * @return Collection<int, Student>
     */
    public function matchingReaders(Institute $institute, string $search): Collection
    {
        $q = trim($search);

        if (mb_strlen($q) < 2) {
            return new Collection;
        }

        return Student::query()
            ->where('institute_id', $institute->id)
            ->where(fn ($query) => $query->where('first_name', 'like', "%{$q}%")
                ->orWhere('family_name', 'like', "%{$q}%")
                ->orWhere('registration_no', 'like', "%{$q}%"))
            ->withCount(['libraryLoans as open_loans_count' => fn ($loans) => $loans->whereNull('returned_on')])
            ->limit(6)
            ->get();
    }

    /**
     * @return Builder<LibraryLoan>
     */
    private function loans(Institute $institute): Builder
    {
        return LibraryLoan::query()->whereHas('student', fn ($query) => $query->where('institute_id', $institute->id));
    }
}
