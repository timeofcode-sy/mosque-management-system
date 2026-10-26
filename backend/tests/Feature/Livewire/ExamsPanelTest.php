<?php

namespace Tests\Feature\Livewire;

use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\JuzExam;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * صفحةُ «الاختبارات» في اللوحة: سجلُّ السبر في المعهد كلِّه بمرشّحاته.
 */
class ExamsPanelTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->institute->update(['settings' => ['sabr' => ['pass_mark' => 80]]]);
    }

    public function test_the_page_lists_the_institutes_exams_only(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'عبدالرحمن']);
        JuzExam::factory()->create(['student_id' => $student->id, 'juz' => 30, 'score' => 95]);
        $stranger = Student::factory()->create(['institute_id' => Institute::factory()->create()->id, 'first_name' => 'غريب']);
        JuzExam::factory()->create(['student_id' => $stranger->id]);

        $this->get(route('exams.index'))
            ->assertOk()
            ->assertSee('عبدالرحمن')
            ->assertDontSee('غريب')
            ->assertSee('ناجح');
    }

    public function test_the_filters_narrow_by_circle_juz_and_result(): void
    {
        $courseCircle = $this->makeCourseCircle('حلقة الفجر');
        $inCircle = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $inCircle->id]);
        $passed = JuzExam::factory()->create(['student_id' => $inCircle->id, 'course_circle_id' => $courseCircle->id, 'juz' => 30, 'score' => 90]);
        $failed = JuzExam::factory()->create(['student_id' => $inCircle->id, 'course_circle_id' => $courseCircle->id, 'juz' => 29, 'score' => 50]);
        $elsewhere = JuzExam::factory()->create(['student_id' => Student::factory()->create(['institute_id' => $this->institute->id])->id, 'juz' => 30, 'score' => 85]);

        $ids = fn ($component) => $component->instance()->exams->pluck('id')->sort()->values()->all();

        $component = Livewire::test('pages::exams.index');
        $this->assertSame([$passed->id, $failed->id, $elsewhere->id], $ids($component));
        $this->assertSame(['total' => 3, 'passed' => 2], $component->instance()->totals);

        $this->assertSame([$passed->id, $failed->id], $ids($component->set('circle', (string) $courseCircle->id)));
        $this->assertSame([$failed->id], $ids($component->set('result', 'failed')));
        $this->assertSame([$passed->id, $elsewhere->id], $ids($component->set('circle', '')->set('result', '')->set('juz', '30')));
    }

    public function test_a_guardian_cannot_open_the_page(): void
    {
        $user = User::factory()->create();
        $this->assignRole($user, 'guardian');

        $this->actingAs($user)->get(route('exams.index'))->assertForbidden();
    }
}
