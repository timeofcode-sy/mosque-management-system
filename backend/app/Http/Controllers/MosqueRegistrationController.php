<?php

namespace App\Http\Controllers;

use App\Enums\RegistrationAudience;
use App\Enums\RegistrationStatus;
use App\Enums\SyrianGovernorate;
use App\Models\MosqueRegistration;
use App\Rules\ReadableText;
use App\Rules\ValidPhone;
use App\Support\PhoneNumbers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «سجّل مسجدك» — الاستمارةُ العامة التي يصل إليها الزائر من زرّ الواجهة.
 *
 * صفحةٌ عامة بلا حساب، فحارساها: حدُّ الإرسال على المسار (throttle)، وحقلُ مصيدةٍ مخفيّ
 * (`website`) لا يملؤه إلا روبوت — فيُقال له «وصل طلبك» ولا يُحفظ شيء.
 */
class MosqueRegistrationController extends Controller
{
    public function create(): View
    {
        return view('site.register-mosque');
    }

    public function store(Request $request): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return to_route('mosque-registration.create')->with('registered', true);
        }

        $validated = $request->validate([
            'mosque_name' => ['required', 'string', 'max:150', new ReadableText],
            'manager_name' => ['required', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\p{M}\s.\'\-]+$/u', new ReadableText],
            'whatsapp' => ['required', 'string', 'max:32', new ValidPhone($request->input('whatsapp_country'))],
            'governorate' => ['required', Rule::enum(SyrianGovernorate::class)],
            'area' => ['required', 'string', 'max:150', new ReadableText],
            'audience' => ['required', Rule::enum(RegistrationAudience::class)],
            'notes' => ['nullable', 'string', 'max:2000', new ReadableText],
        ], [
            'manager_name.regex' => 'اكتب الاسم بالأحرف فقط.',
        ], [
            'mosque_name' => 'اسم المسجد',
            'manager_name' => 'اسم المدير',
            'whatsapp' => 'رقم الواتساب',
            'governorate' => 'المحافظة',
            'area' => 'المنطقة',
            'audience' => 'الطلاب المستهدفون',
            'notes' => 'الملاحظات',
        ]);

        MosqueRegistration::create([
            ...$validated,
            'whatsapp' => PhoneNumbers::e164($validated['whatsapp'], $request->input('whatsapp_country')),
            'status' => RegistrationStatus::Pending,
            'ip_address' => $request->ip(),
        ]);

        return to_route('mosque-registration.create')->with('registered', true);
    }
}
