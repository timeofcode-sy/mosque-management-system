<?php

namespace Tests\Feature;

use App\Models\Institute;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ✅ م.11.6b — «أنشئ معهدك مجاناً» في الموقع (/start): الاستمارةُ، ثم المعهدُ ومديرُه، ثم لوحتُه مباشرةً.
 */
class SignupPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_the_home_page_leads_to_the_signup_and_still_offers_help(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('signup'), false)
            ->assertSee(route('mosque-registration.create'), false);
    }

    public function test_the_form_asks_for_the_institute_and_the_account(): void
    {
        $this->get(route('signup'))
            ->assertOk()
            ->assertSee('أنشئ معهدك في نزلاً')
            ->assertSee('name="username"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertSee('name="terms"', false)
            ->assertSee(route('mosque-registration.create'), false)
            ->assertDontSee('cf-turnstile', false);
    }

    public function test_a_director_signs_up_and_lands_in_the_panel_of_the_new_institute(): void
    {
        $this->post(route('signup.store'), $this->form())->assertRedirect(route('dashboard'));

        $director = User::query()->where('username', 'abu.mahmoud')->sole();
        $institute = Institute::query()->sole();

        $this->assertAuthenticatedAs($director);
        $this->assertSame($institute->id, session('institute_id'));
        $this->assertSame('self_signup', $institute->source);

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('students.index'))->assertOk();
    }

    public function test_errors_come_back_with_the_values_kept(): void
    {
        $this->from(route('signup'))
            ->post(route('signup.store'), $this->form(['password_confirmation' => 'مختلفة', 'terms' => null]))
            ->assertRedirect(route('signup'))
            ->assertSessionHasErrors(['password', 'terms'])
            ->assertSessionHasInput('institute_name', 'مسجد الرحمن');

        $this->assertSame(0, Institute::query()->count());
        $this->assertGuest();
    }

    public function test_a_filled_honeypot_creates_nothing(): void
    {
        $this->post(route('signup.store'), $this->form(['website' => 'spam']))->assertRedirect(route('signup'));

        $this->assertSame(0, Institute::query()->count());
    }

    public function test_turnstile_appears_with_its_script_allowed_only_here(): void
    {
        config(['services.turnstile.site_key' => 'site-key', 'services.turnstile.secret_key' => 'secret']);

        $page = $this->get(route('signup'))->assertOk()->assertSee('data-sitekey="site-key"', false);
        $this->assertStringContainsString('https://challenges.cloudflare.com', (string) $page->headers->get('Content-Security-Policy'));

        $home = $this->get(route('home'));
        $this->assertStringNotContainsString('challenges.cloudflare.com', (string) $home->headers->get('Content-Security-Policy'));
    }

    public function test_turnstile_is_checked_on_submit(): void
    {
        config(['services.turnstile.site_key' => 'site-key', 'services.turnstile.secret_key' => 'secret']);
        Http::fake(['challenges.cloudflare.com/*' => fn (Request $request) => Http::response(['success' => $request['response'] === 'صحيح'])]);

        $this->post(route('signup.store'), $this->form())->assertSessionHasErrors('captcha');
        $this->post(route('signup.store'), $this->form(['cf-turnstile-response' => 'صحيح']))->assertRedirect(route('dashboard'));
    }

    public function test_the_team_sees_the_new_institute_among_the_registrations(): void
    {
        $this->post(route('signup.store'), $this->form())->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        $team = User::factory()->create();
        $team->assignGlobalRole('super_admin');

        $this->actingAs($team)->get(route('registrations.index'))
            ->assertOk()
            ->assertSee('أنشأه بنفسه')
            ->assertSee(route('institutes.edit', Institute::query()->sole()), false);
    }

    public function test_closed_signup_sends_visitors_to_the_assisted_form(): void
    {
        config(['nuzuln.tenancy.signup_enabled' => false]);

        $this->get(route('signup'))->assertRedirect(route('mosque-registration.create'));
        $this->post(route('signup.store'), $this->form())->assertRedirect(route('mosque-registration.create'));
        $this->get(route('mosque-registration.create'))->assertOk()->assertDontSee('data-test="self-signup-link"', false);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return array_filter([
            'institute_name' => 'مسجد الرحمن',
            'manager_first_name' => 'محمود',
            'manager_last_name' => 'الحلبي',
            'phone' => '0944123456',
            'phone_country' => 'SY',
            'governorate' => 'damascus',
            'area' => 'المزة',
            'audience' => 'male',
            'username' => 'abu.mahmoud',
            'password' => 'كلمة-سر-قوية-1',
            'password_confirmation' => 'كلمة-سر-قوية-1',
            'terms' => '1',
            ...$overrides,
        ], fn ($value): bool => $value !== null);
    }
}
