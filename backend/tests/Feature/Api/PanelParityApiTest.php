<?php

namespace Tests\Feature\Api;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Models\AppRelease;
use App\Models\AttendanceSession;
use App\Models\ContactMessage;
use App\Models\Course;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\Shift;
use App\Models\Student;
use App\Models\SyncDevice;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ما كان في اللوحة وحدها وصار للتطبيق نقطتُه — docs/parity/UNIFICATION-PLAN.md.
 * والمنعُ عن بقيّة الأدوار في RouteAccessMatrixTest لكل مسار.
 */
class PanelParityApiTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_a_student_is_deleted_and_leaves_the_circle(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $enrollment = Enrollment::factory()->create(['course_circle_id' => $this->makeCourseCircle()->id, 'student_id' => $student->id]);
        $foreign = Student::factory()->create(['institute_id' => Institute::factory()->create()->id]);

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->deleteJson("/api/v1/admin/students/{$foreign->uuid}")->assertNotFound();
        $this->deleteJson("/api/v1/admin/students/{$student->uuid}")->assertNoContent();

        $this->assertSoftDeleted($student);
        $this->assertNotSame(EnrollmentStatus::Active, $enrollment->refresh()->status);
        $this->assertNotSoftDeleted($foreign);

        $this->actingAsTeacher($this->institute);
        $this->deleteJson("/api/v1/admin/students/{$student->uuid}")->assertForbidden();
    }

    public function test_a_shift_is_deleted_only_when_no_circle_runs_in_it(): void
    {
        $this->makeCourseCircle();
        $free = Shift::factory()->create(['course_id' => $this->course->id]);

        $this->actingAsAdministrator($this->institute);

        $this->deleteJson("/api/v1/admin/shifts/{$this->shift->uuid}")->assertUnprocessable()->assertJsonPath('message', 'لا يمكن حذف دوام تعمل فيه حلقات.');
        $this->deleteJson("/api/v1/admin/shifts/{$free->uuid}")->assertNoContent();

        $this->assertNotNull($this->shift->fresh());
        $this->assertNull(Shift::query()->find($free->id));
    }

    public function test_a_course_structure_is_cloned_without_enrolments(): void
    {
        $circle = $this->makeCourseCircle('حلقة النور');
        Enrollment::factory()->create(['course_circle_id' => $circle->id]);
        $target = Course::factory()->create(['institute_id' => $this->institute->id]);
        $foreign = Course::factory()->create(['institute_id' => Institute::factory()->create()->id]);

        $this->actingAsAdministrator($this->institute);
        $url = "/api/v1/admin/courses/{$target->uuid}/clone";

        $this->postJson($url, ['source_uuid' => $target->uuid])->assertUnprocessable();
        $this->postJson($url, ['source_uuid' => $foreign->uuid])->assertNotFound();
        $this->postJson($url, ['source_uuid' => $this->course->uuid])->assertOk()->assertJsonPath('data.circles', 1);

        $cloned = $target->courseCircles()->sole();
        $this->assertSame($circle->circle_id, $cloned->circle_id);
        $this->assertSame(0, $cloned->enrollments()->count());
    }

    public function test_credentials_export_is_the_same_file_as_the_panel(): void
    {
        $this->actingAsAdministrator($this->institute);

        $response = $this->get('/api/v1/admin/credentials/export')->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
        $this->assertStringContainsString('اسم المستخدم', $response->streamedContent());

        $this->actingAsTeacher($this->institute);
        $this->getJson('/api/v1/admin/credentials/export')->assertForbidden();
    }

    public function test_the_institutes_overview_shows_a_region_supervisor_only_their_institutes(): void
    {
        $other = Institute::factory()->create(['name' => 'معهد بعيد']);

        $this->actingAsGlobalRole('super_admin');
        $this->assertContains('معهد بعيد', $this->getJson('/api/v1/admin/institutes-overview')->assertOk()->json('data.*.name'));

        $this->actingAsAdministrator($this->institute, 'region_supervisor');
        $this->assertSame([$this->institute->name], $this->getJson('/api/v1/admin/institutes-overview?range=week')->assertOk()->json('data.*.name'));

        $this->actingAsAdministrator($this->institute);
        $this->getJson('/api/v1/admin/institutes-overview')->assertForbidden();
    }

    public function test_contact_messages_are_read_answered_and_deleted(): void
    {
        $message = ContactMessage::factory()->create(['name' => 'أبو أحمد', 'status' => 'new']);
        $actor = $this->actingAsGlobalRole('super_admin');

        $this->getJson('/api/v1/admin/contact-messages?status=new')->assertOk()->assertJsonPath('data.0.name', 'أبو أحمد');
        $this->putJson("/api/v1/admin/contact-messages/{$message->id}", ['status' => 'replied'])
            ->assertOk()->assertJsonPath('data.handler', $actor->name);
        $this->putJson("/api/v1/admin/contact-messages/{$message->id}", ['status' => 'new'])
            ->assertOk()->assertJsonPath('data.handler', null);
        $this->putJson("/api/v1/admin/contact-messages/{$message->id}", ['status' => 'x'])->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/contact-messages/{$message->id}")->assertNoContent();
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_the_developer_reads_devices_the_change_log_and_releases(): void
    {
        $user = $this->actingAsGlobalRole();
        SyncDevice::query()->create(['device_uuid' => fake()->uuid(), 'user_id' => $user->id, 'app' => 'mobile', 'platform' => 'android', 'model' => 'Pixel 8', 'last_pulled_seq' => 0]);
        Student::factory()->count(31)->create(['institute_id' => $this->institute->id]);
        $release = AppRelease::factory()->create(['published_at' => null]);

        $this->getJson('/api/v1/admin/system/devices?q=Pixel')->assertOk()->assertJsonPath('data.0.model', 'Pixel 8');
        $this->getJson('/api/v1/admin/system/devices?q=none')->assertOk()->assertJsonCount(0, 'data');

        $first = $this->getJson('/api/v1/admin/system/change-log?table=students')->assertOk()->assertJsonCount(30, 'data')->assertJsonPath('meta.has_more', true);
        $this->assertNotSame('', $first->json('data.0.what'));
        $this->assertArrayNotHasKey('payload', $first->json('data.0'));
        $second = $this->getJson('/api/v1/admin/system/change-log?table=students&page=2')->assertOk();
        $this->assertNotEmpty($second->json('data'));
        $this->assertEmpty(array_intersect($first->json('data.*.id'), $second->json('data.*.id')));

        $this->getJson('/api/v1/admin/system/app-releases')->assertOk()->assertJsonPath('data.0.uuid', $release->uuid);
        $this->putJson("/api/v1/admin/system/app-releases/{$release->uuid}", ['published' => true])->assertOk();
        $this->assertNotNull($release->refresh()->published_at);
        $this->putJson("/api/v1/admin/system/app-releases/{$release->uuid}", ['published' => false])->assertOk();
        $this->assertNull($release->refresh()->published_at);

        $this->actingAsGlobalRole('super_admin');
        $this->getJson('/api/v1/admin/system/change-log')->assertForbidden();
    }

    public function test_the_supervisor_follows_the_teachers_attendance(): void
    {
        $circle = $this->makeCourseCircle('حلقة النور');
        $teacher = Teacher::factory()->create(['institute_id' => $this->institute->id]);
        CourseCircleTeacher::create(['course_circle_id' => $circle->id, 'teacher_id' => $teacher->id, 'role' => 'main', 'joined_on' => now()->subMonths(2)]);
        $session = AttendanceSession::factory()->create(['course_circle_id' => $circle->id, 'session_date' => today()]);
        TeacherAttendance::factory()->create(['attendance_session_id' => $session->id, 'teacher_id' => $teacher->id, 'status' => AttendanceStatus::Late, 'late_minutes' => 9]);

        $this->actingAsAdministrator($this->institute, 'supervisor');

        $this->getJson('/api/v1/admin/teacher-attendance?range=week')->assertOk()
            ->assertJsonPath('data.0.uuid', $teacher->uuid)->assertJsonPath('data.0.late', 1)->assertJsonPath('data.0.circles.0', 'حلقة النور');
        $this->getJson("/api/v1/admin/teacher-attendance/{$teacher->uuid}?range=week")->assertOk()
            ->assertJsonPath('data.0.status', 'late')->assertJsonPath('data.0.late_minutes', 9);

        $foreign = Teacher::factory()->create(['institute_id' => Institute::factory()->create()->id]);
        $this->getJson("/api/v1/admin/teacher-attendance/{$foreign->uuid}")->assertNotFound();

        $this->actingAsTeacher($this->institute);
        $this->getJson('/api/v1/admin/teacher-attendance')->assertForbidden();
    }

    public function test_everyone_edits_their_own_name_and_deletes_only_with_the_password(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass', 'username' => 'student77', 'email' => null]);
        $taken = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $this->putJson('/api/v1/auth/account', ['first_name' => 'زيد', 'last_name' => 'الشامي', 'email' => null])
            ->assertOk()->assertJsonPath('first_name', 'زيد');
        $this->putJson('/api/v1/auth/account', ['first_name' => 'زيد', 'last_name' => 'الشامي', 'email' => $taken->email])->assertUnprocessable();
        $this->putJson('/api/v1/auth/account', ['first_name' => '', 'last_name' => 'الشامي'])->assertUnprocessable();
        $this->assertSame('زيد', $user->refresh()->first_name);

        $user->createToken('phone');
        $this->deleteJson('/api/v1/auth/account', ['password' => 'wrong'])->assertUnprocessable();
        $this->assertNotNull(User::query()->find($user->id));

        $this->deleteJson('/api/v1/auth/account', ['password' => 'secret-pass'])->assertNoContent();
        $this->assertNull(User::query()->find($user->id));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
