<?php

namespace Tests\Feature\Livewire;

use App\Enums\AttendanceStatus;
use App\Enums\TeacherRole;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Badge;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * صفحاتُ المشرف والأستاذ التي كانت في التطبيق وحده: سجلُّ الجلسات، والحلقاتُ للاطّلاع،
 * وكتالوجُ الشارات بلا تحرير، والطلابُ بلا حلقة.
 */
class StaffReadPagesTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private CourseCircle $own;

    private CourseCircle $other;

    private Student $mine;

    private Student $theirs;

    private User $teacher;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->own = $this->makeCourseCircle('حلقة النور');
        $this->other = $this->makeCourseCircle('حلقة الهدى');
        $this->mine = $this->enrolled($this->own, 'زيد');
        $this->theirs = $this->enrolled($this->other, 'سالم');

        $this->teacher = User::factory()->create();
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $this->teacher->id]);
        CourseCircleTeacher::create(['course_circle_id' => $this->own->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main, 'joined_on' => now()->subMonth()]);
        $this->assignRole($this->teacher, 'teacher');

        $this->supervisor = User::factory()->create();
        $this->assignRole($this->supervisor, 'supervisor');
    }

    private function enrolled(CourseCircle $circle, string $name): Student
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => $name]);
        Enrollment::factory()->create(['course_circle_id' => $circle->id, 'student_id' => $student->id]);

        return $student;
    }

    public function test_the_session_log_counts_each_session_and_stays_within_the_teachers_circles(): void
    {
        foreach ([[$this->own, $this->mine, '2026-01-04'], [$this->other, $this->theirs, '2026-01-06']] as [$circle, $student, $date]) {
            $session = AttendanceSession::factory()->create(['course_circle_id' => $circle->id, 'session_date' => $date]);
            Attendance::factory()->create(['attendance_session_id' => $session->id, 'student_id' => $student->id, 'status' => AttendanceStatus::Absent]);
        }

        $this->actingAs($this->supervisor);
        $page = Livewire::test('pages::attendance.log')->assertSee('2026-01-04')->assertSee('2026-01-06');
        $this->assertSame(1, (int) $page->instance()->sessions->first()->absent_count);
        $page->set('circle', (string) $this->own->id)->assertSee('2026-01-04')->assertDontSee('2026-01-06');

        $this->actingAs($this->teacher);
        Livewire::test('pages::attendance.log')
            ->assertSee('2026-01-04')->assertDontSee('2026-01-06')
            ->set('circle', (string) $this->other->id)
            ->assertDontSee('2026-01-06');
    }

    public function test_circles_are_read_without_editing_and_the_teacher_sees_only_their_own(): void
    {
        $this->actingAs($this->supervisor);
        Livewire::test('pages::circles.browse')
            ->assertSee('حلقة النور')->assertSee('حلقة الهدى')
            ->set('openUuid', $this->other->uuid)->assertSee('سالم');
        $this->get(route('circles.index'))->assertForbidden();

        $this->actingAs($this->teacher);
        Livewire::test('pages::circles.browse')
            ->assertSee('حلقة النور')->assertDontSee('حلقة الهدى')
            ->set('openUuid', $this->own->uuid)->assertSee('زيد')
            ->set('openUuid', $this->other->uuid)->assertDontSee('سالم');
    }

    public function test_the_badge_catalogue_is_read_only_for_those_who_only_award(): void
    {
        $badge = Badge::factory()->create(['institute_id' => $this->institute->id, 'name' => 'وسام الهمة', 'is_active' => true]);

        $this->actingAs($this->supervisor);
        $this->get(route('badges.index'))->assertOk()->assertSee('وسام الهمة')->assertDontSee('شارة جديدة')->assertDontSee('data-test="save-badge"', false);

        foreach ([['create'], ['edit', $badge->id], ['save'], ['toggle', $badge->id], ['delete', $badge->id]] as $call) {
            Livewire::test('pages::badges.index')->call(...$call)->assertForbidden();
        }

        $this->assertTrue($badge->fresh()->is_active);

        $this->actingAs($this->admin);
        Livewire::test('pages::badges.index')->assertSee('شارة جديدة')->call('toggle', $badge->id);
        $this->assertFalse($badge->fresh()->is_active);
    }

    public function test_the_supervisor_enrols_a_student_who_has_no_circle(): void
    {
        $free = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'طارق', 'status' => 'active']);

        $this->actingAs($this->supervisor);
        Livewire::test('pages::students.unassigned')
            ->assertSee('طارق')->assertDontSee('سالم')
            ->call('enroll', $free->id)->assertHasErrors("target.{$free->id}")
            ->set("target.{$free->id}", $this->own->id)
            ->call('enroll', $free->id)->assertHasNoErrors()
            ->assertDontSee('طارق '.$free->father_name);

        $this->assertSame($this->own->id, $free->enrollments()->sole()->course_circle_id);
    }
}
