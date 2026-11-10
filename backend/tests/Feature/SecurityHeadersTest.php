<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ترويساتُ الحماية على اللوحة والـ API معاً — App\Http\Middleware\SecurityHeaders.
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_the_protective_headers(): void
    {
        $response = $this->get(route('home'))->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'));
        // 🔄 1.3.0 — النصوصُ من الموقع وحده.
        $this->assertStringContainsString("script-src 'self'", (string) $response->headers->get('Content-Security-Policy'));
        $response->assertHeaderMissing('X-Powered-By');
    }

    public function test_the_api_carries_them_too(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_hsts_follows_an_https_app_url_only(): void
    {
        config(['app.url' => 'http://192.168.1.10']);
        $this->get(route('home'))->assertHeaderMissing('Strict-Transport-Security');

        config(['app.url' => 'https://nuzuln.com']);
        $this->get(route('home'))->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_the_authenticated_api_is_rate_limited_per_account(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->getJson('/api/v1/auth/me')->assertOk()->assertHeader('X-RateLimit-Limit', '120');
    }

    public function test_the_121st_request_in_a_minute_is_refused_in_arabic(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/auth/me')->assertOk();
        }

        $this->getJson('/api/v1/auth/me')->assertStatus(429)->assertJsonPath('message', 'حاولتَ مراراً. أمهِل قليلاً ثم أعد المحاولة.');

        // حسابٌ آخر لا يدفع ثمنَ الأوّل، ولو كانا خلف عنوان المسجد نفسه.
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $this->getJson('/api/v1/auth/me')->assertOk();
    }
}
