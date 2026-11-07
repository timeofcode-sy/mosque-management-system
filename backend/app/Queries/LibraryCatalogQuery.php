<?php

namespace App\Queries;

use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * فهرسُ المكتبة — م.10.2: بحثٌ بالرمز والعنوان والمؤلف، وتصفيةٌ بالتصنيف والحالة، ومع كلّ كتاب
 * عددُ نسخه المُعارة الآن (`open_loans_count`) فتُحسب المتاحة.
 *
 * والأرقامُ الأربعة في رأس صفحة الإعارة (`overview`) كبطاقات ملف المكتبة القديم.
 */
class LibraryCatalogQuery
{
    public const STATUSES = ['available', 'loaned', 'internal'];

    /**
     * @param  array{q?: ?string, shelf?: ?string, status?: ?string, loanable?: mixed, sort?: ?string}  $filters
     * @return LengthAwarePaginator<int, LibraryBook>
     */
    public function search(Institute $institute, array $filters = [], int $perPage = 30): LengthAwarePaginator
    {
        $q = trim((string) ($filters['q'] ?? ''));

        return LibraryBook::query()
            ->where('institute_id', $institute->id)
            ->with('shelf')
            ->withCount('openLoans')
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('code', 'like', "%{$q}%")
                ->orWhere('title', 'like', "%{$q}%")
                ->orWhere('author', 'like', "%{$q}%")))
            ->when($filters['shelf'] ?? null, fn ($query, $uuid) => $query->whereHas('shelf', fn ($shelf) => $shelf->where('uuid', $uuid)))
            ->when(($filters['status'] ?? null) === 'internal', fn ($query) => $query->where('loanable', false))
            ->when(($filters['status'] ?? null) === 'loaned', fn ($query) => $query->has('openLoans'))
            ->when(($filters['status'] ?? null) === 'available', fn ($query) => $query
                ->where('loanable', true)
                ->whereRaw('(select count(*) from library_loans where library_loans.library_book_id = library_books.id and library_loans.returned_on is null and library_loans.deleted_at is null) < library_books.copies'))
            ->when(filter_var($filters['loanable'] ?? false, FILTER_VALIDATE_BOOL), fn ($query) => $query->where('loanable', true))
            ->when(($filters['sort'] ?? null) === 'latest', fn ($query) => $query->latest('id'), fn ($query) => $query->orderBy('code'))
            ->paginate($perPage);
    }

    /**
     * الرمزُ المقترح لكتابٍ جديد.
     */
    public function nextCode(Institute $institute): string
    {
        return (string) (LibraryBook::withTrashed()->where('institute_id', $institute->id)->count() + 1);
    }

    /**
     * @return array{loanable: int, reference: int, active: int, overdue: int, readers: int}
     */
    public function overview(Institute $institute): array
    {
        $books = LibraryBook::query()->where('institute_id', $institute->id);
        $loans = LibraryLoan::query()->whereHas('student', fn ($query) => $query->where('institute_id', $institute->id));

        return [
            'loanable' => (int) (clone $books)->where('loanable', true)->sum('copies'),
            'reference' => (clone $books)->where('loanable', false)->count(),
            'active' => (clone $loans)->open()->count(),
            'overdue' => (clone $loans)->open()->whereDate('due_on', '<', today())->count(),
            'readers' => (clone $loans)->returned()->distinct('student_id')->count('student_id'),
        ];
    }
}
