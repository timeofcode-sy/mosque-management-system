<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * صفحةُ طلب حذف الحساب — رابطُ «Delete account URL» في Google Play. يشترط المتجر أن تكون عامّة،
 * وتسمّي التطبيقَ أو مطوِّرَه، وتعرض خطواتِ الطلب، وتقول ما يُحذف وكم يبقى.
 */
class AccountDeletionPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_is_public_at_the_url_given_to_google_play(): void
    {
        $this->assertSame(url('delete-account'), route('account-deletion'));

        $this->get(route('account-deletion'))
            ->assertOk()
            ->assertSee('data-test="account-deletion"', false);
    }

    public function test_it_names_the_app_and_the_developer(): void
    {
        $this->get(route('account-deletion'))
            ->assertSee('نزلاً')
            ->assertSee(config('developer.name'));
    }

    public function test_it_shows_how_to_send_the_request(): void
    {
        $this->get(route('account-deletion'))
            ->assertSee('كيف تطلب الحذف')
            ->assertSee('mailto:Contact@timeofcode.com', false)
            ->assertSee('https://wa.me/963986209313', false)
            ->assertSee('اسم المستخدم واسم المعهد');
    }

    public function test_it_says_what_is_deleted_and_how_long_anything_is_kept(): void
    {
        $this->get(route('account-deletion'))
            ->assertSee('ما يُحذف')
            ->assertSee('سجلّات الحلقة')
            ->assertSee('خلال <span dir="ltr">30</span> يوماً', false)
            ->assertSee('خلال <span dir="ltr">90</span> يوماً', false)
            ->assertSee('from backups within 90 days');
    }
}
