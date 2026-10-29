<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * عنوانٌ واحد للموقع: من وصل إلى www.nuzuln.com يُحال بـ 301 إلى nuzuln.com (من `app.url`)، فلا يرى
 * محرّكُ البحث نسختين من كل صفحة.
 *
 * لا يمسّ إلا www أمامَ العنوان الرسمي نفسِه: نسخةُ العرض (demo.) والخادمُ المحلّي في شبكة المسجد
 * وطلباتُ الكتابة تمرّ كما هي.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $canonical = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (
            $canonical
            && $request->isMethodSafe()
            && strcasecmp($request->getHost(), 'www.'.$canonical) === 0
        ) {
            return redirect()->to(rtrim((string) config('app.url'), '/').$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
