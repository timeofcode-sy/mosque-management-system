<?php

namespace App\Http\Controllers\Api\V1;

use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use App\Support\Demo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * «حسابي» في التطبيق: الاسمُ والبريد، وحذفُ الحساب بكلمة المرور — بقواعد `settings/profile` نفسِها.
 */
class AccountController extends Controller
{
    use ProfileValidationRules;

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_if(Demo::protects($user), 403, Demo::LOCKED);

        $rules = $this->profileRules($user->id);

        // البريدُ اختياريٌّ لمن يدخل باسم المستخدم، كما في الموقع.
        if ($user->username !== null) {
            $rules['email'] = collect($rules['email'])->reject(fn ($rule) => $rule === 'required')->prepend('nullable')->values()->all();
        }

        $user->fill($request->validate($rules, attributes: [
            'first_name' => 'الاسم الأول', 'last_name' => 'الكنية', 'email' => 'البريد',
        ]));

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return response()->json(AuthController::identity($user));
    }

    /**
     * الحذفُ بكلمة المرور دائماً: هاتفٌ مفتوحٌ في يد غير صاحبه لا يكفي لمحو حسابه.
     */
    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_if(Demo::protects($user), 403, Demo::LOCKED);

        $validated = $request->validate(['password' => ['required', 'string']], attributes: ['password' => 'كلمة المرور']);

        if (! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => ['كلمة المرور غير صحيحة.']]);
        }

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });

        return response()->json(status: 204);
    }
}
