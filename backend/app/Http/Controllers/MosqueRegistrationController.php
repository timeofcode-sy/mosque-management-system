<?php

namespace App\Http\Controllers;

use App\Enums\RegistrationAudience;
use App\Enums\RegistrationStatus;
use App\Enums\SyrianGovernorate;
use App\Models\MosqueRegistration;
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
            'mosque_name' => ['required', 'string', 'max:150'],
            'manager_name' => ['required', 'string', 'max:150'],
            'whatsapp' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9\s\-()]{7,}$/'],
            'governorate' => ['required', Rule::enum(SyrianGovernorate::class)],
            'area' => ['required', 'string', 'max:150'],
            'audience' => ['required', Rule::enum(RegistrationAudience::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], attributes: [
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
            'status' => RegistrationStatus::Pending,
            'ip_address' => $request->ip(),
        ]);

        return to_route('mosque-registration.create')->with('registered', true);
    }
}
