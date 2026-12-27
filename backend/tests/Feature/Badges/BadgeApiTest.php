<?php

namespace Tests\Feature\Badges;

use App\Enums\BadgeMetric;
use App\Enums\GuardianRelation;
use App\Models\Badge;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\GuardianStudent;
use App\Models\Institute;
use App\Models\MemorizationLog;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * الشاراتُ عبر الـ API — م.10.1: المنحُ اليدوي من الأستاذ (الطابور) ومن الإدارة (REST)،
 * والكتالوج، وخزانةُ الطالب ووليّ أمره.
 */
class BadgeApiTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private CourseCircle $ownCircle;

    private CourseCircle $otherCircle;

    private Badge $volunteer;

    private Badge $competition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $this->ownCircle = $this->makeCourseCircle('الصدّيق');
        $this->otherCircle = $this->makeCourseCircle('الفاروق');

        $this->volunteer = Badge::factory()->create(['institute_id' => $this->institute->id, 'teacher_can_award' => true]);
        $this->competition = Badge::factory()->create(['institute_id' => $this->institute->id, 'name' => 'مسابقة', 'teacher_can_award' => false]);
    }

    public function test_a_teacher_awards_their_own_student_offline_and_a_resent_operation_stays_one_award(): void
    {
        $student = $this->studentIn($this->ownCircle);
        $this->actingAsTeacherOf($this->ownCircle);

        $operation = [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'badge.award',
            'uuid' => (string) Str::uuid7(),
            'student_uuid' => $student->uuid,
            'badge_uuid' => $this->volunteer->uuid,
            'note' => 'نظّف المصلّى',
        ];

        $this->postJson('/api/v1/sync/push', ['operations' => [$operation]])->assertOk()->assertJsonPath('conflicts', []);
        $this->postJson('/api/v1/sync/push', ['operations' => [[...$operation, 'op_uuid' => (string) Str::uuid7(), 'note' => 'نظّف المصلّى والمكتبة']]])
            ->assertOk()
            ->assertJsonPath('conflicts', []);

        $award = StudentBadge::query()->sole();
        $this->assertSame('نظّف المصلّى والمكتبة', $award->note);
        $this->assertNotNull($award->awarded_by);
    }

    public function test_a_teacher_cannot_award_outside_their_circles_or_beyond_what_the_institute_allows(): void
    {
        $own = $this->studentIn($this->ownCircle);
        $stranger = $this->studentIn($this->otherCircle);
        $this->actingAsTeacherOf($this->ownCircle);

        $response = $this->postJson('/api/v1/sync/push', ['operations' => [
            $this->awardOp($stranger, $this->volunteer),
            $this->awardOp($own, $this->competition),
        ]])->assertOk();

        $this->assertCount(2, $response->json('conflicts'));
        $this->assertSame(0, StudentBadge::query()->count());
    }

    public function test_a_supervisor_awards_any_student_and_cannot_award_an_automatic_badge(): void
    {
        $student = $this->studentIn($this->otherCircle);
        $milestone = Badge::factory()->milestone(BadgeMetric::JuzMemorized, 1)->create(['institute_id' => $this->institute->id]);
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->postJson("/api/v1/admin/students/{$student->uuid}/badges", ['badge_uuid' => $this->competition->uuid])
            ->assertCreated()
            ->assertJsonPath('data.badge.name', 'مسابقة')
            ->assertJsonPath('data.automatic', false);

        $this->postJson("/api/v1/admin/students/{$student->uuid}/badges", ['badge_uuid' => $this->competition->uuid])
            ->assertUnprocessable();

        $this->postJson("/api/v1/admin/students/{$student->uuid}/badges", ['badge_uuid' => $milestone->uuid])
            ->assertUnprocessable();
    }

    public function test_a_teacher_revokes_what_they_awarded_but_not_what_the_supervisor_did(): void
    {
        $student = $this->studentIn($this->ownCircle);
        $teacherUser = $this->actingAsTeacherOf($this->ownCircle)->user;
        $supervisor = User::factory()->create();
        $this->assignRole($supervisor, 'supervisor');

        $mine = StudentBadge::factory()->create(['badge_id' => $this->volunteer->id, 'student_id' => $student->id, 'awarded_by' => $teacherUser->id]);
        $theirs = StudentBadge::factory()->create(['badge_id' => $this->competition->id, 'student_id' => $student->id, 'awarded_by' => $supervisor->id]);

        $response = $this->postJson('/api/v1/sync/push', ['operations' => [
            ['op_uuid' => (string) Str::uuid7(), 'type' => 'badge.revoke', 'award_uuid' => $mine->uuid],
            ['op_uuid' => (string) Str::uuid7(), 'type' => 'badge.revoke', 'award_uuid' => $theirs->uuid],
        ]])->assertOk();

        $this->assertCount(1, $response->json('conflicts'));
        $this->assertSoftDeleted($mine);
        $this->assertNotSoftDeleted($theirs);
    }

    public function test_the_award_log_keeps_a_teacher_to_their_circles_and_says_what_they_may_revoke(): void
    {
        $own = $this->studentIn($this->ownCircle);
        $other = $this->studentIn($this->otherCircle);
        $supervisor = User::factory()->create();
        $this->assignRole($supervisor, 'supervisor');
        $teacher = $this->actingAsTeacherOf($this->ownCircle)->user;

        $mine = StudentBadge::factory()->create(['badge_id' => $this->volunteer->id, 'student_id' => $own->id, 'awarded_by' => $teacher->id]);
        $theirs = StudentBadge::factory()->create(['badge_id' => $this->competition->id, 'student_id' => $own->id, 'awarded_by' => $supervisor->id]);
        StudentBadge::factory()->create(['badge_id' => $this->volunteer->id, 'student_id' => $other->id, 'awarded_by' => $supervisor->id]);

        $rows = collect($this->getJson('/api/v1/admin/badges/awards')->assertOk()->json('data'))->pluck('revocable', 'uuid')->all();
        $this->assertEquals([$mine->uuid => true, $theirs->uuid => false], $rows);

        $this->getJson("/api/v1/admin/students/{$own->uuid}/badges")->assertOk();
        $this->getJson("/api/v1/admin/students/{$other->uuid}/badges")->assertForbidden();
        $this->deleteJson("/api/v1/admin/student-badges/{$theirs->uuid}")->assertForbidden();

        $this->actingAsAdministrator($this->institute);
        $all = collect($this->getJson('/api/v1/admin/badges/awards')->assertOk()->json('data'));
        $this->assertCount(3, $all);
        $this->assertTrue($all->every(fn (array $row): bool => $row['revocable']));
    }

    public function test_the_catalog_is_read_by_awarders_and_edited_by_managers_with_rules_per_kind(): void
    {
        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->getJson('/api/v1/admin/badges')->assertOk()->assertJsonFragment(['name' => 'مسابقة']);
        $this->postJson('/api/v1/admin/badges', $this->manualPayload())->assertForbidden();

        $this->actingAsAdministrator($this->institute, 'admin');

        $this->postJson('/api/v1/admin/badges', [...$this->manualPayload(), 'kind' => 'milestone', 'metric' => 'juz_memorized'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('threshold');

        $created = $this->postJson('/api/v1/admin/badges', [...$this->manualPayload(), 'threshold' => 99, 'metric' => 'hifz_lines'])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'manual')
            ->json('data');

        // اليدويةُ لا تحمل مقياساً ولا عتبة ولو أُرسلا.
        $this->assertNull($created['metric']);
        $this->assertNull($created['threshold']);

        $this->putJson("/api/v1/admin/badges/{$created['uuid']}", [...$this->manualPayload(), 'name' => 'قارئ الجمعة'])
            ->assertOk()
            ->assertJsonPath('data.name', 'قارئ الجمعة');

        $this->deleteJson("/api/v1/admin/badges/{$created['uuid']}")->assertOk();
        $this->assertSoftDeleted('badges', ['uuid' => $created['uuid']]);
    }

    public function test_the_catalog_counts_students_not_awards_and_an_edit_without_an_order_keeps_it(): void
    {
        $this->volunteer->update(['sort_order' => 7]);
        $student = $this->studentIn($this->ownCircle);

        foreach (['2026-10-01', '2026-11-01'] as $day) {
            StudentBadge::factory()->create([
                'badge_id' => $this->volunteer->id,
                'student_id' => $student->id,
                'awarded_on' => $day,
                'period_start' => $day,
            ]);
        }

        $this->actingAsAdministrator($this->institute, 'admin');

        $row = collect($this->getJson('/api/v1/admin/badges')->assertOk()->json('data'))->firstWhere('uuid', $this->volunteer->uuid);
        $this->assertSame(1, $row['holders']);
        $this->assertSame(7, $row['sort_order']);

        $this->putJson("/api/v1/admin/badges/{$this->volunteer->uuid}", [
            'name' => 'نجم الخدمة', 'icon' => 'hand', 'tier' => 'gold', 'category' => 'service', 'kind' => 'manual',
        ])->assertOk();

        $this->assertSame(7, $this->volunteer->fresh()->sort_order);
    }

    public function test_another_institute_is_out_of_reach(): void
    {
        $foreign = Student::factory()->create(['institute_id' => Institute::factory()->create()->id]);
        $this->actingAsAdministrator($this->institute, 'admin');

        $this->getJson("/api/v1/admin/students/{$foreign->uuid}/badges")->assertNotFound();
        $this->postJson("/api/v1/admin/students/{$foreign->uuid}/badges", ['badge_uuid' => $this->volunteer->uuid])->assertNotFound();
    }

    public function test_a_student_reads_their_cabinet_with_progress_towards_the_next_milestone(): void
    {
        $student = $this->studentIn($this->ownCircle);
        Badge::factory()->milestone(BadgeMetric::Recitations, 5)->create(['institute_id' => $this->institute->id, 'name' => 'خمسة تسميعات']);
        MemorizationLog::factory()->count(2)->create(['student_id' => $student->id]);
        StudentBadge::factory()->create(['badge_id' => $this->volunteer->id, 'student_id' => $student->id, 'note' => 'شكراً']);

        $user = User::factory()->create();
        $student->update(['user_id' => $user->id]);
        App::make(PermissionRegistrar::class)->setPermissionsTeamId($this->institute->id);
        $user->assignRole('student');
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/student/me/badges')
            ->assertOk()
            ->assertJsonPath('data.earned.0.badge.name', 'متطوّع')
            ->assertJsonPath('data.earned.0.note', 'شكراً')
            ->assertJsonPath('data.next.0.badge.name', 'خمسة تسميعات')
            ->assertJsonPath('data.next.0.current', 2)
            ->assertJsonPath('data.next.0.remaining', 3)
            ->assertJsonPath('data.next.0.percent', 40)
            ->assertJsonPath('data.counts.service', 1)
            // 1.2.1 — صفحةُ الوسام: كيف يُنال، وكم طالباً ناله في المعهد.
            ->assertJsonPath('data.earned.0.badge.holders', 1)
            ->assertJsonPath('data.next.0.badge.holders', 0)
            ->assertJsonPath('data.next.0.badge.how', 'تُنال مرّةً واحدة حين يبلغ رصيدُك في «عدد التسميعات» 5.')
            ->assertJsonStructure(['data' => ['honour_wall' => ['period', 'entries']]]);
    }

    public function test_a_guardian_reads_their_child_and_nobody_else(): void
    {
        $guardian = $this->actingAsGuardian($this->institute);
        $child = $this->studentIn($this->ownCircle);
        $stranger = $this->studentIn($this->ownCircle);

        GuardianStudent::create([
            'guardian_id' => $guardian->id, 'student_id' => $child->id, 'relation' => GuardianRelation::Father,
            'is_primary' => true, 'can_view_reports' => true, 'can_submit_excuses' => true,
        ]);

        $this->getJson("/api/v1/guardian/children/{$child->uuid}/badges")->assertOk()->assertJsonStructure(['data' => ['earned', 'next', 'counts']]);
        $this->getJson("/api/v1/guardian/children/{$stranger->uuid}/badges")->assertNotFound();
    }

    private function studentIn(CourseCircle $courseCircle): Student
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);

        return $student;
    }

    private function actingAsTeacherOf(CourseCircle $courseCircle): Teacher
    {
        $teacher = $this->actingAsTeacher($this->institute);
        CourseCircleTeacher::factory()->create(['course_circle_id' => $courseCircle->id, 'teacher_id' => $teacher->id]);

        return $teacher;
    }

    /**
     * @return array<string, string>
     */
    private function awardOp(Student $student, Badge $badge): array
    {
        return [
            'op_uuid' => (string) Str::uuid7(),
            'type' => 'badge.award',
            'uuid' => (string) Str::uuid7(),
            'student_uuid' => $student->uuid,
            'badge_uuid' => $badge->uuid,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function manualPayload(): array
    {
        return [
            'name' => 'قارئ الفجر', 'icon' => 'star', 'tier' => 'gold', 'category' => 'general',
            'kind' => 'manual', 'teacher_can_award' => true, 'is_active' => true,
        ];
    }
}
