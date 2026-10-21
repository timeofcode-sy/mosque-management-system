<?php

namespace Tests\Feature\Api;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «آخرُ استعمال» للرمز يُكتب مرّةً كلَّ عشر دقائق لا مع كل طلب — App\Models\PersonalAccessToken.
 */
class TokenUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_last_used_is_written_once_per_ten_minutes(): void
    {
        $plain = User::factory()->create()->createToken('phone')->plainTextToken;
        $token = PersonalAccessToken::query()->sole();
        // كلُّ طلبٍ حقيقيٍّ يمرّ بالحارس من جديد؛ والاختبارُ يُبقي الحارسَ وفيه المستخدمُ بين طلباته.
        $me = function () use ($plain): void {
            $this->app['auth']->forgetGuards();
            $this->withToken($plain)->getJson('/api/v1/auth/me')->assertOk();
        };

        $me();
        $first = $token->refresh()->last_used_at;
        $this->assertNotNull($first);

        $this->travel(5)->minutes();
        $me();
        $this->assertEquals($first, $token->refresh()->last_used_at);

        $this->travel(6)->minutes();
        $me();
        $this->assertTrue($token->refresh()->last_used_at->greaterThan($first));
    }
}
