<?php

namespace App\Http\Controllers;

use App\Actions\SignUpInstitute;
use App\Http\Middleware\SecurityHeaders;
use App\Support\PanelScope;
use App\Support\PhoneNumbers;
use App\Support\SignupForm;
use App\Support\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * ✅ م.11.6b — «أنشئ معهدك مجاناً» في الموقع (/start): الاستمارةُ ثم المعهدُ ومديرُه (SignUpInstitute)، ثم يدخل المديرُ
 * لوحتَه مباشرةً. بلا JS تعمل وتعود بأخطائها وقيمها كـ«سجّل مسجدك».
 *
 * والحرّاسُ أنفسُهم في التطبيق (Api\V1\SignupController): حدُّ المرّات، والمصيدة، و Turnstile متى ضُبط. وإن أُغلق
 * التسجيلُ (TENANCY_SIGNUP_ENABLED=false) عادت الصفحةُ إلى «سجّل مسجدك».
 */
class SignupPageController extends Controller
{
    public function create(): Response|RedirectResponse
    {
        if (! config('nuzuln.tenancy.signup_enabled')) {
            return to_route('mosque-registration.create');
        }

        $response = response()->view('site.signup', ['turnstileSiteKey' => Turnstile::enabled() ? Turnstile::siteKey() : null]);

        // نصُّ Turnstile من Cloudflare: يُؤذن به في هذه الصفحة وحدها.
        if (Turnstile::enabled()) {
            $response->headers->set('Content-Security-Policy', SecurityHeaders::policyAllowingScriptsFrom('https://challenges.cloudflare.com'));
        }

        return $response;
    }

    public function store(Request $request, SignUpInstitute $signUp): RedirectResponse
    {
        if (! config('nuzuln.tenancy.signup_enabled')) {
            return to_route('mosque-registration.create');
        }

        // روبوتٌ ملأ الحقلَ المخفي: يعود إلى الصفحة ولا يُنشأ شيء.
        if (filled($request->input('website'))) {
            return to_route('signup');
        }

        $validated = $request->validate(
            SignupForm::rules($request->input('phone_country')),
            SignupForm::messages(),
            SignupForm::attributes(),
        );

        if (! Turnstile::passes($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages(['captcha' => 'تعذّر التحقّق من أنك لست برنامجاً آلياً. أعد المحاولة.']);
        }

        ['institute' => $institute, 'user' => $user] = $signUp->handle([
            ...$validated,
            'phone' => PhoneNumbers::e164($validated['phone'], $request->input('phone_country')),
        ], $request->ip());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        PanelScope::activate($institute);

        return to_route('dashboard')->with('signed_up', true);
    }
}
