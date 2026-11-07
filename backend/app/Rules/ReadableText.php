<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * نصٌّ يُقرأ: لا كلمةَ فيه من عشرين حرفاً فأكثر، وهذا شكلُ ما تكتبه الروبوتات عشوائياً.
 * والروابطُ والبريد مستثنيان، فطولُهما لا يدلّ على شيء.
 */
class ReadableText implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $words = preg_replace('~(?:https?://|www\.)\S+|\S+@\S+~iu', ' ', (string) $value) ?? '';

        if (preg_match('/\p{L}{20,}/u', $words) === 1) {
            $fail('لم نفهم :attribute، اكتبها بكلامٍ واضح.');
        }
    }
}
