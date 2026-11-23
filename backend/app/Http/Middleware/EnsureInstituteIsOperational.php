<?php

namespace App\Http\Middleware;

use App\Models\Institute;
use App\Support\PanelScope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ✅ م.11.5 — اللوحةُ لا تفتح معهداً أوقفه الفريقُ أو أرشفه (Institute::isOperational).
 *
 * نظيرُ EnsureUserIsActive: من له معهدٌ آخرُ يعمل يُنقل إليه، ومن لا معهدَ له يعمل يُخرَج إلى صفحة الدخول ومعه السبب.
 * لا صفحةُ 403: تلك تحبسه في جلسةٍ لا يخرج منها، ولا يرى الموقعَ العامّ ولا زرَّ الخروج. والفريقُ لا يُمنع.
 */
class EnsureInstituteIsOperational
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->hasGlobalRole()) {
            return $next($request);
        }

        $institute = PanelScope::resolve($user);

        if ($institute === null || $institute->isOperational()) {
            return $next($request);
        }

        $working = PanelScope::institutesFor($user)->first(fn (Institute $other): bool => $other->isOperational());

        if ($working !== null && PanelScope::switchTo($working, $user)) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['username' => $institute->blockedMessage()]);
    }
}
