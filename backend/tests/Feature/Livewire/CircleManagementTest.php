<?php

namespace Tests\Feature\Livewire;

use App\Enums\EnrollmentStatus;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * حذفُ الحلقة، وإسنادُ الأساتذة إليها: من أُنهي إسنادُه لا يبقى اسمُه بجانبها، ومن أُسند لا يُعرض للإسناد ثانية.
 */
class CircleManagementTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_an_empty_circle_is_deleted_with_its_run_and_its_assignments_end(): void
    {
        $courseCircle = $this->makeCourseCircle('حلقة الفجر');
        $assignment = CourseCircleTeacher::factory()->create(['course_circle_id' => $courseCircle->id]);

        Livewire::test('pages::circles.index')
            ->call('delete', $courseCircle->circle->getRouteKey())
            ->assertHasNoErrors();

        $this->assertSoftDeleted($courseCircle->circle);
        $this->assertSoftDeleted($courseCircle);
        $this->assertNotNull($assignment->fresh()->left_on);
    }

    public function test_a_circle_with_enrolled_students_is_not_deleted(): void
    {
        $courseCircle = $this->makeCourseCircle();
        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'status' => EnrollmentStatus::Active]);

        Livewire::test('pages::circles.index')
            ->call('delete', $courseCircle->circle->getRouteKey());

        $this->assertNotSoftDeleted($courseCircle->circle);
        $this->assertNotSoftDeleted($courseCircle);
    }

    public function test_the_history_of_a_deleted_circle_still_reads_its_name(): void
    {
        $courseCircle = $this->makeCourseCircle('حلقة الفجر');
        $enrollment = Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'status' => EnrollmentStatus::Left]);

        Livewire::test('pages::circles.index')->call('delete', $courseCircle->circle->getRouteKey());

        $this->assertSame('حلقة الفجر', $enrollment->fresh()->courseCircle->circle->name);
    }

    public function test_an_ended_assignment_leaves_the_circles_list(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id, 'display_name' => 'الشيخ المنتهي']);
        $assignment = CourseCircleTeacher::factory()->create(['course_circle_id' => $courseCircle->id, 'teacher_id' => $teacher->id]);

        Livewire::test('pages::circles.index')->assertSee('الشيخ المنتهي');

        Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle])
            ->call('unassignTeacher', $assignment->getRouteKey());

        Livewire::test('pages::circles.index')->assertDontSee('الشيخ المنتهي');
    }

    public function test_teachers_already_on_the_circle_are_not_offered_again(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $assigned = Teacher::factory()->create(['institute_id' => $this->institute->id]);
        $free = Teacher::factory()->create(['institute_id' => $this->institute->id]);
        $assignment = CourseCircleTeacher::factory()->create(['course_circle_id' => $courseCircle->id, 'teacher_id' => $assigned->id]);

        $component = Livewire::test('pages::circles.show', ['courseCircle' => $courseCircle]);
        $offered = $component->instance()->assignableTeachers->modelKeys();

        $this->assertContains($free->id, $offered);
        $this->assertNotContains($assigned->id, $offered);

        // ومن أُنهي إسنادُه يعود قابلاً للإسناد.
        $component->call('unassignTeacher', $assignment->getRouteKey());

        $this->assertContains($assigned->id, $component->instance()->assignableTeachers->modelKeys());
    }
}
