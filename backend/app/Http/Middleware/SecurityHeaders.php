<?php

namespace App\Http\Middleware;

use App\Support\Demo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ترويساتُ الحماية على كل استجابة — اللوحة والـ API معاً.
 *
 * 🔑 **لا `script-src` في سياسة المحتوى عمداً.** Livewire وAlpine وFlux تحتاج `unsafe-eval`
 * وأنماطاً مضمَّنة، وسياسةٌ تسمح بها لا تحمي من XSS شيئاً وتكسر الصفحةَ عند أوّل مكتبةٍ جديدة.
 * فالسياسةُ ههنا ما لا يمسّ النصوص: لا تُضمَّن اللوحةُ في إطارِ موقعٍ آخر (Clickjacking)، ولا
 * يُبدَّل `<base>` ليحرف الروابط، ولا تُرسَل نماذجُها إلى غير الموقع، ولا إضافاتِ `<object>`.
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

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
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
