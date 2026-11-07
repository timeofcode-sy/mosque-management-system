<?php

namespace Tests\Feature;

use App\Enums\ContactMessageStatus;
use App\Enums\ContactSubject;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * «تواصل معنا» — الاستمارةُ العامة وقنواتُ التواصل.
 */
class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function validPayload(array $overrides = []): array
    {
        return [
            'name' => 'أحمد الخطيب',
            'phone' => '0933 123 456',
            'email' => '',
            'subject' => ContactSubject::Demo->value,
            'message' => 'نرغب بعرضٍ تجريبيّ للنظام في معهدنا.',
            ...$overrides,
        ];
    }

    public function test_the_page_shows_the_form_the_direct_channels_and_every_subject(): void
    {
        $response = $this->get(route('contact'))
            ->assertOk()
            ->assertSee('data-test="submit-contact"', false)
            ->assertSee('data-test="contact-channels"', false)
            ->assertSee('https://wa.me/963986209313?text=', false);

        foreach (ContactSubject::cases() as $subject) {
            $response->assertSee($subject->label());
        }
    }

    public function test_a_complete_message_is_stored_as_new(): void
    {
        $this->post(route('contact.store'), $this->validPayload())
            ->assertRedirect(route('contact'))
            ->assertSessionHas('sent', true);

        $message = ContactMessage::sole();

        $this->assertSame('أحمد الخطيب', $message->name);
        $this->assertSame(ContactSubject::Demo, $message->subject);
        $this->assertSame(ContactMessageStatus::New, $message->status);
        $this->assertNull($message->email);
        $this->assertNotNull($message->ip_address);
    }

    public function test_the_thank_you_note_replaces_the_form_after_sending(): void
    {
        $this->followingRedirects()
            ->post(route('contact.store'), $this->validPayload())
            ->assertSee('data-test="contact-sent"', false)
            ->assertDontSee('data-test="submit-contact"', false);
    }

    public function test_an_email_alone_is_enough_to_reply(): void
    {
        $this->post(route('contact.store'), $this->validPayload(['phone' => '', 'email' => 'imam@example.com']))
            ->assertSessionHasNoErrors();

        $this->assertSame('imam@example.com', ContactMessage::sole()->email);
    }

    public function test_a_message_without_any_way_to_reply_is_rejected(): void
    {
        $this->from(route('contact'))
            ->post(route('contact.store'), $this->validPayload(['phone' => '', 'email' => '']))
            ->assertRedirect(route('contact'))
            ->assertSessionHasErrors(['phone', 'email']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_missing_or_unknown_fields_are_rejected(): void
    {
        $this->from(route('contact'))
            ->post(route('contact.store'), ['subject' => 'spam', 'phone' => 'call me', 'message' => 'hi'])
            ->assertRedirect(route('contact'))
            ->assertSessionHasErrors(['name', 'phone', 'subject', 'message']);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_syria_leads_the_country_list_and_is_chosen_first(): void
    {
        $this->assertSame('SY', array_key_first(config('phone_countries')));

        $this->get(route('contact'))
            ->assertSeeInOrder(['name="phone_country"', '<option value="SY" selected', '+963 سوريا', '<option value="'], false);
    }

    public function test_the_number_is_stored_with_its_country_code(): void
    {
        $this->post(route('contact.store'), $this->validPayload(['phone' => '0933 123 456', 'phone_country' => 'SY']))
            ->assertSessionHasNoErrors();

        $message = ContactMessage::sole();

        $this->assertSame('+963933123456', $message->phone);
        $this->assertSame('https://wa.me/963933123456', $message->whatsappUrl());
    }

    public function test_a_number_is_read_in_the_chosen_country(): void
    {
        $this->post(route('contact.store'), $this->validPayload(['phone' => '0501234567', 'phone_country' => 'SA']))
            ->assertSessionHasNoErrors();

        $this->assertSame('+966501234567', ContactMessage::sole()->phone);
    }

    public function test_a_number_written_with_its_own_code_wins_over_the_list(): void
    {
        $this->post(route('contact.store'), $this->validPayload(['phone' => '+90 555 123 45 67', 'phone_country' => 'SY']))
            ->assertSessionHasNoErrors();

        $this->assertSame('+905551234567', ContactMessage::sole()->phone);
    }

    public function test_arabic_digits_and_newer_syrian_prefixes_are_accepted(): void
    {
        $this->post(route('contact.store'), $this->validPayload(['phone' => '٠٩٣٣١٢٣٤٥٦']))->assertSessionHasNoErrors();
        $this->post(route('contact.store'), $this->validPayload(['phone' => '0971234567']))->assertSessionHasNoErrors();

        $this->assertSame(['+963933123456', '+963971234567'], ContactMessage::pluck('phone')->all());
    }

    public function test_a_tampered_country_falls_back_to_syria(): void
    {
        $this->post(route('contact.store'), $this->validPayload(['phone_country' => ['XX']]))->assertSessionHasNoErrors();

        $this->assertSame('+963933123456', ContactMessage::sole()->phone);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function badNumbers(): array
    {
        return [
            'the spam that arrived' => ['85343116465', 'SY'],
            'the same under another country' => ['85343116465', 'TR'],
            'too short' => ['0933', 'SY'],
            'a run of digits' => ['1234567', 'SY'],
            'zeros' => ['0000000000', 'SY'],
        ];
    }

    #[DataProvider('badNumbers')]
    public function test_a_random_number_is_rejected(string $phone, string $country): void
    {
        $this->from(route('contact'))
            ->post(route('contact.store'), $this->validPayload(['phone' => $phone, 'phone_country' => $country, 'email' => 'imam@example.com']))
            ->assertRedirect(route('contact'))
            ->assertSessionHasErrors('phone');

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_a_keyboard_mash_is_rejected_but_links_and_real_sentences_pass(): void
    {
        $this->from(route('contact'))
            ->post(route('contact.store'), $this->validPayload(['message' => 'Gfihudwgfyehjwowjifwhu fuehiqokewwfueiweqijwihrwu ifwiqdjwrhwijwijwirhwu nuzuln.com']))
            ->assertSessionHasErrors('message');

        $this->assertDatabaseCount('contact_messages', 0);

        $this->post(route('contact.store'), $this->validPayload(['message' => 'أرجو النظر في https://example.com/a-very-long-path/withaveryveryverylongwordinside']))
            ->assertSessionHasNoErrors();
    }

    public function test_a_name_holds_letters_only(): void
    {
        foreach (['12345', 'http://spam.example', 'أ'] as $name) {
            $this->from(route('contact'))
                ->post(route('contact.store'), $this->validPayload(['name' => $name]))
                ->assertSessionHasErrors('name');
        }

        $this->post(route('contact.store'), $this->validPayload(['name' => "عبدُ الله O'Neil-Smith"]))->assertSessionHasNoErrors();
    }

    public function test_a_filled_honeypot_is_thanked_and_dropped(): void
    {
        $this->post(route('contact.store'), $this->validPayload(['website' => 'https://spam.example']))
            ->assertRedirect(route('contact'))
            ->assertSessionHas('sent', true);

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_sending_is_throttled_per_address(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('contact.store'), $this->validPayload())->assertRedirect();
        }

        $this->post(route('contact.store'), $this->validPayload())->assertTooManyRequests();

        $this->assertDatabaseCount('contact_messages', 5);
    }
}
