<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Circle;
use App\Models\Course;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Queries\OnboardingChecklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.11.8a — «ابدأ هنا»: يُحسب من بيانات المعهد، ويظهر للمدير حتى يكتمل ثم يختفي.
 */
class OnboardingChecklistTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    public function test_a_new_institute_starts_with_every_step_ahead_but_none_done(): void
    {
        $institute = Institute::factory()->create();
        Course::factory()->create(['institute_id' => $institute->id, 'is_current' => false]);

        $steps = collect($this->app->make(OnboardingChecklist::class)->steps($institute));

        $this->assertSame(['course', 'shifts', 'circles', 'teachers', 'students', 'attendance'], $steps->pluck('key')->all());
        $this->assertTrue($steps->every(fn (array $step): bool => ! $step['done']));
    }

    public function test_each_step_is_done_when_its_data_exists(): void
    {
        $this->buildInstitute(); // دورةٌ جارية ودوام
        Circle::factory()->create(['institute_id' => $this->institute->id]);
        Teacher::factory()->create(['institute_id' => $this->institute->id]);

        $done = collect($this->app->make(OnboardingChecklist::class)->steps($this->institute))->pluck('done', 'key');

        $this->assertSame(
            ['course' => true, 'shifts' => true, 'circles' => true, 'teachers' => true, 'students' => false, 'attendance' => false],
            $done->all(),
        );
    }

    public function test_the_director_sees_it_on_the_dashboard_until_it_is_complete(): void
    {
        $this->buildInstitute();

        $this->get(route('dashboard'))->assertOk()->assertSee('ابدأ هنا')->assertSee('سجّل طلابك');

        $courseCircle = $this->makeCourseCircle();
        Student::factory()->create(['institute_id' => $this->institute->id]);
        Teacher::factory()->create(['institute_id' => $this->institute->id]);
        AttendanceSession::factory()->create(['course_circle_id' => $courseCircle->id]);

        $this->get(route('dashboard'))->assertOk()->assertDontSee('ابدأ هنا');
    }

    public function test_a_teacher_does_not_see_it(): void
    {
        $this->buildInstitute();
        $teacher = $this->actingAsTeacher($this->institute);

        $this->actingAs($teacher->user)->get(route('dashboard'))->assertOk()->assertDontSee('ابدأ هنا');
    }

    public function test_the_app_reads_it_from_the_api(): void
    {
        $this->buildInstitute();
        Sanctum::actingAs($this->admin, ['*']);

        $this->getJson('/api/v1/admin/institute/onboarding')
            ->assertOk()
            ->assertJsonPath('data.complete', false)
            ->assertJsonPath('data.steps.0.key', 'course')
            ->assertJsonPath('data.steps.0.done', true)
            ->assertJsonMissingPath('data.steps.0.route');
    }
}
