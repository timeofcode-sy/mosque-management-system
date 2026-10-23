<?php

namespace App\Actions;

use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Circle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * حذفُ حلقة (حذفاً ليّناً): تختفي من القائمة ومن تشغيلها في الدورات غير المؤرشفة، ويبقى تاريخُها.
 *
 * - حلقةٌ فيها طلابٌ مسجَّلون الآن لا تُحذف: يُنقلون أو يُسجَّل انسحابُهم أولاً — نظيرُ «دوامٌ تعمل فيه حلقات».
 * - تشغيلُها في الدورة الجارية والمسودّات يُحذف معها، وإسناداتُ أساتذته تُنهى (`left_on` اليوم)،
 *   فلا تبقى في التفقّد ولا في «حلقاتي» عند الأستاذ.
 * - تشغيلُها في الدورات المؤرشفة يبقى سجلّاً، وCourseCircle::circle() يقرأ اسمَها وإن حُذفت.
 *
 * والكتابةُ بالنماذج لا باستعلامٍ جماعي، فيصل الحذفُ التطبيقاتِ في المزامنة.
 */
class DeleteCircle
{
    public function handle(Circle $circle): void
    {
        $runs = $circle->courseCircles()
            ->whereHas('course', fn ($query) => $query->where('status', '!=', CourseStatus::Archived))
            ->get();

        $enrolled = Enrollment::query()
            ->whereIn('course_circle_id', $runs->modelKeys())
            ->where('status', EnrollmentStatus::Active)
            ->exists();

        if ($enrolled) {
            throw new RuntimeException('لا يمكن حذف حلقة فيها طلاب مسجَّلون — انقلهم إلى حلقة أخرى أو سجّل انسحابهم أولاً.');
        }

        DB::transaction(function () use ($circle, $runs): void {
            foreach ($runs as $run) {
                $run->courseCircleTeachers()
                    ->whereNull('left_on')
                    ->get()
                    ->each(fn (CourseCircleTeacher $assignment) => $assignment->update(['left_on' => Carbon::today()->toDateString()]));

                $run->delete();
            }

            $circle->delete();
        });
    }
}
