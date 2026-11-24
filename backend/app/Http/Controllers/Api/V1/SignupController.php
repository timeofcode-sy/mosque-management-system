<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\SignUpInstitute;
use App\Http\Controllers\Controller;
use App\Support\PhoneNumbers;
use App\Support\SignupForm;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * ✅ م.11.6 — «أنشئ معهدك» من التطبيق: معهدٌ جديد ومديرُه وتوكنُه في طلبٍ واحد (SignUpInstitute).
 *
 * الردُّ بشكل ردّ الدخول نفسه (`{token, user}`)، فيُكمل التطبيقُ مسارَه المعتاد بعده: تسجيلُ الجهاز ثم bootstrap.
 * وحرّاسُه ثلاثة: حدُّ المرّات على العنوان (throttle:signup)، وحقلُ المصيدة `website`، و Turnstile متى ضُبط.
 */
class SignupController extends Controller
{
    public function store(Request $request, SignUpInstitute $signUp): JsonResponse
    {
        if (! config('nuzuln.tenancy.signup_enabled')) {
            return response()->json(['message' => 'التسجيلُ الذاتي متوقّفٌ الآن. اطلب معهدك من «سجّل مسجدك» في nuzuln.com.', 'code' => 'signup_closed'], 403);
        }

        // روبوتٌ ملأ الحقلَ المخفي: لا يُقال له لماذا.
        if (filled($request->input('website'))) {
            return response()->json(['message' => 'تعذّر إنشاءُ المعهد.'], 422);
        }

        $validated = $request->validate([
            ...SignupForm::rules($request->input('phone_country')),
            'device_name' => ['required', 'string', 'max:64'],
            'captcha_token' => ['nullable', 'string', 'max:4096'],
        ], SignupForm::messages(), SignupForm::attributes());

        if (! Turnstile::passes($validated['captcha_token'] ?? null, $request->ip())) {
            throw ValidationException::withMessages(['captcha_token' => 'تعذّر التحقّق من أنك لست برنامجاً آلياً. أعد المحاولة.']);
        }

        ['user' => $user] = $signUp->handle([
            ...$validated,
            'phone' => PhoneNumbers::e164($validated['phone'], $request->input('phone_country')),
        ], $request->ip());

        return response()->json([
            'token' => $user->createToken($validated['device_name'])->plainTextToken,
            'user' => AuthController::identity($user),
        ], 201);
    }
}
