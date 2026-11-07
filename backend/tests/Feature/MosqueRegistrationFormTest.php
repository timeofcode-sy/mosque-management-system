<?php

namespace Tests\Feature;

use App\Enums\RegistrationAudience;
use App\Enums\RegistrationStatus;
use App\Enums\SyrianGovernorate;
use App\Models\MosqueRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «سجّل مسجدك» — الاستمارةُ العامة التي يصل إليها الزائر من زرّ الواجهة.
 */
class MosqueRegistrationFormTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function validPayload(array $overrides = []): array
    {
        return [
            'mosque_name' => 'مسجد النور',
            'manager_name' => 'أحمد الخطيب',
            'whatsapp' => '0933 123 456',
            'governorate' => SyrianGovernorate::RifDimashq->value,
            'area' => 'دوما',
            'audience' => RegistrationAudience::Male->value,
            'notes' => 'أربع حلقات، نحو ثمانين طالباً.',
            ...$overrides,
        ];
    }

    public function test_the_hero_button_leads_to_the_form(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('mosque-registration.create'), false);
    }

    public function test_the_form_lists_every_syrian_governorate(): void
    {
        $response = $this->get(route('mosque-registration.create'))->assertOk();

        foreach (SyrianGovernorate::cases() as $governorate) {
            $response->assertSee($governorate->label());
        }

        $response->assertSee('ذكور')->assertSee('إناث')->assertDontSee('ذكور وإناث');
    }

    public function test_a_complete_request_is_stored_as_pending(): void
    {
        $this->post(route('mosque-registration.store'), $this->validPayload())
            ->assertRedirect(route('mosque-registration.create'))
            ->assertSessionHas('registered', true);

        $registration = MosqueRegistration::sole();

        $this->assertSame('مسجد النور', $registration->mosque_name);
        $this->assertSame(SyrianGovernorate::RifDimashq, $registration->governorate);
        $this->assertSame(RegistrationAudience::Male, $registration->audience);
        $this->assertSame(RegistrationStatus::Pending, $registration->status);
        $this->assertNotNull($registration->ip_address);
    }

    public function test_the_thank_you_note_replaces_the_form_after_sending(): void
    {
        $this->followingRedirects()
            ->post(route('mosque-registration.store'), $this->validPayload())
            ->assertSee('data-test="registration-received"', false)
            ->assertDontSee('data-test="submit-registration"', false);
    }

    public function test_the_notes_are_optional(): void
    {
        $this->post(route('mosque-registration.store'), $this->validPayload(['notes' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(MosqueRegistration::sole()->notes);
    }

    public function test_missing_or_unknown_fields_are_rejected(): void
    {
        $this->from(route('mosque-registration.create'))
            ->post(route('mosque-registration.store'), [
                'governorate' => 'baghdad',
                'audience' => 'everyone',
                'whatsapp' => 'call me',
            ])
            ->assertRedirect(route('mosque-registration.create'))
            ->assertSessionHasErrors(['mosque_name', 'manager_name', 'whatsapp', 'governorate', 'area', 'audience']);

        $this->assertDatabaseCount('mosque_registrations', 0);
    }

    public function test_the_whatsapp_number_is_stored_with_its_country_code(): void
    {
        $this->get(route('mosque-registration.create'))
            ->assertSeeInOrder(['name="whatsapp_country"', '<option value="SY" selected', '+963 سوريا'], false);

        $this->post(route('mosque-registration.store'), $this->validPayload(['whatsapp' => '0501234567', 'whatsapp_country' => 'SA']))
            ->assertSessionHasNoErrors();

        $this->assertSame('+966501234567', MosqueRegistration::sole()->whatsapp);
    }

    public function test_a_random_number_or_a_keyboard_mash_is_rejected(): void
    {
        $this->from(route('mosque-registration.create'))
            ->post(route('mosque-registration.store'), $this->validPayload(['whatsapp' => '85343116465']))
            ->assertSessionHasErrors('whatsapp');

        $this->from(route('mosque-registration.create'))
            ->post(route('mosque-registration.store'), $this->validPayload(['notes' => 'fuehiqokewwfueiweqijwihrwu']))
            ->assertSessionHasErrors('notes');

        $this->assertDatabaseCount('mosque_registrations', 0);
    }

    public function test_a_filled_honeypot_is_thanked_and_dropped(): void
    {
        $this->post(route('mosque-registration.store'), $this->validPayload(['website' => 'https://spam.example']))
            ->assertRedirect(route('mosque-registration.create'))
            ->assertSessionHas('registered', true);

        $this->assertDatabaseCount('mosque_registrations', 0);
    }

    public function test_sending_is_throttled_per_address(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('mosque-registration.store'), $this->validPayload())->assertRedirect();
        }

        $this->post(route('mosque-registration.store'), $this->validPayload())->assertTooManyRequests();

        $this->assertDatabaseCount('mosque_registrations', 5);
    }

    public function test_the_whatsapp_link_turns_a_local_number_international(): void
    {
        $this->assertSame('https://wa.me/963933123456', MosqueRegistration::factory()->make(['whatsapp' => '0933 123 456'])->whatsappUrl());
        $this->assertSame('https://wa.me/905551234567', MosqueRegistration::factory()->make(['whatsapp' => '+90 555 123 45 67'])->whatsappUrl());
        $this->assertSame('https://wa.me/963933123456', MosqueRegistration::factory()->make(['whatsapp' => '00963933123456'])->whatsappUrl());
    }
}
