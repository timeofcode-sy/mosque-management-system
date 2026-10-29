<?php

namespace Tests\Feature\Livewire;

use App\Enums\ContactMessageStatus;
use App\Enums\ContactSubject;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * «رسائل التواصل» — ما وصل من «تواصل معنا»، عند المشرف الأعلى والمبرمج.
 */
class ContactMessagesScreenTest extends TestCase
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

    public function test_the_screen_lists_every_message(): void
    {
        ContactMessage::factory()->create(['name' => 'إمام مسجد التقوى', 'phone' => '0933123456']);
        ContactMessage::factory()->read()->create(['name' => 'مدير معهد الإيمان']);

        $this->get(route('contact-messages.index'))
            ->assertOk()
            ->assertSee('إمام مسجد التقوى')
            ->assertSee('مدير معهد الإيمان');
    }

    public function test_the_sidebar_counts_the_unread_messages(): void
    {
        ContactMessage::factory()->count(2)->create();
        ContactMessage::factory()->read()->create();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['رسائل التواصل', '2']);
    }

    public function test_an_institute_admin_cannot_open_the_messages(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('dashboard'))->assertOk()->assertDontSee('رسائل التواصل');
        $this->get(route('contact-messages.index'))->assertForbidden();
    }

    public function test_opening_a_new_message_marks_it_read_by_the_reader(): void
    {
        $message = ContactMessage::factory()->create(['message' => 'هل يعمل التطبيق على أجهزة أبل؟']);

        Livewire::test('pages::contact-messages.index')
            ->call('inspect', $message->id)
            ->assertSee('هل يعمل التطبيق على أجهزة أبل؟');

        $message->refresh();

        $this->assertSame(ContactMessageStatus::Read, $message->status);
        $this->assertSame($this->superAdmin->id, $message->handled_by);
    }

    public function test_the_screen_filters_by_status_and_subject(): void
    {
        ContactMessage::factory()->create(['name' => 'صاحب دعم', 'subject' => ContactSubject::Support]);
        ContactMessage::factory()->read()->create(['name' => 'صاحب شراكة', 'subject' => ContactSubject::Partnership]);

        Livewire::test('pages::contact-messages.index')
            ->set('status', ContactMessageStatus::Read->value)
            ->assertSee('صاحب شراكة')
            ->assertDontSee('صاحب دعم')
            ->set('status', '')
            ->set('subject', ContactSubject::Support->value)
            ->assertSee('صاحب دعم')
            ->assertDontSee('صاحب شراكة');
    }

    public function test_marking_new_again_forgets_who_handled_it(): void
    {
        $message = ContactMessage::factory()->create();

        Livewire::test('pages::contact-messages.index')
            ->call('setStatus', $message->id, ContactMessageStatus::Replied->value);

        $this->assertSame(ContactMessageStatus::Replied, $message->refresh()->status);

        Livewire::test('pages::contact-messages.index')
            ->call('setStatus', $message->id, ContactMessageStatus::New->value);

        $this->assertNull($message->refresh()->handled_by);
    }

    public function test_a_message_can_be_deleted(): void
    {
        $message = ContactMessage::factory()->create();

        Livewire::test('pages::contact-messages.index')
            ->call('confirmDelete', $message->id)
            ->call('delete');

        $this->assertModelMissing($message);
    }
}
