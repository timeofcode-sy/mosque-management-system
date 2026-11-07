{{--
    حقلُ الهاتف في الاستمارتين العامّتين: دولةٌ (`{name}_country`) ورقمٌ بجانبها، يفحصهما الخادمُ معاً (ValidPhone).
    والرمزُ قبل الاسم في الخيار ليبقى ظاهراً حين يضيق الحقل بالأسماء الطويلة.
--}}
@props(['name', 'label', 'required' => false])

@php
    use App\Support\PhoneNumbers;

    $selected = PhoneNumbers::country(old($name.'_country'));
    $example = '09xxxxxxxx';
@endphp

<div @class(['nz-field', 'nz-field--error' => $errors->has($name)])>
    <label for="{{ $name }}" class="nz-field__label">{{ $label }}</label>
    <div class="site-phone" dir="ltr">
        <select name="{{ $name }}_country" class="nz-field__input site-phone__country" aria-label="رمز الدولة" data-phone-country="{{ PhoneNumbers::DEFAULT_COUNTRY }}" data-test="{{ $name }}-country">
            @foreach (config('phone_countries') as $region => [$country, $dial])
                <option value="{{ $region }}" @selected($region === $selected)>+{{ $dial }} {{ $country }}</option>
            @endforeach
        </select>
        <input id="{{ $name }}" name="{{ $name }}" type="tel" inputmode="tel" value="{{ old($name) }}" class="nz-field__input" placeholder="{{ $selected === PhoneNumbers::DEFAULT_COUNTRY ? $example : '' }}" data-example="{{ $example }}" maxlength="32" pattern="[+0-9٠-٩۰-۹\s\-\(\)]{7,}" autocomplete="tel-national" data-error="اكتب رقماً صحيحاً." @required($required) @error($name) aria-invalid="true" @enderror aria-describedby="{{ $name }}-error">
    </div>
    <span id="{{ $name }}-error" class="nz-field__hint" data-field-error>@error($name){{ $message }}@enderror</span>
</div>
