<?php

use App\Enums\EnrollmentStatus;
use App\Enums\SessionStatus;
use App\Models\Attendance;
use App\Models\Enrollment;
use App\Models\StudentTransfer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;

/**
 * 🔄 1.1.0: يصلح ما تركه النقلُ قبل الإصلاح — الطالبُ في كشف حلقتين يومَ نقله، وصفوفُه في القديمة بعده.
 *
 * لكل نقلٍ مسجَّل: التسجيلُ القديم الذي أُغلق يومَ النقل نفسَه يُغلق باليوم السابق (TransferStudent)،
 * وصفوفُ الطالب في جلسات القديمة غير المقفلة من يوم النقل فصاعداً تُحذف حذفاً ليّناً — فهي قابلةٌ
 * للاسترجاع، والنشرُ يأخذ نسخةً احتياطية قبل الترحيل. والكتابةُ بالنماذج فيصل التصحيحُ الأجهزةَ في المزامنة.
 *
 * آمنٌ للتكرار: التسجيلُ المصحَّح لا يطابق `left_on = transferred_on` بعدها، والصفُّ المحذوف لا يُعاد حذفُه.
 */
return new class extends Migration
{
    public function up(): void
    {
        StudentTransfer::query()->orderBy('id')->each(function (StudentTransfer $transfer): void {
            $date = Carbon::parse($transfer->transferred_on)->toDateString();

            Enrollment::query()
                ->where('student_id', $transfer->student_id)
                ->where('course_circle_id', $transfer->from_course_circle_id)
                ->where('status', EnrollmentStatus::Transferred)
                ->whereDate('left_on', $date)
                ->get()
                ->each(fn (Enrollment $enrollment) => $enrollment->update([
                    'left_on' => Carbon::parse($date)->subDay()->toDateString(),
                ]));

            Attendance::query()
                ->where('student_id', $transfer->student_id)
                ->whereHas('attendanceSession', fn ($query) => $query
                    ->where('course_circle_id', $transfer->from_course_circle_id)
                    ->whereDate('session_date', '>=', $date)
                    ->where('status', '!=', SessionStatus::Locked))
                ->get()
                ->each(fn (Attendance $attendance) => $attendance->delete());
        });
    }

    public function down(): void
    {
        // لا رجعة آلية: الصفوفُ محذوفةٌ حذفاً ليّناً تُسترجع يدوياً إن لزم، والنسخةُ الاحتياطية قبل الترحيل.
    }
};
