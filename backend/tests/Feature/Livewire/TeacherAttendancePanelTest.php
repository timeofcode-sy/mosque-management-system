<?php

namespace Tests\Feature\Livewire;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceSession;
use App\Models\CourseCircleTeacher;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Queries\TeacherAttendanceQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * متابعةُ تفقّد الأساتذة: ما سُجِّل لكل أستاذ في جلسات حلقاته، وما لم يُسجَّل.
 */
class TeacherAttendancePanelTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 10:00:00');
        $this->buildInstitute();
        $this->actingAs($this->admin);
    }

    public function test_each_teacher_is_counted_over_the_sessions_of_his_circles(): void
    {
        $courseCircle = $this->makeCourseCircle('حلقة الفجر');
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id, 'display_name' => 'أبو مازن']);
        CourseCircleTeacher::factory()->create([
            'course_circle_id' => $courseCircle->id,
            'teacher_id' => $teacher->id,
            'joined_on' => '2026-10-01',
            'left_on' => null,
        ]);

        $present = AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id, 'session_date' => '2026-10-13']);
        $late = AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id, 'session_date' => '2026-10-14']);
        AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id, 'session_date' => '2026-10-15']);
        // خارج المدى: لا يُعدّ.
        AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id, 'session_date' => '2026-09-01']);

        TeacherAttendance::factory()->create(['attendance_session_id' => $present->id, 'teacher_id' => $teacher->id, 'status' => AttendanceStatus::Present, 'late_minutes' => null]);
        TeacherAttendance::factory()->create(['attendance_session_id' => $late->id, 'teacher_id' => $teacher->id, 'status' => AttendanceStatus::Late, 'late_minutes' => 12]);

        $row = app(TeacherAttendanceQuery::class)->summary($this->course, '2026-10-09', '2026-10-15')->sole();

        $this->assertSame(3, $row['sessions']);
        $this->assertSame(1, $row['present']);
        $this->assertSame(1, $row['late']);
        $this->assertSame(1, $row['unrecorded']);
        $this->assertSame(12, $row['late_minutes']);
        $this->assertSame(100.0, $row['rate']);

        $log = app(TeacherAttendanceQuery::class)->log($teacher, $this->course, '2026-10-09', '2026-10-15');
        $this->assertSame(['2026-10-15', '2026-10-14', '2026-10-13'], $log->pluck('date')->all());
        $this->assertNull($log->first()['status']);

        Livewire::test('pages::teacher-attendance.index')
            ->assertSee('أبو مازن')
            ->assertSee('حلقة الفجر')
            ->call('showLog', $teacher->id)
            ->assertSee('بلا تسجيل');
    }

    public function test_the_page_renders_for_an_institute_admin(): void
    {
        $this->get(route('teacher-attendance.index'))->assertOk()->assertSee('تفقّد الأساتذة');
    }
}
