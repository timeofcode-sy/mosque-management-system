<?php

namespace Tests\Feature\Reports;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Enrollment;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\StudentPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ورقةُ التفقّد اليومي المطبوعة: أعمدتُها، ودقائقُ التأخّر في الملاحظة، وشعارُ المعهد بمستوى شعار النظام.
 */
class CircleDailyPrintTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    public function test_the_sheet_shows_recitations_and_points_and_folds_late_minutes_into_the_note(): void
    {
        $this->buildInstitute();
        $courseCircle = $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $enrollment = Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);
        $session = AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id, 'session_date' => '2026-10-20']);
        Attendance::factory()->create([
            'attendance_session_id' => $session->id,
            'student_id' => $student->id,
            'enrollment_id' => $enrollment->id,
            'status' => AttendanceStatus::Late,
            'late_minutes' => 12,
            'note' => 'نسي دفتره',
        ]);
        MemorizationLog::factory()->create([
            'student_id' => $student->id,
            'course_circle_id' => $courseCircle->id,
            'attendance_session_id' => $session->id,
            'date' => '2026-10-20',
            'from_surah' => 78, 'from_ayah' => 1, 'to_surah' => 78, 'to_ayah' => 40,
            'points' => 0,
        ]);
        StudentPoint::factory()->create([
            'student_id' => $student->id,
            'course_circle_id' => $courseCircle->id,
            'attendance_session_id' => $session->id,
            'points' => 5,
            'awarded_on' => '2026-10-20',
        ]);

        $this->get(route('reports.print.circle', [$courseCircle, 'date' => '2026-10-20']))
            ->assertOk()
            ->assertSee('التسميعات')
            ->assertSee('النقاط')
            ->assertSee('النبأ 1–40')
            ->assertSee('تأخّر 12 دقيقة · نسي دفتره')
            ->assertDontSee('رقم المعرف')
            ->assertDontSee('<th class="border border-line p-2 text-start">التأخّر</th>', false);
    }

    public function test_the_institute_logo_sits_in_the_header_beside_the_system_logo(): void
    {
        $this->buildInstitute();
        $this->institute->update(['logo_path' => 'institutes/logo.png']);
        $courseCircle = $this->makeCourseCircle();

        $this->get(route('reports.print.circle', $courseCircle))
            ->assertOk()
            ->assertSee('data-test="report-institute-logo"', false)
            ->assertSee('/storage/institutes/logo.png', false);
    }
}
