<?php

namespace App\Actions;

use App\Models\CourseCircle;
use App\Models\Shift;
use RuntimeException;

/**
 * تعديلُ تشغيل حلقةٍ في دورتها: الدوامُ والقاعةُ والطاقةُ الاستيعابية.
 *
 * نظيرُ RunCircleInCourse بعد التشغيل — كانت هذه القيمُ تُكتب مرّةً عند التفعيل ولا تُصحَّح
 * بعده. الجلساتُ والتسجيلاتُ معلّقةٌ على الصفّ نفسه فلا يمسّها التعديل.
 */
class UpdateCourseCircle
{
    public function handle(CourseCircle $courseCircle, Shift $shift, ?string $room = null, ?int $capacity = null): CourseCircle
    {
        if ($shift->course_id !== $courseCircle->course_id) {
            throw new RuntimeException('الدوام المختار ليس من دورة هذه الحلقة.');
        }

        $enrolled = $courseCircle->activeEnrollments()->count();

        if ($capacity !== null && $capacity < $enrolled) {
            throw new RuntimeException("الطاقة الاستيعابية أقلّ من عدد المسجَّلين الآن ({$enrolled}).");
        }

        $courseCircle->update([
            'shift_id' => $shift->id,
            'room' => $room !== null && trim($room) !== '' ? trim($room) : null,
            'capacity' => $capacity,
        ]);

        return $courseCircle->refresh();
    }
}
