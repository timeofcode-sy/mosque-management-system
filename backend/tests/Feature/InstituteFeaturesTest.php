<?php

namespace Tests\Feature;

use App\Models\Institute;
use App\Models\User;
use App\Support\InstituteFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.11.5c — الميزةُ المطفأة تحجب صلاحياتها عن أهل المعهد في كل فحص: الطرق، والشريط، وما يصل التطبيق.
 */
class InstituteFeaturesTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_every_feature_is_on_until_the_team_turns_it_off(): void
    {
        $this->assertTrue(InstituteFeatures::enabled($this->institute, 'library'));
        $this->assertSame([], InstituteFeatures::withheldBy($this->institute));

        $this->get(route('library.index'))->assertOk();
    }

    public function test_a_disabled_feature_closes_its_pages_and_hides_its_link(): void
    {
        $this->disable('library');

        $this->get(route('library.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('library.index'));
    }

    public function test_the_app_no_longer_receives_the_withheld_permissions(): void
    {
        $this->disable('badges');
        Sanctum::actingAs($this->admin, ['*']);

        $permissions = $this->getJson('/api/v1/bootstrap')->assertOk()->json('user.permissions');

        $this->assertNotContains('badges.manage', $permissions);
        $this->assertNotContains('badges.award', $permissions);
        $this->assertContains('students.manage', $permissions, 'وما سواها كما هو');
    }

    public function test_the_team_still_sees_everything(): void
    {
        $this->disable('library');
        $developer = User::factory()->create();
        $developer->assignGlobalRole('developer');

        $this->actingAs($developer)->get(route('library.index'))->assertOk();
    }

    public function test_another_institute_is_not_affected(): void
    {
        $other = Institute::factory()->create();
        $director = User::factory()->create();
        $this->assignInstituteRole($director, $other, 'admin');
        $this->disable('library');

        $this->actingAs($director)->withSession(['institute_id' => $other->id])
            ->get(route('library.index'))
            ->assertOk();
    }

    private function disable(string $feature): void
    {
        $this->institute->forceFill(['features' => [$feature => false]])->save();
    }
}
