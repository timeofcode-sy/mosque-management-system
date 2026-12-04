<?php

namespace Tests\Feature\Api;

use App\Enums\PanelRole;
use App\Enums\TeacherRole;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentPoint;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.2.2 — النقاطُ التقديرية قيمٌ معدودة، وللأستاذ حدٌّ يوميّ يحكم به الخادم.
 *
 * يُختبر من `sync/push` لأنه طريقُ التطبيقات كلِّها: المنحةُ تصل من جهازٍ كتبها بلا شبكة، فالرفضُ
 * فيها عمليةٌ معزولة في `failed[]` لا دفعةٌ ساقطة.
 */
class TeacherPointsLimitTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private CourseCircle $courseCircle;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $this->courseCircle = $this->makeCourseCircle();
        $this->student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $this->courseCircle->id, 'student_id' => $this->student->id]);
    }

    private function teacher(int $limit = 30): void
    {
        $this->institute->update(['settings' => ['points' => ['teacher_daily_limit' => $limit]]]);

        $teacher = $this->actingAsTeacher($this->institute);
        CourseCircleTeacher::create(['course_circle_id' => $this->courseCircle->id, 'teacher_id' => $teacher->id, 'role' => TeacherRole::Main]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function award(float $points, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/sync/push', [
            'device_uuid' => (string) Str::uuid7(),
            'operations' => [[
                'op_uuid' => (string) Str::uuid7(),
                'type' => 'points.award',
                'student_uuid' => $this->student->uuid,
                'points' => $points,
                'reason' => 'participation',
                'awarded_on' => '2026-09-01',
                ...$extra,
            ]],
        ])->assertOk();
    }

    public function test_the_teacher_is_refused_what_passes_his_daily_limit(): void
    {
        $this->teacher(30);

        $this->award(25)->assertJsonCount(0, 'conflicts');
        $this->award(5)->assertJsonCount(0, 'conflicts');

        $refused = $this->award(1);

        $refused->assertJsonCount(1, 'conflicts');
        $this->assertStringContainsString('حدَّك اليومي', $refused->json('conflicts.0.message'));
        $this->assertSame(2, StudentPoint::query()->count());
    }

    public function test_each_day_has_its_own_budget(): void
    {
        $this->teacher(25);

        $this->award(25)->assertJsonCount(0, 'conflicts');
        $this->award(25, ['awarded_on' => '2026-09-02'])->assertJsonCount(0, 'conflicts');
    }

    public function test_a_deduction_neither_counts_nor_refills_the_limit(): void
    {
        $this->teacher(25);

        $this->award(25)->assertJsonCount(0, 'conflicts');
        $this->award(-10)->assertJsonCount(0, 'conflicts');

        $this->award(1)->assertJsonCount(1, 'conflicts');
    }

    public function test_a_resent_award_is_not_counted_twice(): void
    {
        $this->teacher(25);
        $uuid = (string) Str::uuid7();

        $this->award(25, ['uuid' => $uuid])->assertJsonCount(0, 'conflicts');
        $this->award(25, ['uuid' => $uuid, 'note' => 'تصحيح'])->assertJsonCount(0, 'conflicts');

        $this->assertSame('تصحيح', StudentPoint::query()->sole()->note);
    }

    public function test_correcting_an_award_is_judged_without_its_old_value(): void
    {
        $this->teacher(25);
        $uuid = (string) Str::uuid7();

        $this->award(15, ['uuid' => $uuid])->assertJsonCount(0, 'conflicts');
        $this->award(25, ['uuid' => $uuid])->assertJsonCount(0, 'conflicts');

        $this->assertEqualsWithDelta(25.0, (float) StudentPoint::query()->sole()->points, 0.01);
    }

    public function test_a_deleted_award_gives_its_points_back(): void
    {
        $this->teacher(25);
        $uuid = (string) Str::uuid7();

        $this->award(25, ['uuid' => $uuid])->assertJsonCount(0, 'conflicts');

        $this->postJson('/api/v1/sync/push', [
            'device_uuid' => (string) Str::uuid7(),
            'operations' => [['op_uuid' => (string) Str::uuid7(), 'type' => 'points.delete', 'point_uuid' => $uuid]],
        ])->assertOk();

        $this->award(25)->assertJsonCount(0, 'conflicts');
    }

    public function test_zero_lifts_the_limit(): void
    {
        $this->teacher(0);

        foreach (range(1, 5) as $ignored) {
            $this->award(25)->assertJsonCount(0, 'conflicts');
        }
    }

    public function test_a_value_outside_the_list_is_refused_for_everyone(): void
    {
        $this->teacher();

        $refused = $this->award(3);

        $refused->assertJsonCount(1, 'conflicts');
        $this->assertStringContainsString('1 · 2 · 5 · 10 · 15 · 25', $refused->json('conflicts.0.message'));
        $this->award(-3)->assertJsonCount(1, 'conflicts');
    }

    public function test_an_old_award_outside_the_list_keeps_its_value_when_its_note_is_corrected(): void
    {
        $this->teacher();

        $old = StudentPoint::factory()->create(['student_id' => $this->student->id, 'points' => 3]);

        $this->award(3, ['uuid' => $old->uuid, 'note' => 'تصحيح الملاحظة'])->assertJsonCount(0, 'conflicts');
        $this->assertSame('تصحيح الملاحظة', $old->refresh()->note);
    }

    public function test_an_award_without_a_session_keeps_its_circle(): void
    {
        $this->teacher();

        $this->award(5, ['award_circle_uuid' => $this->courseCircle->uuid])->assertJsonCount(0, 'conflicts');

        $this->assertSame($this->courseCircle->id, StudentPoint::query()->sole()->course_circle_id);
    }

    public function test_a_uuid_of_another_students_award_cannot_be_taken_over(): void
    {
        $this->teacher();

        $other = StudentPoint::factory()->create(['points' => 5]);

        $refused = $this->award(5, ['uuid' => $other->uuid]);

        $refused->assertJsonCount(1, 'conflicts');
        $this->assertNotSame($this->student->id, $other->refresh()->student_id);
    }

    public function test_a_teacher_cannot_change_the_value_of_a_colleagues_award(): void
    {
        $this->teacher();

        $award = StudentPoint::factory()->create(['student_id' => $this->student->id, 'points' => 1, 'awarded_by' => null]);

        $this->award(25, ['uuid' => $award->uuid])->assertJsonCount(1, 'conflicts');
        $this->assertEqualsWithDelta(1.0, (float) $award->refresh()->points, 0.01);
    }

    public function test_the_supervisor_has_no_limit(): void
    {
        $this->institute->update(['settings' => ['points' => ['teacher_daily_limit' => 25]]]);

        $supervisor = $this->actingAsTeacher($this->institute);
        CourseCircleTeacher::create(['course_circle_id' => $this->courseCircle->id, 'teacher_id' => $supervisor->id, 'role' => TeacherRole::Main]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->institute->id);
        $supervisor->user->assignRole(PanelRole::Supervisor->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->award(25)->assertJsonCount(0, 'conflicts');
        $this->award(25)->assertJsonCount(0, 'conflicts');
    }

    public function test_bootstrap_tells_the_device_who_it_is_and_what_its_limit_is(): void
    {
        $this->teacher(40);

        $this->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('user.daily_points_limit', 40)
            ->assertJsonPath('institute.points.teacher_daily_limit', 40);
    }
}
