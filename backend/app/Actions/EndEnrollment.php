<?php

namespace App\Actions;

use App\Enums\EnrollmentStatus;
use App\Enums\SessionStatus;
use App\Models\Attendance;
use App\Models\Enrollment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 🔄 1.5.0 — إنهاءُ تسجيل طالبٍ في حلقة: نقلاً، أو انسحاباً، أو بتغيّر حالته، أو بحذفه.
 *
 * `left_on` آخرُ يومٍ في الحلقة (RosterQuery)، فيُغلق التسجيلُ **باليوم السابق** لتاريخ الإنهاء، ويُحذف حذفاً
 * ليّناً ما زُرع للطالب في جلسات الحلقة من ذلك اليوم فصاعداً (يصل الأجهزةَ حذفاً). والجلسةُ المقفلة لا تُمسّ.
 *
 * كان هذا في النقل وحده. أما الانسحابُ من اللوحة فكان يُغلق باليوم نفسه فيبقى الطالبُ في كشف يومه، وتغيُّرُ حالة
 * الطالب (منسحب أو مفصول) وحذفُه لا يمسّان تسجيلَه أصلاً: فيبقى في كشف الحلقة وتفقّدها بينما العدّادُ لا يحسبه.
 */
class EndEnrollment
{
    public function handle(Enrollment $enrollment, EnrollmentStatus $status = EnrollmentStatus::Left, ?string $endedOn = null): Enrollment
    {
        if ($enrollment->status !== EnrollmentStatus::Active && $enrollment->left_on !== null) {
            return $enrollment;
        }

        $date = Carbon::parse($endedOn ?? Carbon::today()->toDateString())->toDateString();

        return DB::transaction(function () use ($enrollment, $status, $date): Enrollment {
            $enrollment->update([
                'status' => $status,
                'left_on' => Carbon::parse($date)->subDay()->toDateString(),
            ]);

            $this->leaveSessionsFrom($enrollment, $date);

            return $enrollment;
        });
    }

    /**
     * ينهي كلَّ تسجيلٍ جارٍ للطالب — عند تغيّر حالته أو حذفه.
     */
    public function allOf(int $studentId, ?string $endedOn = null): void
    {
        Enrollment::query()
            ->where('student_id', $studentId)
            ->where('status', EnrollmentStatus::Active)
            ->get()
            ->each(fn (Enrollment $enrollment) => $this->handle($enrollment, EnrollmentStatus::Left, $endedOn));
    }

    /**
     * صفوفُ الطالب في جلسات الحلقة من يوم الإنهاء فصاعداً — غير المقفلة.
     */
    private function leaveSessionsFrom(Enrollment $enrollment, string $date): void
    {
        Attendance::query()
            ->where('student_id', $enrollment->student_id)
            ->whereHas('attendanceSession', fn ($query) => $query
                ->where('course_circle_id', $enrollment->course_circle_id)
                ->whereDate('session_date', '>=', $date)
                ->where('status', '!=', SessionStatus::Locked))
            ->get()
            ->each(fn (Attendance $attendance) => $attendance->delete());
    }
}
