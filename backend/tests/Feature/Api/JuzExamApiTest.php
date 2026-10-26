<?php

namespace Tests\Feature\Api;

use App\Enums\ProgressStatus;
use App\Enums\TeacherRole;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\JuzExam;
use App\Models\Student;
use App\Models\StudentCurriculumProgress;
use App\Queries\StudentPointsQuery;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * تبويبُ «الاختبارات» في تطبيق الأستاذ: سبرُ جزءٍ لطالبٍ من حلقاته، وسجلُّ ما سبق من اختباراته.
 */
class JuzExamApiTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(CurriculumSeeder::class);
        $this->buildInstitute();

        $courseCircle = $this->makeCourseCircle();
        $teacher = $this->actingAsTeacher($this->institute);
        CourseCircleTeacher::create(['course_circle_id' => $courseCircle->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main]);

        $this->student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $this->student->id]);
    }

    public function test_a_teacher_records_a_sabr_and_the_juz_becomes_memorized_with_its_score(): void
    {
        $this->postJson('/api/v1/teacher/exams', [
            'student_uuid' => $this->student->uuid,
            'juz' => 30,
            'score' => 92,
            'notes' => 'متقن',
        ])->assertCreated()
            ->assertJsonPath('data.juz', 30)
            ->assertJsonPath('data.score', 92)
            ->assertJsonPath('data.passed', true);

        $progress = StudentCurriculumProgress::query()->where('student_id', $this->student->id)->sole();
        $this->assertSame(ProgressStatus::Memorized, $progress->status);
        $this->assertSame(92, $progress->score);
    }

    public function test_previous_exams_stay_in_the_history_and_an_older_one_does_not_override_the_latest(): void
    {
        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 29, 'score' => 60, 'examined_on' => now()->subDays(10)->toDateString()])->assertCreated();
        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 29, 'score' => 88])->assertCreated();
        // سبرٌ قديمٌ يُسجَّل متأخّراً: يبقى في السجلّ ولا يغلب الأحدث.
        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 29, 'score' => 40, 'examined_on' => now()->subDays(20)->toDateString()])->assertCreated();

        $this->assertSame(3, JuzExam::query()->where('student_id', $this->student->id)->count());
        $this->assertSame(88, StudentCurriculumProgress::query()->where('student_id', $this->student->id)->sole()->score);

        $this->getJson('/api/v1/teacher/exams?student_uuid='.$this->student->uuid)
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.score', 88)
            ->assertJsonPath('data.1.passed', false);
    }

    public function test_a_student_outside_the_teachers_circles_cannot_be_examined(): void
    {
        $stranger = Student::factory()->create(['institute_id' => $this->institute->id]);

        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $stranger->uuid, 'juz' => 1, 'score' => 90])->assertNotFound();
        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 31, 'score' => 90])->assertUnprocessable();
        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 1, 'score' => 101])->assertUnprocessable();
    }

    public function test_a_teacher_whose_exam_permission_was_withdrawn_cannot_record_a_sabr(): void
    {
        $teacher = auth()->user()->teacher;
        $teacher->update(['can_conduct_exams' => false]);

        $this->getJson('/api/v1/bootstrap')->assertOk()->assertJsonMissing(['exams.conduct']);

        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 30, 'score' => 90])->assertForbidden();
        // والسجلُّ يبقى مقروءاً: الإذنُ لإجراء الاختبار لا لرؤيته.
        $this->getJson('/api/v1/teacher/exams')->assertOk();

        $teacher->update(['can_conduct_exams' => true]);

        $this->getJson('/api/v1/bootstrap')->assertOk()->assertJsonFragment(['exams.conduct']);
        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 30, 'score' => 90])->assertCreated();
    }

    public function test_a_passed_sabr_earns_the_institutes_exam_points_scaled_by_its_score_and_a_retake_does_not_add_more(): void
    {
        $this->institute->update(['settings' => ['points' => ['quran_exam_per_juz' => 30], 'sabr' => ['pass_mark' => 80]]]);
        $quranPoints = fn (): float => app(StudentPointsQuery::class)
            ->forStudent($this->student->fresh(), now()->subMonth()->toDateString(), now()->toDateString())['quran'];

        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 30, 'score' => 60])->assertCreated();
        $this->assertSame(0.0, $quranPoints());

        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 30, 'score' => 90])->assertCreated();
        $this->assertSame(27.0, $quranPoints());

        // إعادةُ سبر الجزء نفسه تستبدل نقاطَه لا تضيف إليها.
        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 30, 'score' => 100])->assertCreated();
        $this->assertSame(30.0, $quranPoints());

        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 29, 'score' => 80])->assertCreated();
        $this->assertSame(54.0, $quranPoints());
    }

    public function test_the_panel_student_page_shows_the_sabr_history(): void
    {
        $this->postJson('/api/v1/teacher/exams', ['student_uuid' => $this->student->uuid, 'juz' => 28, 'score' => 75, 'notes' => 'يعيد الربع الأخير'])->assertCreated();

        $this->actingAs($this->admin)
            ->get(route('students.show', $this->student))
            ->assertOk()
            ->assertSee('سجل السبر')
            ->assertSee('يعيد الربع الأخير')
            ->assertSee('لم ينجح');
    }
}
