<?php

namespace App\Http\Middleware;

use App\Support\Demo;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * ترويساتُ الحماية على كل استجابة — اللوحة والـ API معاً.
 *
 * Livewire وAlpine وFlux تحتاج `unsafe-eval` ونصوصاً مضمَّنة، فلا تمنع السياسةُ حقنَ نصٍّ مضمَّن. وما تمنعه:
 * أن تُضمَّن اللوحةُ في إطارِ موقعٍ آخر (Clickjacking)، وأن يُبدَّل `<base>` ليحرف الروابط، وأن تُرسَل نماذجُها
 * إلى غير الموقع، وإضافاتِ `<object>`. 🔄 1.3.0 — **ونصوصاً من غير الموقع** (`script-src 'self'`): حقنُ
 * `<script src>` من نطاقٍ آخر لا يُحمَّل، وكلُّ نصوص اللوحة والموقع من الموقع نفسه (Vite وLivewire).
 * وخادمُ Vite في التطوير (`npm run dev`) نطاقٌ آخر، فلا تُضاف القاعدةُ حين يعمل.
 *
 * و`Strict-Transport-Security` على https وحده: ترويسةٌ على http يتجاهلها المتصفّح، وعلى
 * خادمٍ محلّيٍّ في شبكة المسجد بلا شهادة تُقفله عن الأجهزة سنةً كاملة.
 */
class SecurityHeaders
{
    /** @var array<string, string> */
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()',
        'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'",
    ];

    /** يُلحق بسياسة المحتوى خارجَ التطوير — انظر رأس الصنف. */
    public const SCRIPT_SOURCES = "script-src 'self' 'unsafe-inline' 'unsafe-eval'";

    /**
     * ✅ م.11.6 — سياسةٌ كاملة تأذن بنصوص نطاقٍ بعينه، لصفحةٍ واحدة تحتاجه (Turnstile في «أنشئ معهدك»). تُضبط على
     * الاستجابة نفسها فتتركها الوسيطةُ كما هي، ولا يتّسع الإذنُ لغير تلك الصفحة.
     */
    public static function policyAllowingScriptsFrom(string ...$origins): string
    {
        return self::HEADERS['Content-Security-Policy'].'; '.trim(self::SCRIPT_SOURCES.' '.implode(' ', $origins));
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        $policy = (string) $response->headers->get('Content-Security-Policy');
        if (! Vite::isRunningHot() && ! str_contains($policy, 'script-src')) {
            $response->headers->set('Content-Security-Policy', $policy.'; '.self::SCRIPT_SOURCES);
        }

        // خلف CDN الاستضافة يصل الطلبُ بـ http، فعنوانُ التطبيق هو الحَكَم كما في URL::forceScheme.
        if ($request->isSecure() || str_starts_with((string) config('app.url'), 'https://')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // نسخةُ العرض لا تُفهرَس: أسماؤها وهمية، ولا يصلها أحدٌ إلا برابطٍ يُعطى له. ولا الـ API: بياناتٌ لا صفحات.
        if (Demo::enabled() || $request->is('api/*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        // نسخةُ PHP لا تعني الزائرَ وتدلّ المهاجمَ على ثغراتها.
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
