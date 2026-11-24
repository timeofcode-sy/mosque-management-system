<?php

namespace Tests\Feature;

use App\Enums\PanelRole;
use App\Enums\RegistrationStatus;
use App\Models\Course;
use App\Models\Institute;
use App\Models\MosqueRegistration;
use App\Models\User;
use App\Support\InstituteLimits;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ✅ م.11.6a — «أنشئ معهدك» من التطبيق (POST /api/v1/signup): معهدٌ ومديرُه وتوكنُه في طلبٍ واحد، بحدوده الافتراضية،
 * ومسجَّلاً في «طلبات التسجيل» للفريق — وحرّاسُه: الحدُّ على العنوان، والمصيدة، و Turnstile.
 */
class SignupApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_a_director_creates_the_institute_and_gets_straight_in(): void
    {
        $response = $this->postJson('/api/v1/signup', $this->form());

        $response->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'username', 'roles']]);
        $this->assertContains('admin', $response->json('user.roles'));

        $institute = Institute::query()->sole();
        $director = User::query()->where('username', 'abu.mahmoud')->sole();

        $this->assertSame('مسجد الرحمن', $institute->name);
        $this->assertSame('self_signup', $institute->source);
        $this->assertSame($director->id, $institute->owner_user_id);
        $this->assertSame(1000, InstituteLimits::limitOf($institute, 'students'), 'الحدودُ الافتراضية');
        $this->assertSame([PanelRole::Admin->value], $director->allRoleNames());
        $this->assertSame([$institute->id], $director->instituteIds());
        $this->assertSame(1, Course::query()->where('institute_id', $institute->id)->count(), 'ومعه دورةٌ أولى');

        // التوكنُ يفتح المعهدَ مباشرةً.
        $this->withToken($response->json('token'))->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('institute.uuid', $institute->uuid);
    }

    public function test_the_team_sees_it_among_the_registrations(): void
    {
        $this->postJson('/api/v1/signup', $this->form())->assertCreated();

        $registration = MosqueRegistration::query()->sole();

        $this->assertSame(RegistrationStatus::Accepted, $registration->status);
        $this->assertSame(Institute::query()->value('id'), $registration->institute_id);
        $this->assertSame('+963944123456', $registration->whatsapp);
        $this->assertFalse($registration->possible_duplicate);
    }

    public function test_the_same_number_again_is_flagged_not_refused(): void
    {
        $this->postJson('/api/v1/signup', $this->form())->assertCreated();
        $this->postJson('/api/v1/signup', $this->form(['username' => 'abu.mahmoud2', 'institute_name' => 'معهد آخر']))->assertCreated();

        $this->assertTrue(MosqueRegistration::query()->latest('id')->first()->possible_duplicate);
        $this->assertSame(2, Institute::query()->count());
    }

    public function test_the_form_is_validated_in_arabic(): void
    {
        User::factory()->create(['username' => 'taken']);

        $this->postJson('/api/v1/signup', $this->form([
            'username' => 'taken',
            'password_confirmation' => 'غير مطابقة',
            'terms' => false,
            'governorate' => 'atlantis',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username', 'password', 'terms', 'governorate'])
            ->assertJsonPath('errors.username.0', 'اسم الدخول مستعمل. اختر غيره.');

        $this->assertSame(0, Institute::query()->count());
    }

    public function test_a_generated_username_pattern_is_reserved(): void
    {
        $this->postJson('/api/v1/signup', $this->form(['username' => 'admin1042']))
            ->assertStatus(422)
            ->assertJsonPath('errors.username.0', 'هذه الصيغة محجوزةٌ للحسابات التي يولّدها النظام. اختر اسماً آخر.');
    }

    public function test_a_failure_after_the_institute_leaves_nothing_behind(): void
    {
        // رقمُ الواتساب صالح، والاسمُ يمرّ بالتحقّق ثم يُرفض في القاعدة: يحاكي فشلاً بعد إنشاء المعهد.
        User::creating(fn (User $user) => $user->username === 'abu.mahmoud' ? throw new \RuntimeException('قاعدةٌ غائبة') : null);

        try {
            $this->withoutExceptionHandling()->postJson('/api/v1/signup', $this->form());
            $this->fail('كان يجب أن يفشل');
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Institute::withTrashed()->count());
        $this->assertSame(0, MosqueRegistration::query()->count());
    }

    public function test_a_filled_honeypot_creates_nothing(): void
    {
        $this->postJson('/api/v1/signup', $this->form(['website' => 'http://spam.example']))->assertStatus(422);

        $this->assertSame(0, Institute::query()->count());
    }

    public function test_signing_up_is_limited_per_address(): void
    {
        foreach (range(1, 3) as $index) {
            $this->postJson('/api/v1/signup', $this->form(['username' => "director{$index}x", 'institute_name' => "معهد رقم {$index}"]))->assertCreated();
        }

        $this->postJson('/api/v1/signup', $this->form(['username' => 'director4x']))->assertStatus(429);
    }

    public function test_turnstile_is_required_once_configured(): void
    {
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']);
        // Cloudflare المزيّف يقبل رمزاً واحداً بعينه.
        Http::fake(['challenges.cloudflare.com/*' => fn (Request $request) => Http::response([
            'success' => $request['response'] === 'رمزٌ صحيح',
        ])]);

        $this->postJson('/api/v1/signup', $this->form())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['captcha_token']);

        $this->postJson('/api/v1/signup', $this->form(['captcha_token' => 'رمزٌ مزيّف']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['captcha_token']);

        $this->postJson('/api/v1/signup', $this->form(['captcha_token' => 'رمزٌ صحيح']))->assertCreated();
    }

    public function test_signup_can_be_closed_from_the_environment(): void
    {
        config(['nuzuln.tenancy.signup_enabled' => false]);

        $this->postJson('/api/v1/signup', $this->form())->assertForbidden()->assertJsonPath('code', 'signup_closed');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'institute_name' => 'مسجد الرحمن',
            'manager_first_name' => 'محمود',
            'manager_last_name' => 'الحلبي',
            'phone' => '0944123456',
            'governorate' => 'damascus',
            'area' => 'المزة',
            'audience' => 'male',
            'username' => 'abu.mahmoud',
            'password' => 'كلمة-سر-قوية-1',
            'password_confirmation' => 'كلمة-سر-قوية-1',
            'terms' => true,
            'device_name' => 'هاتف المدير',
            ...$overrides,
        ];
    }
}
