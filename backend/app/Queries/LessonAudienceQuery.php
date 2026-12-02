<?php

namespace App\Queries;

use App\Enums\EnrollmentStatus;
use App\Enums\LessonAudience;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * ✅ م.12.1 — جمهورُ الدرس الجماعي في يومٍ بعينه: من كان مسجَّلاً ذلك اليوم في حلقةٍ من حلقات الدرس، أو في أيّ حلقةٍ
 * من حلقات المعهد إن كان الدرسُ للمعهد كلّه.
 *
 * بشروط كشف الحلقة نفسها (RosterQuery): التسجيلُ من `enrolled_on` إلى `left_on` شاملاً، ولا تسجيلَ أُنهي بلا تاريخ،
 * ولا طالبَ محذوف.
 *
 * 🔄 1.5.1 — ودرسُ المعهد كلِّه بـ`include_unassigned` يضمّ معهم كلَّ طالبٍ نشطٍ في المعهد لا حلقةَ له يومَها، ممن سُجّل
 * في المعهد قبله أو فيه — فيُعدّ في «لم يُسجَّل» ويُكتب غائباً عند «إنهاء الدرس». وبدونه يُسجَّل إن حضر «ضيفاً».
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

        $audience = $query->get()
            ->unique('student_id')
            ->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->student_id => [
                'student_id' => $enrollment->student_id,
                'name' => $enrollment->student->full_name,
                'circle' => $enrollment->courseCircle?->circle?->name,
                'circle_id' => $enrollment->courseCircle?->circle_id,
            ]]);

        if ($lesson->audience === LessonAudience::Institute && $lesson->include_unassigned) {
            $audience = $audience->union($this->unassigned($lesson, $date, $audience->keys()->all()));
        }

        return $audience->sortBy('name');
    }

    /**
     * طلابُ المعهد النشطون بلا حلقةٍ يومَ الموعد: لا تسجيلَ لهم يومَها، وسُجّلوا في المعهد قبله أو فيه.
     *
     * @param  list<int>  $assigned
     * @return Collection<int, array{student_id: int, name: string, circle: null, circle_id: null}>
     */
    private function unassigned(Lesson $lesson, string $date, array $assigned): Collection
    {
        return Student::query()
            ->where('institute_id', $lesson->institute_id)
            ->where('status', StudentStatus::Active)
            ->whereKeyNot($assigned)
            ->where(fn ($query) => $query->whereNull('registration_date')->orWhereDate('registration_date', '<=', $date))
            ->get()
            ->mapWithKeys(fn (Student $student): array => [$student->id => [
                'student_id' => $student->id,
                'name' => $student->full_name,
                'circle' => null,
                'circle_id' => null,
            ]]);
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
