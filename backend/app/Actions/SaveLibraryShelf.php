<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\LibraryShelf;

/**
 * تصنيفاتُ المكتبة — م.10.2: إضافةٌ وتحرير، وبذرُ تصنيفات البداية لمعهدٍ يفعّل مكتبته.
 *
 * تغييرُ نقاط أساس تصنيفٍ يحكم ما يُرجع بعده؛ ما أُرجع نقاطُه مجمَّدة.
 */
class SaveLibraryShelf
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function handle(Institute $institute, array $validated, ?LibraryShelf $shelf = null): LibraryShelf
    {
        $shelf ??= new LibraryShelf([
            'institute_id' => $institute->id,
            'sort_order' => (int) LibraryShelf::query()->where('institute_id', $institute->id)->max('sort_order') + 10,
        ]);

        $shelf->fill([
            'name' => trim((string) $validated['name']),
            'base_points' => $validated['base_points'],
            'color' => $validated['color'] ?? $shelf->color ?? '#7D0A0A',
            'is_reference' => (bool) ($validated['is_reference'] ?? false),
            'sort_order' => $validated['sort_order'] ?? $shelf->sort_order,
        ])->save();

        return $shelf;
    }

    /**
     * يبذر تصنيفاتِ البداية لمعهدٍ لا تصنيفَ له (ولو محذوفاً) — عند أوّل تفعيلٍ للمكتبة.
     */
    public function ensureDefaults(Institute $institute): void
    {
        if (LibraryShelf::withTrashed()->where('institute_id', $institute->id)->exists()) {
            return;
        }

        foreach (LibraryShelf::DEFAULTS as $index => $shelf) {
            LibraryShelf::create([...$shelf, 'institute_id' => $institute->id, 'sort_order' => ($index + 1) * 10]);
        }
    }
}
