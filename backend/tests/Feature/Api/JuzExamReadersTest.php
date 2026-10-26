<?php

namespace Tests\Feature\Api;

use App\Enums\GuardianRelation;
use App\Models\GuardianStudent;
use App\Models\Institute;
use App\Models\JuzExam;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * سجلُّ السبر خارج تطبيق الأستاذ: الطالبُ يقرأ سجلَّه، ووليُّ الأمر سجلَّ ابنه وحده،
 * وبرنامجُ الإدارة سجلَّ المعهد ويسبر فيه كما يسبر الأستاذ.
 */
class JuzExamReadersTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $this->institute->update(['settings' => ['sabr' => ['pass_mark' => 70]]]);
    }

    public function test_a_student_reads_their_exams_newest_first_judged_by_the_institutes_pass_mark(): void
    {
        $user = User::factory()->create();
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]);
        App::make(PermissionRegistrar::class)->setPermissionsTeamId($this->institute->id);
        $user->assignRole('student');
        Sanctum::actingAs($user, ['*']);

        JuzExam::factory()->create(['student_id' => $student->id, 'juz' => 30, 'score' => 65, 'examined_on' => '2026-10-01']);
        JuzExam::factory()->create(['student_id' => $student->id, 'juz' => 29, 'score' => 90, 'examined_on' => '2026-10-05', 'notes' => 'متقن']);
        JuzExam::factory()->create(['examined_on' => '2026-10-06']);

        $this->getJson('/api/v1/student/me/exams')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('pass_mark', 70)
            ->assertJsonPath('data.0.juz', 29)
            ->assertJsonPath('data.0.passed', true)
            ->assertJsonPath('data.0.notes', 'متقن')
            ->assertJsonPath('data.1.passed', false);
    }

    public function test_a_guardian_reads_only_their_own_childs_exams(): void
    {
        $guardian = $this->actingAsGuardian();
        $child = Student::factory()->create(['institute_id' => $this->institute->id]);
        GuardianStudent::create([
            'guardian_id' => $guardian->id,
            'student_id' => $child->id,
            'relation' => GuardianRelation::Father,
            'is_primary' => true,
            'can_view_reports' => true,
            'can_submit_excuses' => true,
        ]);
        $stranger = Student::factory()->create(['institute_id' => $this->institute->id]);
        JuzExam::factory()->create(['student_id' => $child->id]);
        JuzExam::factory()->create(['student_id' => $stranger->id]);

        $this->getJson("/api/v1/guardian/children/{$child->uuid}/exams")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/guardian/children/{$stranger->uuid}/exams")->assertNotFound();
    }

    public function test_the_admin_app_reads_the_institutes_exams_and_a_single_students(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $other = Student::factory()->create(['institute_id' => $this->institute->id]);
        JuzExam::factory()->create(['student_id' => $student->id]);
        JuzExam::factory()->create(['student_id' => $other->id]);
        // معهدٌ آخر: لا يظهر.
        JuzExam::factory()->create(['student_id' => Student::factory()->create(['institute_id' => Institute::factory()->create()->id])->id]);

        $this->getJson('/api/v1/admin/exams')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/exams?student_uuid='.$student->uuid)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_uuid', $student->uuid);
    }

    public function test_the_institute_manager_records_an_exam_for_any_student_from_the_admin_app(): void
    {
        $this->seed(CurriculumSeeder::class);
        $manager = $this->actingAsAdministrator($this->institute);
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);

        $this->postJson('/api/v1/admin/exams', ['student_uuid' => $student->uuid, 'juz' => 30, 'score' => 85, 'notes' => 'جيد'])
            ->assertCreated()
            ->assertJsonPath('data.juz', 30)
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.teacher_name', $manager->name);

        $this->assertSame(1, JuzExam::query()->where('student_id', $student->id)->where('recorded_by', $manager->id)->count());

        $stranger = Student::factory()->create(['institute_id' => Institute::factory()->create()->id]);
        $this->postJson('/api/v1/admin/exams', ['student_uuid' => $stranger->uuid, 'juz' => 30, 'score' => 85])->assertNotFound();
        $this->postJson('/api/v1/admin/exams', ['student_uuid' => $student->uuid, 'juz' => 31, 'score' => 85])->assertUnprocessable();
    }

    public function test_a_guardian_cannot_read_the_institutes_exams(): void
    {
        $this->actingAsGuardian();

        $this->getJson('/api/v1/admin/exams')->assertForbidden();
        $this->postJson('/api/v1/admin/exams', ['student_uuid' => Student::factory()->create(['institute_id' => $this->institute->id])->uuid, 'juz' => 1, 'score' => 90])->assertForbidden();
    }
}
