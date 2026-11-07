<?php

namespace App\Http\Controllers;

use App\Enums\ContactMessageStatus;
use App\Enums\ContactSubject;
use App\Models\ContactMessage;
use App\Rules\ReadableText;
use App\Rules\ValidPhone;
use App\Support\PhoneNumbers;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «تواصل معنا» — استمارةُ الموقع العام وقنواتُ التواصل المباشر والأسئلةُ الشائعة.
 *
 * حارساها كحارسَي «سجّل مسجدك»: حدُّ الإرسال على المسار، وحقلُ المصيدة المخفيّ (`website`).
 * ويكفي من وسيلتَي الرد واحدة: الهاتف أو البريد. والهاتفُ يُفحص مع دولته (`phone_country`) ويُحفظ دولياً.
 */
class ContactController extends Controller
{
    public function create(): View
    {
        return view('site.contact');
    }

    public function store(Request $request): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return to_route('contact')->with('sent', true);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\p{M}\s.\'\-]+$/u', new ReadableText],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32', new ValidPhone($request->input('phone_country'))],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:150'],
            'subject' => ['required', Rule::enum(ContactSubject::class)],
            'message' => ['required', 'string', 'min:10', 'max:3000', new ReadableText],
        ], [
            'name.regex' => 'اكتب اسمك بالأحرف فقط.',
            'phone.required_without' => 'اكتب رقم الهاتف أو البريد الإلكتروني لنردّ عليك.',
            'email.required_without' => 'اكتب البريد الإلكتروني أو رقم الهاتف لنردّ عليك.',
        ], [
            'name' => 'الاسم',
            'phone' => 'رقم الهاتف',
            'email' => 'البريد الإلكتروني',
            'subject' => 'الموضوع',
            'message' => 'الرسالة',
        ]);

        ContactMessage::create([
            ...$validated,
            'phone' => PhoneNumbers::e164($validated['phone'] ?? null, $request->input('phone_country')),
            'status' => ContactMessageStatus::New,
            'ip_address' => $request->ip(),
        ]);

        return to_route('contact')->with('sent', true);
    }
}
