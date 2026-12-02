<?php

namespace App\Actions;

use App\Enums\LessonAudience;
use App\Enums\LessonSchedule;
use App\Models\Institute;
use App\Models\Lesson;
use App\Models\LessonCircle;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ✅ م.12.1 — حفظُ درسٍ جماعي وجمهوره. القواعدُ في LessonForm::lessonRules، والملكيةُ في LessonForm::ownershipError.
 *
 * الحلقاتُ صفوفٌ في `lesson_circles` تُضاف وتُحذف صفّاً صفّاً، فيصل الأجهزةَ كلُّ تغييرٍ فيها. والدرسُ للمعهد
 * كلّه لا حلقاتَ له. والدرسُ لمرة واحدة لا أيامَ له ولا نهاية: يومُه `starts_on`.
 */
class SaveLesson
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Institute $institute, array $attributes, ?Lesson $lesson = null, ?User $by = null): Lesson
    {
        return DB::transaction(function () use ($institute, $attributes, $lesson, $by): Lesson {
            $lesson ??= new Lesson(['institute_id' => $institute->id, 'created_by' => $by?->id]);

            $audience = LessonAudience::from((string) $attributes['audience']);
            $schedule = LessonSchedule::from((string) $attributes['schedule']);

            $lesson->fill([
                'title' => trim((string) $attributes['title']),
                'lesson_category_id' => $attributes['lesson_category_id'] ?? null,
                'presenter_name' => self::blankToNull($attributes['presenter_name'] ?? null),
                'presenter_teacher_id' => $attributes['presenter_teacher_id'] ?? null,
                'location' => self::blankToNull($attributes['location'] ?? null),
                'description' => self::blankToNull($attributes['description'] ?? null),
                'audience' => $audience,
                'include_unassigned' => (bool) ($attributes['include_unassigned'] ?? $lesson->include_unassigned ?? true),
                'schedule' => $schedule,
                'starts_on' => $attributes['starts_on'],
                'ends_on' => $schedule === LessonSchedule::Weekly ? ($attributes['ends_on'] ?? null) : null,
                'weekdays' => $schedule === LessonSchedule::Weekly
                    ? array_values(array_unique(array_map('intval', (array) ($attributes['weekdays'] ?? []))))
                    : null,
                'start_time' => self::blankToNull($attributes['start_time'] ?? null),
                'end_time' => self::blankToNull($attributes['end_time'] ?? null),
                'points' => self::points($attributes['points'] ?? null),
                'is_active' => (bool) ($attributes['is_active'] ?? $lesson->is_active ?? true),
            ])->save();

            $this->syncCircles($lesson, $audience === LessonAudience::Circles
                ? array_map('intval', (array) ($attributes['circle_ids'] ?? []))
                : []);

            return $lesson->refresh();
        });
    }

    /**
     * @param  list<int>  $circleIds
     */
    private function syncCircles(Lesson $lesson, array $circleIds): void
    {
        $lesson->lessonCircles()
            ->whereNotIn('circle_id', $circleIds)
            ->get()
            ->each(fn (LessonCircle $row) => $row->delete());

        $existing = $lesson->lessonCircles()->pluck('circle_id')->all();

        foreach (array_diff(array_unique($circleIds), $existing) as $circleId) {
            LessonCircle::create(['lesson_id' => $lesson->id, 'circle_id' => $circleId]);
        }
    }

    /**
     * نقاطُ الدرس الخاصة، أو null ليأخذ إعدادَ المعهد. والحالةُ الفارغة تأخذ إعدادَ المعهد وحدها.
     *
     * @return array<string, float>|null
     */
    private static function points(mixed $points): ?array
    {
        if (! is_array($points)) {
            return null;
        }

        $own = collect($points)
            ->only(['present', 'late', 'excused', 'absent'])
            ->reject(fn ($value) => $value === null || $value === '')
            ->map(fn ($value) => (float) $value)
            ->all();

        return $own === [] ? null : $own;
    }

    private static function blankToNull(mixed $value): ?string
    {
        return blank($value) ? null : trim((string) $value);
    }
}
