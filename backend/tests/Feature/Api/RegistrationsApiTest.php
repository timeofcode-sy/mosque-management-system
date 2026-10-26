<?php

namespace Tests\Feature\Api;

use App\Enums\RegistrationStatus;
use App\Models\MosqueRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsApiActor;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * «طلبات التسجيل» في برنامج الإدارة — `/api/v1/admin/registrations`، خلف `institutes.manage`.
 */
class RegistrationsApiTest extends TestCase
{
    use BuildsApiActor, BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_the_super_admin_reads_every_request_newest_first(): void
    {
        MosqueRegistration::factory()->create(['mosque_name' => 'مسجد قديم', 'created_at' => now()->subDay()]);
        MosqueRegistration::factory()->create(['mosque_name' => 'مسجد جديد', 'whatsapp' => '0933123456']);

        $this->actingAsGlobalRole('super_admin');

        $this->getJson('/api/v1/admin/registrations')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.mosque_name', 'مسجد جديد')
            ->assertJsonPath('data.0.whatsapp_url', 'https://wa.me/963933123456')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.status_label', 'جديد');
    }

    public function test_the_list_filters_by_status(): void
    {
        MosqueRegistration::factory()->create();
        MosqueRegistration::factory()->contacted()->create(['mosque_name' => 'مسجد تواصلنا معه']);

        $this->actingAsGlobalRole('developer');

        $this->getJson('/api/v1/admin/registrations?status=contacted')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.mosque_name', 'مسجد تواصلنا معه');
    }

    public function test_the_status_changes_and_records_the_reviewer(): void
    {
        $registration = MosqueRegistration::factory()->create();
        $reviewer = $this->actingAsGlobalRole('super_admin');

        $this->putJson("/api/v1/admin/registrations/{$registration->id}", ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.reviewer', $reviewer->name);

        $this->assertSame(RegistrationStatus::Accepted, $registration->refresh()->status);
        $this->assertSame($reviewer->id, $registration->reviewed_by);

        $this->putJson("/api/v1/admin/registrations/{$registration->id}", ['status' => 'approved'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_a_request_is_deleted(): void
    {
        $registration = MosqueRegistration::factory()->create();

        $this->actingAsGlobalRole('developer');

        $this->deleteJson("/api/v1/admin/registrations/{$registration->id}")->assertNoContent();

        $this->assertModelMissing($registration);
    }

    public function test_an_institute_admin_cannot_reach_the_requests(): void
    {
        $registration = MosqueRegistration::factory()->create();

        $this->actingAsAdministrator($this->institute, 'admin');

        $this->getJson('/api/v1/admin/registrations')->assertForbidden();
        $this->putJson("/api/v1/admin/registrations/{$registration->id}", ['status' => 'accepted'])->assertForbidden();
        $this->deleteJson("/api/v1/admin/registrations/{$registration->id}")->assertForbidden();

        $this->assertModelExists($registration);
    }
}
