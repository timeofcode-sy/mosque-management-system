<?php

namespace Tests\Feature\Api;

use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.1.0: «المستخدمون» للحسابات الإدارية وحدها، والأدوارُ المسندة يدوياً إداريةٌ وحدها، وكلماتُ المرور
 * في «بيانات الدخول» وحدها — وهذه صفحاتٌ يقطّعها الخادم.
 */
class AdminAccountsTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
    }

    public function test_the_users_list_holds_administrative_accounts_only(): void
    {
        $supervisor = User::factory()->create(['first_name' => 'مشرفٌ']);
        $this->assignInstituteRole($supervisor, $this->institute, 'supervisor');
        $teacher = User::factory()->create(['first_name' => 'أستاذٌ']);
        $this->assignInstituteRole($teacher, $this->institute, 'teacher');

        $this->actingAsAdministrator($this->institute, 'admin');

        $names = collect($this->getJson('/api/v1/admin/users')->assertOk()->json('data'))->pluck('name');

        $this->assertTrue($names->contains(fn (string $name) => str_contains($name, 'مشرفٌ')));
        $this->assertFalse($names->contains(fn (string $name) => str_contains($name, 'أستاذٌ')));
    }

    public function test_the_users_list_pages_past_twenty(): void
    {
        foreach (range(1, 25) as $index) {
            $this->assignInstituteRole(User::factory()->create(), $this->institute, 'supervisor');
        }

        $this->actingAsAdministrator($this->institute, 'admin');

        $first = $this->getJson('/api/v1/admin/users')->assertOk();
        $this->assertSame(2, $first->json('meta.last_page'));
        $this->assertCount(20, $first->json('data'));
        // الخمسةُ والعشرون ومديرو المعهد (BuildsInstitute والناظر): ما زاد على العشرين في الثانية.
        $this->assertCount($first->json('meta.total') - 20, $this->getJson('/api/v1/admin/users?page=2')->json('data'));
    }

    public function test_only_administrative_roles_are_offered_and_accepted(): void
    {
        $this->actingAsAdministrator($this->institute, 'admin');

        $roles = $this->getJson('/api/v1/admin/roles')->assertOk();
        $this->assertEqualsCanonicalizing(['supervisor'], collect($roles->json('assignable'))->pluck('name')->all());

        $user = User::factory()->create();
        $this->assignInstituteRole($user, $this->institute, 'supervisor');

        $this->postJson("/api/v1/admin/users/{$user->id}/roles", [
            'role' => 'teacher', 'institute_uuid' => $this->institute->uuid,
        ])->assertStatus(422);
    }

    public function test_an_account_is_edited_by_someone_who_outranks_it(): void
    {
        $supervisor = User::factory()->create(['first_name' => 'قديم']);
        $this->assignInstituteRole($supervisor, $this->institute, 'supervisor');

        $this->actingAsAdministrator($this->institute, 'admin');

        $this->putJson("/api/v1/admin/users/{$supervisor->id}", [
            'first_name' => 'جديد', 'last_name' => 'الشامي', 'email' => 'new@example.com', 'phone' => '0933123456',
        ])->assertOk()->assertJsonPath('data.email', 'new@example.com');

        $this->assertSame('جديد', $supervisor->refresh()->first_name);

        // نظيرٌ في الرتبة لا يُعدَّل.
        $peer = User::factory()->create();
        $this->assignInstituteRole($peer, $this->institute, 'admin');

        $this->putJson("/api/v1/admin/users/{$peer->id}", ['first_name' => 'س', 'last_name' => 'ص'])->assertStatus(422);
    }

    public function test_the_web_users_screen_edits_and_no_longer_issues_passwords(): void
    {
        $admin = User::factory()->create();
        $this->assignInstituteRole($admin, $this->institute, 'admin');
        $supervisor = User::factory()->create(['first_name' => 'قديم']);
        $this->assignInstituteRole($supervisor, $this->institute, 'supervisor');

        $this->actingAs($admin)->withSession(['institute_id' => $this->institute->id]);

        Livewire::test('pages::users.index')
            ->assertDontSee('data-test="reset-password"', false)
            ->call('openEditForm', $supervisor->id)
            ->set('first_name', 'جديد')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame('جديد', $supervisor->refresh()->first_name);
    }

    public function test_credentials_come_a_page_at_a_time_and_filter_by_circle(): void
    {
        $courseCircle = $this->makeCourseCircle();

        foreach (range(1, 30) as $index) {
            Student::factory()->create(['institute_id' => $this->institute->id]);
        }

        $enrolled = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $enrolled->id]);

        $this->actingAsAdministrator($this->institute, 'admin');

        $page = $this->getJson('/api/v1/admin/credentials?role=student')->assertOk();
        $this->assertCount(25, $page->json('data'));
        $this->assertSame(31, $page->json('meta.total'));
        $this->assertCount(6, $this->getJson('/api/v1/admin/credentials?role=student&page=2')->json('data'));

        $circle = $this->getJson("/api/v1/admin/credentials?course_circle_uuid={$courseCircle->uuid}")->assertOk();
        $this->assertSame(1, $circle->json('meta.total'));
    }

    public function test_missing_passwords_are_counted_and_issued_from_the_app(): void
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        $student->user->forceFill(['generated_password' => null])->save();

        $this->actingAsAdministrator($this->institute, 'admin');

        $this->getJson('/api/v1/admin/credentials')->assertOk()->assertJsonPath('meta.pending', 1);

        $this->postJson('/api/v1/admin/credentials/issue-missing')->assertOk()->assertJsonPath('issued', 1);

        $this->getJson('/api/v1/admin/credentials')->assertJsonPath('meta.pending', 0);
        $this->assertNotNull($student->user->refresh()->generated_password);

        // والأستاذُ لا يبلغ النقطة.
        $this->actingAsTeacher($this->institute);
        $this->postJson('/api/v1/admin/credentials/issue-missing')->assertForbidden();
    }
}
