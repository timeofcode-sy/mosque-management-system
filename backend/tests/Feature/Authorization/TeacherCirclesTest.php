<?php

namespace Tests\Feature\Authorization;

use App\Models\AbsenceExcuse;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\JuzExam;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * الأستاذُ في الموقع لا يرى ولا يكتب إلا في حلقاته — كما في التطبيق.
 */
class TeacherCirclesTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private CourseCircle $own;

    private CourseCircle $other;

    private Student $mine;

    private Student $stranger;

    private User $teacherUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->own = $this->makeCourseCircle('حلقتي');
        $this->other = $this->makeCourseCircle('حلقةُ زميلي');
        $this->mine = $this->studentIn($this->own, 'طالبي');
        $this->stranger = $this->studentIn($this->other, 'غريبي');

        $this->teacherUser = User::factory()->create();
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $this->teacherUser->id]);
        CourseCircleTeacher::create([
            'course_circle_id' => $this->own->id,
            'teacher_id' => $teacher->id,
            'role' => 'main',
            'joined_on' => now()->subMonth()->toDateString(),
        ]);
        $this->assignRole($this->teacherUser, 'teacher');
    }

    private function studentIn(CourseCircle $courseCircle, string $name): Student
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => $name]);
        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);

        return $student;
    }

    private function asTeacher(): self
    {
        $this->actingAs($this->teacherUser->fresh());

        return $this;
    }

    public function test_the_attendance_board_lists_only_the_teachers_circles(): void
    {
        $this->asTeacher()->get(route('attendance.index'))->assertOk()->assertSee('حلقتي')->assertDontSee('حلقةُ زميلي');
    }

    public function test_a_teacher_cannot_open_a_colleagues_session(): void
    {
        $this->asTeacher();

        $this->get(route('attendance.take', $this->own))->assertOk();
        $this->get(route('attendance.take', $this->other))->assertForbidden();
        $this->assertDatabaseMissing('attendance_sessions', ['course_circle_id' => $this->other->id]);
    }

    public function test_excuses_exams_and_their_forms_are_limited_to_own_students(): void
    {
        foreach ([$this->mine, $this->stranger] as $student) {
            AbsenceExcuse::factory()->create(['student_id' => $student->id]);
            JuzExam::factory()->create(['student_id' => $student->id]);
        }

        $this->asTeacher();

        $this->get(route('excuses.index'))->assertOk()->assertSee('طالبي')->assertDontSee('غريبي');
        $this->get(route('exams.index'))->assertOk()->assertSee('طالبي')->assertDontSee('غريبي');

        Livewire::test('pages::excuses.index')
            ->call('startReview', AbsenceExcuse::query()->where('student_id', $this->stranger->id)->sole())
            ->assertForbidden();
        Livewire::test('pages::excuses.index')
            ->set('studentId', $this->stranger->id)->set('from_date', '2026-12-01')->set('to_date', '2026-12-01')->set('reason', 'سفر')
            ->call('save')
            ->assertForbidden();
    }

    public function test_reports_and_stats_show_own_circles_only(): void
    {
        $this->asTeacher();

        foreach (['reports.index', 'reports.custom', 'reports.print.custom', 'stats.index'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('غريبي')->assertDontSee('حلقةُ زميلي');
        }

        $this->get(route('reports.print.circle', $this->own))->assertOk();
        $this->get(route('reports.print.circle', $this->other))->assertForbidden();
        $this->get(route('reports.print.points', $this->other))->assertForbidden();
        $this->get(route('reports.print.student', $this->stranger))->assertForbidden();
        $this->get(route('reports.print.student', $this->mine))->assertOk();
    }

    public function test_the_report_api_is_limited_too(): void
    {
        $this->asTeacher();

        $names = fn (string $url, string $path): array => collect($this->getJson($url)->assertOk()->json($path))->pluck('name')->all();

        $this->assertSame([$this->mine->full_name], $names('/api/v1/admin/reports?entity=students', 'data.groups.0.rows'));
        $this->assertSame(['حلقتي'], $names('/api/v1/admin/stats?entity=circles', 'data.rows'));
    }

    public function test_a_teacher_reads_the_profile_of_own_students_without_editing(): void
    {
        $this->asTeacher();

        $this->get(route('students.show', $this->mine))->assertOk()->assertDontSee(route('students.edit', $this->mine));
        $this->get(route('students.show', $this->stranger))->assertForbidden();
        $this->get(route('students.edit', $this->mine))->assertForbidden();
        Livewire::test('pages::students.show', ['student' => $this->mine])->call('saveProgress')->assertForbidden();
    }

    public function test_a_supervisor_still_sees_every_circle(): void
    {
        $this->get(route('attendance.index', ['date' => now()->startOfWeek(0)->toDateString()]))->assertSee('حلقتي')->assertSee('حلقةُ زميلي');
        $this->get(route('attendance.take', $this->other))->assertOk();
    }
}
