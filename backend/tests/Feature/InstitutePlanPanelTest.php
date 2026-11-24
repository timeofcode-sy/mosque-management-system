<?php

namespace Tests\Feature;

use App\Actions\UpdateInstitutePlan;
use App\Enums\InstituteStatus;
use App\Models\InstituteEvent;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * ✅ م.11.5d — «حساب المعهد في نزلاً» في اللوحة وللتطبيق: الفريقُ يوقف المعهد ويفعّله، ويعدّل حدودَه وميزاتِه،
 * وكلُّ قرارٍ مسجَّل. ومديرُ المعهد لا يبلغ شيئاً منه.
 */
class InstitutePlanPanelTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private User $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        $this->team = User::factory()->create();
        $this->team->assignGlobalRole('super_admin');
    }

    public function test_the_edit_page_shows_the_plan_with_current_usage(): void
    {
        Student::factory()->count(3)->create(['institute_id' => $this->institute->id]);

        $this->actingAs($this->team)->get(route('institutes.edit', $this->institute))
            ->assertOk()
            ->assertSee('حساب المعهد في نزلاً')
            ->assertSee('المستعمل الآن: 3');
    }

    public function test_the_team_saves_limits_and_features_and_both_are_recorded(): void
    {
        $this->actingAs($this->team);

        Livewire::test('pages::institutes.form', ['institute' => $this->institute])
            ->set('limits.students', '150')
            ->set('features.library', false)
            ->call('savePlan')
            ->assertHasNoErrors();

        $institute = $this->institute->fresh();
        $this->assertSame(150, $institute->limits['students']);
        $this->assertNull($institute->limits['teachers'], 'الفارغُ بلا حد');
        $this->assertFalse($institute->features['library']);
        $this->assertEqualsCanonicalizing(
            [InstituteEvent::LIMITS_CHANGED, InstituteEvent::FEATURES_CHANGED],
            InstituteEvent::query()->pluck('event')->all(),
        );
    }

    public function test_suspending_needs_a_reason_then_activation_clears_it(): void
    {
        $this->actingAs($this->team);
        $page = Livewire::test('pages::institutes.form', ['institute' => $this->institute]);

        $page->call('setStatus', 'suspended')->assertDispatched('toast-show');
        $this->assertSame(InstituteStatus::Active, $this->institute->fresh()->status);

        $page->set('statusReason', 'مخالفة')->call('setStatus', 'suspended');
        $this->assertSame(InstituteStatus::Suspended, $this->institute->fresh()->status);

        $page->call('setStatus', 'active');
        $this->assertSame(InstituteStatus::Active, $this->institute->fresh()->status);
        $this->assertNull($this->institute->fresh()->suspended_reason);
    }

    public function test_the_list_shows_a_suspended_institute_as_such(): void
    {
        $this->institute->forceFill(['status' => InstituteStatus::Suspended, 'suspended_reason' => 'مراجعة'])->save();

        $this->actingAs($this->team)->get(route('institutes.index'))->assertOk()->assertSee('موقوف');
    }

    public function test_an_unchanged_save_records_nothing(): void
    {
        $this->app->make(UpdateInstitutePlan::class)->handle($this->team, $this->institute, [], []);

        $this->assertSame(0, InstituteEvent::query()->count());
    }

    public function test_the_director_reaches_none_of_it(): void
    {
        $this->get(route('institutes.edit', $this->institute))->assertForbidden();

        $this->expectException(RuntimeException::class);
        $this->app->make(UpdateInstitutePlan::class)->handle($this->admin, $this->institute, ['students' => 1], []);
    }

    public function test_the_app_reads_and_writes_the_plan_through_the_api(): void
    {
        Sanctum::actingAs($this->team, ['*']);

        $this->getJson("/api/v1/admin/institutes/{$this->institute->uuid}/plan")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.limits.0.key', 'students')
            ->assertJsonPath('data.limits.0.limit', null);

        $this->putJson("/api/v1/admin/institutes/{$this->institute->uuid}/plan", ['limits' => ['students' => 40], 'features' => ['badges' => false]])
            ->assertOk()
            ->assertJsonPath('data.limits.0.limit', 40);

        $this->putJson("/api/v1/admin/institutes/{$this->institute->uuid}/status", ['status' => 'suspended'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'اكتب سببَ الإيقاف: يقرؤه أهلُ المعهد حين يُردّون.');

        $this->putJson("/api/v1/admin/institutes/{$this->institute->uuid}/status", ['status' => 'suspended', 'reason' => 'مراجعة'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');
    }

    public function test_the_director_cannot_use_the_plan_api(): void
    {
        Sanctum::actingAs($this->admin, ['*']);

        $this->getJson("/api/v1/admin/institutes/{$this->institute->uuid}/plan")->assertForbidden();
    }
}
