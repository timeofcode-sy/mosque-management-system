<?php

namespace Tests\Feature\Livewire;

use App\Enums\RegistrationStatus;
use App\Enums\SyrianGovernorate;
use App\Models\MosqueRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * «طلبات التسجيل» — ما وصل من «سجّل مسجدك»، عند المشرف الأعلى والمبرمج.
 */
class RegistrationsScreenTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();

        $this->superAdmin = User::factory()->create();
        $this->superAdmin->assignGlobalRole('super_admin');
        $this->actingAs($this->superAdmin);
    }

    public function test_the_screen_lists_every_request(): void
    {
        MosqueRegistration::factory()->create(['mosque_name' => 'مسجد التقوى', 'whatsapp' => '0933123456']);
        MosqueRegistration::factory()->contacted()->create(['mosque_name' => 'مسجد الإيمان']);

        $this->get(route('registrations.index'))
            ->assertOk()
            ->assertSee('مسجد التقوى')
            ->assertSee('مسجد الإيمان')
            ->assertSee('https://wa.me/963933123456', false);
    }

    public function test_the_sidebar_counts_the_new_requests(): void
    {
        MosqueRegistration::factory()->count(3)->create();
        MosqueRegistration::factory()->contacted()->create();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('طلبات التسجيل')
            ->assertSeeInOrder(['طلبات التسجيل', '3']);
    }

    public function test_an_institute_admin_does_not_see_the_requests_in_the_sidebar(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('dashboard'))->assertOk()->assertDontSee('طلبات التسجيل');
    }

    public function test_the_screen_filters_by_status_and_governorate(): void
    {
        MosqueRegistration::factory()->create(['mosque_name' => 'مسجد حلبي', 'governorate' => SyrianGovernorate::Aleppo]);
        MosqueRegistration::factory()->contacted()->create(['mosque_name' => 'مسجد دمشقي', 'governorate' => SyrianGovernorate::Damascus]);

        Livewire::test('pages::registrations.index')
            ->set('status', RegistrationStatus::Contacted->value)
            ->assertSee('مسجد دمشقي')
            ->assertDontSee('مسجد حلبي')
            ->set('status', '')
            ->set('governorate', SyrianGovernorate::Aleppo->value)
            ->assertSee('مسجد حلبي')
            ->assertDontSee('مسجد دمشقي');
    }

    public function test_changing_the_status_records_who_reviewed_it(): void
    {
        $registration = MosqueRegistration::factory()->create();

        Livewire::test('pages::registrations.index')
            ->call('setStatus', $registration->id, RegistrationStatus::Accepted->value);

        $registration->refresh();

        $this->assertSame(RegistrationStatus::Accepted, $registration->status);
        $this->assertSame($this->superAdmin->id, $registration->reviewed_by);
        $this->assertNotNull($registration->reviewed_at);

        Livewire::test('pages::registrations.index')
            ->call('setStatus', $registration->id, RegistrationStatus::Pending->value);

        $this->assertNull($registration->refresh()->reviewed_by);
    }

    public function test_the_details_show_the_notes(): void
    {
        $registration = MosqueRegistration::factory()->create(['notes' => 'نريد البدء مع الدورة الصيفية.']);

        Livewire::test('pages::registrations.index')
            ->assertDontSee('نريد البدء مع الدورة الصيفية.')
            ->call('inspect', $registration->id)
            ->assertSee('نريد البدء مع الدورة الصيفية.');
    }

    public function test_a_request_can_be_deleted(): void
    {
        $registration = MosqueRegistration::factory()->create();

        Livewire::test('pages::registrations.index')
            ->call('confirmDelete', $registration->id)
            ->call('delete');

        $this->assertModelMissing($registration);
    }
}
