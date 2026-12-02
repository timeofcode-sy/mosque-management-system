<?php

namespace App\Support;

use App\Enums\LessonAudience;
use App\Enums\LessonSchedule;
use App\Models\Institute;
use Illuminate\Validation\Rule;

/**
 * ✅ م.12.1 — قواعدُ استمارات الدروس الجماعية: يتحقّق بها REST برنامج الإدارة وصفحاتُ اللوحة، كـ LibraryForm.
 */
class LessonForm
{
    /**
     * @return array<string, mixed>
     */
    public static function categoryRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * المعرّفاتُ (التصنيف، والمُلقي، والحلقات) أرقامٌ في ملكية المعهد، يحسمها المستدعي قبل الحفظ.
     *
     * @return array<string, mixed>
     */
    public static function lessonRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'lesson_category_id' => ['nullable', 'integer'],
            'presenter_name' => ['nullable', 'string', 'max:120'],
            'presenter_teacher_id' => ['nullable', 'integer'],
            'location' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:4000'],
            'audience' => ['required', Rule::enum(LessonAudience::class)],
            'include_unassigned' => ['sometimes', 'boolean'],
            'circle_ids' => ['exclude_unless:audience,circles', 'required', 'array', 'min:1'],
            'circle_ids.*' => ['integer'],
            'schedule' => ['required', Rule::enum(LessonSchedule::class)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'weekdays' => ['exclude_unless:schedule,weekly', 'required', 'array', 'min:1'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'points' => ['nullable', 'array'],
            'points.present' => ['nullable', 'numeric', 'between:-100,100'],
            'points.late' => ['nullable', 'numeric', 'between:-100,100'],
            'points.excused' => ['nullable', 'numeric', 'between:-100,100'],
            'points.absent' => ['nullable', 'numeric', 'between:-100,100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function settingsRules(): array
    {
        return [
            'points' => ['required', 'array'],
            'points.present' => ['required', 'numeric', 'between:-100,100'],
            'points.late' => ['required', 'numeric', 'between:-100,100'],
            'points.excused' => ['required', 'numeric', 'between:-100,100'],
            'points.absent' => ['required', 'numeric', 'between:-100,100'],
        ];
    }

    /**
     * تحقّقٌ بعد القواعد: المعرّفاتُ في ملكية المعهد. يعيد رسالةَ الخطأ أو null.
     *
     * @param  array<string, mixed>  $data
     */
    public static function ownershipError(Institute $institute, array $data): ?string
    {
        if (filled($data['lesson_category_id'] ?? null)
            && ! $institute->lessonCategories()->whereKey($data['lesson_category_id'])->exists()) {
            return 'التصنيف غير موجود في هذا المعهد.';
        }

        if (filled($data['presenter_teacher_id'] ?? null)
            && ! $institute->teachers()->whereKey($data['presenter_teacher_id'])->exists()) {
            return 'الأستاذ غير موجود في هذا المعهد.';
        }

        $circleIds = array_map('intval', (array) ($data['circle_ids'] ?? []));

        if ($circleIds !== [] && $institute->circles()->whereKey($circleIds)->count() !== count(array_unique($circleIds))) {
            return 'في الحلقات المختارة حلقةٌ ليست من هذا المعهد.';
        }

        return null;
    }
}
