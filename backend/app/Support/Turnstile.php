<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ✅ م.11.6 — Cloudflare Turnstile: يصدّ الروبوتات عن «أنشئ معهدك» بلا أن يسأل الإنسانَ شيئاً.
 *
 * ليس تحقّقاً من الهوية (قرارُ المالك: التسجيلُ بلا تحقّق) — بل حارسٌ ثالثٌ مع حدّ المرّات وحقل المصيدة. وبلا مفاتيح
 * في `.env` (التطوير والاختبار والخادمُ المحلّي) لا يُطلب، ومع المفاتيح لا يمرّ طلبٌ بلا رمزٍ صحيح.
 */
class Turnstile
{
    private const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    public static function siteKey(): ?string
    {
        return config('services.turnstile.site_key');
    }

    public static function passes(?string $token, ?string $ip): bool
    {
        if (! self::enabled()) {
            return true;
        }

        if (blank($token)) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(10)->post(self::VERIFY_URL, array_filter([
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (Throwable $exception) {
            // Cloudflare غائب: الرفضُ أسلمُ من فتح الباب للروبوتات، والسببُ في Sentry.
            report($exception);

            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }
}
