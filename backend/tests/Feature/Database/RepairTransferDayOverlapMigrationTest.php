<?php

namespace Tests\Feature\Database;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\SessionStatus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * نقلٌ جرى قبل الإصلاح: التسجيلُ القديم يُغلق باليوم السابق، وصفوفُه في القديمة بعد النقل تُحذف حذفاً ليّناً —
 * إلا ما في جلسةٍ مقفلة، وما قبل النقل يبقى.
 */
class RepairTransferDayOverlapMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_old_transfer_leaves_the_old_circle_the_day_before(): void
    {
        $institute = Institute::factory()->create();
        $course = Course::factory()->current()->create(['institute_id' => $institute->id]);
        $shift = Shift::factory()->create(['course_id' => $course->id]);
        $from = CourseCircle::factory()->create(['course_id' => $course->id, 'shift_id' => $shift->id]);
        $to = CourseCircle::factory()->create(['course_id' => $course->id, 'shift_id' => $shift->id]);
        $student = Student::factory()->create(['institute_id' => $institute->id]);

        // ما كان النقلُ يكتبه قبل الإصلاح: القديمُ يُغلق يومَ النقل نفسَه.
        $old = Enrollment::factory()->create([
            'course_circle_id' => $from->id, 'student_id' => $student->id,
            'status' => EnrollmentStatus::Transferred, 'enrolled_on' => '2026-10-01', 'left_on' => '2026-10-20',
        ]);
        Enrollment::factory()->create([
            'course_circle_id' => $to->id, 'student_id' => $student->id,
            'status' => EnrollmentStatus::Active, 'enrolled_on' => '2026-10-20',
        ]);
        StudentTransfer::create([
            'student_id' => $student->id, 'course_id' => $course->id,
            'from_course_circle_id' => $from->id, 'to_course_circle_id' => $to->id, 'transferred_on' => '2026-10-20',
        ]);

        $row = fn (string $date, SessionStatus $status = SessionStatus::Completed) => Attendance::factory()->create([
            'attendance_session_id' => AttendanceSession::factory()->create([
                'course_circle_id' => $from->id, 'session_date' => $date, 'status' => $status,
            ])->id,
            'student_id' => $student->id,
            'enrollment_id' => $old->id,
            'status' => AttendanceStatus::Present,
        ]);

        $before = $row('2026-10-19');
        $onTheDay = $row('2026-10-20');
        $after = $row('2026-10-22');
        $locked = $row('2026-10-23', SessionStatus::Locked);

        $migration = require database_path('migrations/2026_10_30_090000_repair_transfer_day_overlap.php');
        $migration->up();
        $migration->up(); // آمنٌ للتكرار.

        $this->assertSame('2026-10-19', $old->refresh()->left_on->toDateString());
        $this->assertFalse($before->refresh()->trashed());
        $this->assertTrue($onTheDay->refresh()->trashed());
        $this->assertTrue($after->refresh()->trashed());
        $this->assertFalse($locked->refresh()->trashed());
    }
}
