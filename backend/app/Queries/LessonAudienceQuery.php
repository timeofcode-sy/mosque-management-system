<?php

namespace App\Queries;

use App\Enums\EnrollmentStatus;
use App\Enums\LessonAudience;
use App\Models\Enrollment;
use App\Models\Lesson;
use Illuminate\Support\Collection;

/**
 * ✅ م.12.1 — جمهورُ الدرس الجماعي في يومٍ بعينه: من كان مسجَّلاً ذلك اليوم في حلقةٍ من حلقات الدرس، أو في أيّ حلقةٍ
 * من حلقات المعهد إن كان الدرسُ للمعهد كلّه.
 *
 * بشروط كشف الحلقة نفسها (RosterQuery): التسجيلُ من `enrolled_on` إلى `left_on` شاملاً، ولا تسجيلَ أُنهي بلا تاريخ،
 * ولا طالبَ محذوف. فالطالبُ بلا حلقةٍ ليس في جمهور درسٍ للمعهد كلّه، ويُسجَّل إن حضر «ضيفاً».
 *
 * ونظيرُه في التطبيقات `LessonRepository._audienceOn` في mousqe_core.
 */
class LessonAudienceQuery
{
    /**
     * الطلابُ وحلقةُ كلٍّ منهم يومَها — مفهرسين بمعرّف الطالب، مرتّبين بالاسم. والطالبُ في حلقتين يُذكر مرّةً.
     *
     * @return Collection<int, array{student_id: int, name: string, circle: string|null, circle_id: int|null}>
     */
    public function on(Lesson $lesson, string $date): Collection
    {
        $query = Enrollment::query()
            ->with(['student', 'courseCircle.circle'])
            ->whereHas('student', fn ($student) => $student->where('institute_id', $lesson->institute_id))
            ->where(fn ($query) => $query->whereNull('enrolled_on')->orWhereDate('enrolled_on', '<=', $date))
            ->where(fn ($query) => $query->whereNull('left_on')->orWhereDate('left_on', '>=', $date))
            ->where(fn ($query) => $query->where('status', EnrollmentStatus::Active)->orWhereNotNull('left_on'));

        if ($lesson->audience === LessonAudience::Circles) {
            $circleIds = $lesson->lessonCircles()->pluck('circle_id');
            $query->whereHas('courseCircle', fn ($courseCircle) => $courseCircle->whereIn('circle_id', $circleIds));
        }

        return $query->get()
            ->unique('student_id')
            ->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->student_id => [
                'student_id' => $enrollment->student_id,
                'name' => $enrollment->student->full_name,
                'circle' => $enrollment->courseCircle?->circle?->name,
                'circle_id' => $enrollment->courseCircle?->circle_id,
            ]])
            ->sortBy('name');
    }

    /**
     * معرّفاتُ الجمهور وحدها.
     *
     * @return list<int>
     */
    public function studentIds(Lesson $lesson, string $date): array
    {
        return array_keys($this->on($lesson, $date)->all());
    }
}
