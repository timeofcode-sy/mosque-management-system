<?php

namespace App\Support;

use App\Enums\PanelRole;
use App\Enums\RegistrationAudience;
use App\Enums\SyrianGovernorate;
use App\Rules\ReadableText;
use App\Rules\ValidPhone;
use Illuminate\Validation\Rule;

/**
 * ✅ م.11.6 — قواعدُ «أنشئ معهدك»: واحدةٌ للموقع (/start) وللتطبيق (POST /api/v1/signup)، فلا يقبل طريقٌ ما يرفضه الآخر.
 *
 * حقولُ المسجد والمدير والمكان هي نفسُها في «سجّل مسجدك» (MosqueRegistrationController) بقواعدها، ويزيد عليها اسمُ
 * الدخول وكلمةُ المرور والموافقةُ على الشروط.
 */
class SignupForm
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(?string $phoneCountry = null): array
    {
        return [
            'institute_name' => ['required', 'string', 'min:3', 'max:150', new ReadableText],
            'manager_first_name' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\p{M}\s.\'\-]+$/u', new ReadableText],
            'manager_last_name' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\p{M}\s.\'\-]+$/u', new ReadableText],
            'phone' => ['required', 'string', 'max:32', new ValidPhone($phoneCountry)],
            'governorate' => ['required', Rule::enum(SyrianGovernorate::class)],
            'area' => ['required', 'string', 'max:150', new ReadableText],
            'audience' => ['required', Rule::enum(RegistrationAudience::class)],
            'username' => [
                'required', 'string', 'min:4', 'max:32',
                'regex:/^[A-Za-z][A-Za-z0-9_.]*$/',
                'not_regex:'.self::generatedUsernamePattern(),
                Rule::unique('users', 'username'),
            ],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
            'terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'institute_name' => 'اسم المعهد أو المسجد',
            'manager_first_name' => 'الاسم الأول للمدير',
            'manager_last_name' => 'كنية المدير',
            'phone' => 'رقم الواتساب',
            'governorate' => 'المحافظة',
            'area' => 'المنطقة',
            'audience' => 'الطلاب المستهدفون',
            'username' => 'اسم الدخول',
            'password' => 'كلمة المرور',
            'terms' => 'الشروط',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'manager_first_name.regex' => 'اكتب الاسم بالأحرف فقط.',
            'manager_last_name.regex' => 'اكتب الكنية بالأحرف فقط.',
            'username.regex' => 'اسم الدخول بالأحرف اللاتينية والأرقام، ويبدأ بحرف.',
            'username.not_regex' => 'هذه الصيغة محجوزةٌ للحسابات التي يولّدها النظام. اختر اسماً آخر.',
            'username.unique' => 'اسم الدخول مستعمل. اختر غيره.',
            'terms.accepted' => 'وافق على الشروط وسياسة الخصوصية لتُكمل.',
        ];
    }

    /**
     * صيغةُ الأسماء المولَّدة (`admin1042`، `student2395`…): بادئةُ دورٍ ثم أرقامٌ وحدها. مديرٌ يختار إحداها يصادم
     * التسلسلَ الذي يولّده النظام (Credentials::username).
     */
    private static function generatedUsernamePattern(): string
    {
        $prefixes = implode('|', array_map(fn (PanelRole $role): string => preg_quote($role->usernamePrefix(), '/'), PanelRole::cases()));

        return '/^('.$prefixes.')\d+$/i';
    }
}
