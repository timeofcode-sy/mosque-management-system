<?php

namespace Tests\Feature\Api;

use App\Models\Institute;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.1.0 — «المستخدمون والأدوار»: من يرى مَن ومن يدير مَن (AccountAdministration)، في الـAPI الذي يقرؤه برنامجُ
 * الإدارة، والقاعدةُ نفسُها في اللوحة.
 */
class AccountAdministrationTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    private Institute $other;

    private User $manager;

    private User $supervisor;

    private User $otherAdmin;

    private User $developer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->buildInstitute();
        $this->other = Institute::factory()->create();

        $this->manager = $this->accountIn($this->institute, 'admin', 'مدير');
        $this->supervisor = $this->accountIn($this->institute, 'supervisor', 'مشرف');
        $this->otherAdmin = $this->accountIn($this->other, 'admin', 'غريب');

        $this->developer = User::factory()->create(['first_name' => 'مبرمج', 'username' => 'dev1000']);
        $this->developer->assignGlobalRole('developer');
    }

    public function test_a_supervisor_sees_the_admins_and_supervisors_of_his_institute_and_manages_none(): void
    {
        $this->actAs($this->supervisor, $this->institute);

        $names = collect($this->getJson('/api/v1/admin/users')->assertOk()->json('data'))->pluck('name');

        $this->assertTrue($names->contains($this->manager->name));
        $this->assertFalse($names->contains($this->otherAdmin->name), 'معهدٌ آخر');
        $this->assertFalse($names->contains($this->developer->name), 'المبرمج');
        $this->assertFalse(collect($this->getJson('/api/v1/admin/users')->json('data'))->contains('can_manage', true));

        $this->putJson("/api/v1/admin/users/{$this->manager->id}", ['first_name' => 'x', 'last_name' => 'y'])->assertForbidden();
    }

    public function test_an_admin_manages_the_supervisors_of_his_institute_only(): void
    {
        $this->actAs($this->manager, $this->institute);

        $rows = collect($this->getJson('/api/v1/admin/users')->json('data'))->keyBy('id');

        $this->assertTrue($rows[$this->supervisor->id]['can_manage']);
        $this->assertFalse($rows[$this->manager->id]['can_manage'], 'نفسُه');
        $this->assertFalse($rows->has($this->otherAdmin->id));

        $this->putJson("/api/v1/admin/users/{$this->supervisor->id}", ['first_name' => 'مشرف', 'last_name' => 'معدّل'])->assertOk();

        // مديرٌ نظيرٌ في معهده يُرى ولا يُدار.
        $peer = $this->accountIn($this->institute, 'admin', 'نظير');
        $this->putJson("/api/v1/admin/users/{$peer->id}", ['first_name' => 'x', 'last_name' => 'y'])->assertStatus(422);
        $this->deleteJson("/api/v1/admin/users/{$peer->id}")->assertStatus(422);

        $this->deleteJson("/api/v1/admin/users/{$this->supervisor->id}")->assertOk();
        $this->assertNull(User::find($this->supervisor->id));
    }

    public function test_a_region_supervisor_manages_his_institutes_unless_the_developer_makes_him_a_viewer(): void
    {
        $regional = $this->accountIn($this->institute, 'region_supervisor', 'إقليمي');
        $this->assignInstituteRole($regional, $this->other, 'region_supervisor');

        $this->actAs($regional, $this->institute);
        $names = collect($this->getJson('/api/v1/admin/users')->json('data'))->pluck('name');

        $this->assertTrue($names->contains($this->otherAdmin->name), 'معاهدُه كلُّها');
        $this->assertFalse($names->contains($this->developer->name));
        $this->putJson("/api/v1/admin/users/{$this->otherAdmin->id}", ['first_name' => 'غريب', 'last_name' => 'معدّل'])->assertOk();

        // المبرمجُ يجعله مطّلعاً فقط.
        $this->actAs($this->developer, $this->institute);
        $this->putJson("/api/v1/admin/users/{$regional->id}", [
            'first_name' => 'إقليمي', 'last_name' => 'مطّلع', 'manages_institutes' => false,
        ])->assertOk()->assertJsonPath('data.manages_institutes', false);

        $this->actAs($regional->refresh(), $this->institute);
        $this->getJson('/api/v1/admin/users')->assertOk();
        $this->getJson('/api/v1/admin/roles')->assertJsonPath('can_manage', false);
        $this->putJson("/api/v1/admin/users/{$this->otherAdmin->id}", ['first_name' => 'x', 'last_name' => 'y'])->assertForbidden();
        // ووضعُ الاطّلاع يعمّ معاهدَه: يقرأ ولا يكتب.
        $this->postJson('/api/v1/admin/courses', ['name' => 'دورة', 'starts_on' => '2026-01-01', 'status' => 'draft'])->assertForbidden();
        $this->getJson('/api/v1/admin/reports')->assertOk();
    }

    public function test_only_the_developer_grants_institute_management(): void
    {
        $regional = $this->accountIn($this->institute, 'region_supervisor', 'إقليمي');
        $superAdmin = User::factory()->create();
        $superAdmin->assignGlobalRole('super_admin');

        $this->actAs($superAdmin, $this->institute);
        $this->putJson("/api/v1/admin/users/{$regional->id}", [
            'first_name' => 'x', 'last_name' => 'y', 'manages_institutes' => false,
        ])->assertStatus(422);
    }

    public function test_the_developer_sees_and_manages_everyone_but_cannot_delete_the_primary_account(): void
    {
        $second = User::factory()->create(['first_name' => 'مبرمج ثانٍ']);
        $second->assignGlobalRole('developer');

        $this->actAs($this->developer, $this->institute);
        $rows = collect($this->getJson('/api/v1/admin/users')->json('data'))->keyBy('id');

        $this->assertTrue($rows->has($this->otherAdmin->id));
        $this->assertTrue($rows[$second->id]['can_delete']);
        $this->assertFalse($rows[$this->developer->id]['can_delete']);

        $this->actAs($second, $this->institute);
        $this->deleteJson("/api/v1/admin/users/{$this->developer->id}")->assertStatus(422)
            ->assertJsonPath('message', 'الحسابُ الأساسيّ للمبرمج لا يُحذف.');

        $this->actAs($this->developer, $this->institute);
        $this->deleteJson("/api/v1/admin/users/{$second->id}")->assertOk();
    }

    private function accountIn(Institute $institute, string $role, string $name): User
    {
        $user = User::factory()->create(['first_name' => $name]);
        $this->assignInstituteRole($user, $institute, $role);

        return $user;
    }

    private function actAs(User $user, Institute $institute): void
    {
        Sanctum::actingAs($user, ['*']);
        $this->withHeader('X-Institute', $institute->uuid);
    }
}
