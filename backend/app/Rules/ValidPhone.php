<?php

namespace App\Rules;

use App\Support\PhoneNumbers;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * رقمٌ صحيحٌ في الدولة المختارة بجانبه، لا مجرّد أرقامٍ متتالية.
 */
class ValidPhone implements ValidationRule
{
    public function __construct(private mixed $country) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || PhoneNumbers::e164($value, $this->country) === null) {
            $fail('هذا الرقم غير صحيح. تأكّد منه ومن رمز الدولة.');
        }
    }
}
