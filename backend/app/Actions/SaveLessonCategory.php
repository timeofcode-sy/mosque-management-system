<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\LessonCategory;

/**
 * ✅ م.12.1 — حفظُ تصنيف دروسٍ جماعية (إنشاءً أو تعديلاً). القواعدُ في LessonForm::categoryRules.
 */
class SaveLessonCategory
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Institute $institute, array $attributes, ?LessonCategory $category = null): LessonCategory
    {
        $category ??= new LessonCategory(['institute_id' => $institute->id]);

        $category->fill([
            'name' => trim((string) $attributes['name']),
            'color' => $attributes['color'] ?? $category->color,
            'sort_order' => (int) ($attributes['sort_order'] ?? $category->sort_order ?? 0),
            'is_active' => (bool) ($attributes['is_active'] ?? $category->is_active ?? true),
            'notes' => $attributes['notes'] ?? null,
        ])->save();

        return $category->refresh();
    }
}
