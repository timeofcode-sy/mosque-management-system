<?php

namespace Tests\Feature\Api;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * 🔄 1.3.0 — مَن يصل تيّارَ المزامنة.
 *
 * `sync/pull` يبثّ سجلَّ تغييرات المعهد كلِّه (أسماءُ الطلاب وأولياءُ أمورهم وهواتفُهم وحضورُهم). كان دورا
 * وليّ الأمر والطالب يحملان `sync.pull` وإن لم يستدعِه تطبيقُهما — فتوكنُ أبٍ يسحب المعهدَ كلَّه بطلبٍ يكتبه
 * بيده. ونقاطُهما (`/guardian/*` و`/student/*`) تقرأ ما يخصّهما وحده.
 */
class SyncAccessByRoleTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_a_guardian_cannot_pull_or_push_the_institute(): void
    {
        $this->actingAsGuardian();

        $this->getJson('/api/v1/sync/pull?since=0&app=guardian')->assertForbidden();
        $this->postJson('/api/v1/sync/push', ['device_uuid' => fake()->uuid(), 'operations' => []])->assertForbidden();
    }

    public function test_a_student_cannot_pull_or_push_the_institute(): void
    {
        $user = User::factory()->create();
        Student::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $user->id]);
        $this->assignInstituteRole($user, $this->institute, 'student');
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/sync/pull?since=0&app=student')->assertForbidden();
        $this->postJson('/api/v1/sync/push', ['device_uuid' => fake()->uuid(), 'operations' => []])->assertForbidden();
    }

    public function test_a_teacher_still_pulls(): void
    {
        $this->actingAsTeacher($this->institute);

        $this->getJson('/api/v1/sync/pull?since=0&app=teacher')->assertOk();
    }

    public function test_the_catalog_gives_neither_role_any_sync_permission(): void
    {
        App::make(PermissionRegistrar::class)->setPermissionsTeamId(null);

        foreach (['guardian', 'student'] as $role) {
            $names = Role::findByName($role, 'web')->permissions->pluck('name');

            $this->assertNotContains('sync.pull', $names, $role);
            $this->assertNotContains('sync.push', $names, $role);
        }
    }

    /** أبٌ هو أستاذٌ في المعهد نفسِه يزامن بصفة الأستاذ — الصلاحيةُ من دوره الآخر. */
    public function test_a_guardian_who_also_teaches_pulls_through_the_teacher_role(): void
    {
        $teacher = $this->actingAsTeacher($this->institute);
        Guardian::factory()->create(['institute_id' => $this->institute->id, 'user_id' => $teacher->user_id]);
        $this->assignInstituteRole(User::findOrFail($teacher->user_id), $this->institute, 'guardian');

        $this->getJson('/api/v1/sync/pull?since=0&app=teacher')->assertOk();
    }
}
