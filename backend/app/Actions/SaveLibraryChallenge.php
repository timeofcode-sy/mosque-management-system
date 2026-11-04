<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\LibraryChallenge;
use App\Models\LibraryShelf;

/**
 * تحدّياتُ القراءة — م.10.2. القيمُ متحقَّقٌ منها بـLibraryForm::challengeRules.
 */
class SaveLibraryChallenge
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function handle(Institute $institute, array $validated, ?LibraryChallenge $challenge = null): LibraryChallenge
    {
        $shelfId = blank($validated['shelf_uuid'] ?? null)
            ? null
            : LibraryShelf::query()->where('institute_id', $institute->id)->where('uuid', $validated['shelf_uuid'])->value('id');

        $challenge ??= new LibraryChallenge(['institute_id' => $institute->id]);

        $challenge->fill([
            'title' => trim((string) $validated['title']),
            'description' => blank($validated['description'] ?? null) ? null : trim((string) $validated['description']),
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'],
            'target_books' => (int) $validated['target_books'],
            'target_pages' => $validated['target_pages'] ?? null,
            'library_shelf_id' => $shelfId,
            'circle_level' => blank($validated['circle_level'] ?? null) ? null : $validated['circle_level'],
            'reward_points' => $validated['reward_points'],
        ])->save();

        return $challenge;
    }
}
