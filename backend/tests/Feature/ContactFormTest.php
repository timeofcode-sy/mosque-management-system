<?php

namespace Tests\Feature;

use App\Enums\ContactMessageStatus;
use App\Enums\ContactSubject;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
