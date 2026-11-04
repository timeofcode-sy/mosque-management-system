<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryShelf;

/**
 * إضافةُ كتابٍ إلى الفهرس أو تحريرُه — م.10.2. القيمُ متحقَّقٌ منها بـLibraryForm::bookRules.
 *
 * والغلافُ خارجَ هذا الإجراء: يُرفع بعد الحفظ بـReplaceStoredImage كصورة الإعلان.
 */
class SaveLibraryBook
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function handle(Institute $institute, array $validated, ?LibraryBook $book = null): LibraryBook
    {
        $shelf = LibraryShelf::query()->where('institute_id', $institute->id)->where('uuid', $validated['shelf_uuid'])->firstOrFail();
        $book ??= new LibraryBook(['institute_id' => $institute->id]);

        $book->fill([
            'library_shelf_id' => $shelf->id,
            'code' => trim((string) $validated['code']),
            'title' => trim((string) $validated['title']),
            'author' => blank($validated['author'] ?? null) ? null : trim((string) $validated['author']),
            'pages' => (int) ($validated['pages'] ?? 0),
            'copies' => max(1, (int) ($validated['copies'] ?? 1)),
            'loanable' => (bool) ($validated['loanable'] ?? ! $shelf->is_reference),
            'age_min' => $validated['age_min'] ?? null,
            'age_max' => $validated['age_max'] ?? null,
            'notes' => blank($validated['notes'] ?? null) ? null : trim((string) $validated['notes']),
        ])->save();

        return $book;
    }
}
