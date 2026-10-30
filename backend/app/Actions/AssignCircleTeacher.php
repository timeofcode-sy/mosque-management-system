<?php

namespace App\Actions;

use App\Enums\TeacherRole;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Teacher;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * 🔄 1.1.0 — إسنادُ أستاذٍ إلى حلقةٍ في دورتها، أو تغييرُ دوره فيها، أو إنهاءُ إسناده — من صفحة الحلقة في اللوحة ومن
 * برنامج الإدارة (`/admin/course-circles/{uuid}/teachers`). كانت الكتابةُ في صفحة اللوحة وحدها.
 *
 * والإنهاءُ إغلاقٌ بتاريخ (`left_on`) لا حذف: تبقى جلساتُه وتفقّدُه السابق منسوبةً إليه.
 */
class AssignCircleTeacher
{
    public function handle(CourseCircle $courseCircle, Teacher $teacher, TeacherRole $role): CourseCircleTeacher
    {
        if ($teacher->institute_id !== $courseCircle->course->institute_id) {
            throw new RuntimeException('هذا الأستاذ ليس من معهد الحلقة.');
        }

        $assignment = CourseCircleTeacher::query()
            ->where('course_circle_id', $courseCircle->id)
            ->where('teacher_id', $teacher->id)
            ->first();

        // إسنادٌ قائم يتغيّر دورُه ويبقى تاريخُ بدئه؛ والمنتهي يُفتح من جديد اليوم.
        if ($assignment !== null && $assignment->left_on === null) {
            $assignment->update(['role' => $role]);

            return $assignment;
        }

        return CourseCircleTeacher::updateOrCreate(
            ['course_circle_id' => $courseCircle->id, 'teacher_id' => $teacher->id],
            ['role' => $role, 'joined_on' => Carbon::today()->toDateString(), 'left_on' => null],
        );
    }

    public function end(CourseCircleTeacher $assignment): void
    {
        $assignment->update(['left_on' => Carbon::today()->toDateString()]);
    }
}
