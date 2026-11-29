<?php

namespace Tests\Feature\Api;

use App\Actions\EndEnrollment;
use App\Actions\SaveStudentRegistration;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\Student;
use App\Queries\RosterQuery;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.5.0 — الطالبُ الباقي في كشف حلقته بعد حذفه أو نقله أو انسحابه.
 *
 * صورةُ الجدول (`sync/snapshot`) يطابق بها الجهازُ ما فاته من تيّار السحب، وEndEnrollment يُخرج الطالب من
 * كشف حلقته في كل طرق الخروج، و`enrollments:repair` يصلح ما بقي من قبل.
 */
class SyncSnapshotTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_the_snapshot_holds_the_live_rows_of_the_institute_only(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $kept = Student::factory()->create(['institute_id' => $this->institute->id]);
        $deleted = Student::factory()->create(['institute_id' => $this->institute->id]);
        $deleted->delete();
        $foreign = Student::factory()->create();

        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $kept->id]);

        $this->actingAsTeacher($this->institute);

        $students = $this->getJson('/api/v1/sync/snapshot?table=students')->assertOk();
        $uuids = collect($students->json('rows'))->pluck('uuid');

        $this->assertContains($kept->uuid, $uuids);
        $this->assertNotContains($deleted->uuid, $uuids, 'المحذوفُ ليس في الصورة، فيحذفه الجهاز');
        $this->assertNotContains($foreign->uuid, $uuids, 'ولا طالبُ معهدٍ آخر');
        $this->assertArrayNotHasKey('national_id', $students->json('rows.0'), 'والأستاذُ لا يرى ما يُحجب عنه في السحب');
        $this->assertIsInt($students->json('server_seq'));

        $this->getJson('/api/v1/sync/snapshot?table=enrollments')
            ->assertOk()
            ->assertJsonCount(1, 'rows');
    }

    public function test_only_the_roster_tables_can_be_requested(): void
    {
        $this->actingAsTeacher($this->institute);

        $this->getJson('/api/v1/sync/snapshot?table=users')->assertUnprocessable();
        $this->getJson('/api/v1/sync/snapshot?table=attendances')->assertUnprocessable();
    }

    public function test_a_withdrawn_or_dismissed_student_leaves_the_roster_the_same_day(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $student = app(SaveStudentRegistration::class)->handle($this->institute, [
            'first_name' => 'عمر', 'father_name' => 'خالد', 'family_name' => 'الحسن', 'gender' => 'male',
        ], courseCircleId: $courseCircle->id);

        $today = Carbon::today()->toDateString();
        $this->assertCount(1, app(RosterQuery::class)->enrollmentsOn($courseCircle, $today));

        app(SaveStudentRegistration::class)->handle($this->institute, [
            'first_name' => 'عمر', 'father_name' => 'خالد', 'family_name' => 'الحسن', 'gender' => 'male',
            'status' => StudentStatus::Dismissed->value,
        ], $student);

        $enrollment = Enrollment::query()->where('student_id', $student->id)->sole();

        $this->assertSame(EnrollmentStatus::Left, $enrollment->status);
        $this->assertSame(Carbon::yesterday()->toDateString(), $enrollment->left_on->toDateString());
        $this->assertCount(0, app(RosterQuery::class)->enrollmentsOn($courseCircle, $today), 'لا يبقى في كشف يومه');
    }

    public function test_the_repair_command_ends_enrollments_of_deleted_and_inactive_students(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $deleted = Student::factory()->create(['institute_id' => $this->institute->id]);
        $withdrawn = Student::factory()->create(['institute_id' => $this->institute->id, 'status' => StudentStatus::Withdrawn]);
        $active = Student::factory()->create(['institute_id' => $this->institute->id]);
        $dateless = Student::factory()->create(['institute_id' => $this->institute->id]);

        foreach ([$deleted, $withdrawn, $active] as $student) {
            Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);
        }

        // تسجيلٌ أُنهي قديماً بلا تاريخ: كان يبقى في الكشف والعدّادُ لا يحسبه.
        Enrollment::factory()->create([
            'course_circle_id' => $courseCircle->id, 'student_id' => $dateless->id, 'status' => EnrollmentStatus::Transferred,
        ]);
        DB::table('enrollments')->where('student_id', $dateless->id)->update(['left_on' => null]);
        $deleted->delete();

        $today = Carbon::today()->toDateString();
        $this->assertCount(2, app(RosterQuery::class)->enrollmentsOn($courseCircle, $today), 'المنقولُ بلا تاريخ خارجَ الكشف من الآن');

        $this->artisan('enrollments:repair')->assertSuccessful();

        $roster = app(RosterQuery::class)->enrollmentsOn($courseCircle, $today)->pluck('student_id')->all();
        $this->assertSame([$active->id], $roster);
        $this->assertSame(EnrollmentStatus::Transferred, Enrollment::query()->where('student_id', $dateless->id)->sole()->status);
        $this->assertNotNull(Enrollment::query()->where('student_id', $dateless->id)->sole()->left_on);

        $this->artisan('enrollments:repair')->expectsOutputToContain('أُصلح 0')->assertSuccessful();
    }

    public function test_ending_an_ended_enrollment_changes_nothing(): void
    {
        $courseCircle = $this->makeCourseCircle();
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $enrollment = Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);

        app(EndEnrollment::class)->handle($enrollment, endedOn: '2026-10-01');
        app(EndEnrollment::class)->handle($enrollment->refresh());

        $this->assertSame('2026-09-30', $enrollment->refresh()->left_on->toDateString());
    }
}
