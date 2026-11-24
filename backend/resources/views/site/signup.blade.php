{{--
    ✅ م.11.6b — «أنشئ معهدك مجاناً» (/start): المديرُ ينشئ معهدَه وحسابَه بنفسه ويدخل لوحتَه في دقيقتين (SignUpInstitute).
    بتصميم «سجّل مسجدك» وحقولِها نفسِها، ويزيد عليها اسمُ الدخول وكلمةُ المرور والموافقةُ على الشروط. وتعمل بلا JS
    وتعود بأخطائها وقيمها؛ و Turnstile يظهر متى ضُبط مفتاحاه. ومن أراد أن نجهّز معهدَه عنه فله «سجّل مسجدك».
--}}
@php
    use App\Enums\RegistrationAudience;
    use App\Enums\SyrianGovernorate;
@endphp

<x-layouts::site
    title="أنشئ معهدك مجاناً في نزلاً"
    description="أنشئ معهدك أو حلقة مسجدك في نزلاً مجاناً خلال دقيقتين: حسابُ المدير ولوحتُه جاهزان فوراً، ثم أضف حلقاتك وأساتذتك وطلابك أو استوردهم من Excel."
    :breadcrumbs="['أنشئ معهدك' => 'signup']"
>
    <x-site.page-hero
        eyebrow="مجاناً"
        title="أنشئ معهدك في نزلاً"
        lead="دقيقتان: اكتب بيانات المسجد واختر اسم دخولك وكلمة مرورك، فتدخل لوحةَ معهدك مباشرةً وتبدأ بإضافة الحلقات والطلاب."
        :trail="['أنشئ معهدك' => 'signup']"
        id="signup-title"
    >
        <a href="#signup-form" class="nz-btn site-btn-glow mt-8" style="background: var(--bronze); color: var(--night)">
            إلى الاستمارة <flux:icon icon="arrow-down" variant="mini" class="size-5" />
        </a>
    </x-site.page-hero>

    <section class="py-16 sm:py-20" aria-labelledby="steps-title">
        <div class="nz-container grid items-start gap-10 lg:grid-cols-[.85fr_1.15fr] lg:gap-16">
            <div class="lg:sticky lg:top-28">
                <x-site.section-heading eyebrow="كيف تبدأ؟" id="steps-title" title="من التسجيل إلى أول تفقّد" lead="بلا انتظار ولا مكالمة: كلُّ شيءٍ بيدك، ونحن على واتساب متى احتجتنا." class="mb-6!" />
                <ul class="grid gap-3 text-muted" data-reveal>
                    @foreach (['مجانيٌّ بالكامل', 'لوحتُك جاهزةٌ فور التسجيل', 'استورد طلابك من Excel'] as $point)
                        <li class="flex items-center gap-2"><flux:icon icon="check-circle" variant="mini" class="size-5 shrink-0 text-primary" />{{ $point }}</li>
                    @endforeach
                </ul>
                <p class="mt-6 text-muted">
                    تفضّل أن نجهّز معهدك عنك؟
                    <a href="{{ route('mosque-registration.create') }}" class="font-semibold text-primary underline-offset-4 hover:underline" data-test="assisted-link">أرسل طلباً ونتواصل معك</a>.
                </p>
            </div>
            <x-site.steps :steps="config('site.steps')" />
        </div>
    </section>

    <section id="signup-form" class="nz-pattern-soft scroll-mt-20 py-16 sm:py-20" aria-labelledby="form-title">
        <div class="nz-container max-w-[820px]">
            <x-site.section-heading eyebrow="الاستمارة" id="form-title" title="بيانات المعهد وحسابك" lead="بعد الإرسال تدخل لوحةَ معهدك مباشرةً باسم الدخول وكلمة المرور اللذين تختارهما." :center="true" class="mb-8!" />

            <form method="POST" action="{{ route('signup.store') }}" class="site-card grid gap-5 p-6 sm:grid-cols-2 sm:p-8" novalidate data-live-form data-reveal @if ($errors->any()) data-scroll-on-load @endif>
                @csrf

                {{-- مصيدةُ الروبوتات: حقلٌ لا يراه إنسانٌ ولا يصله بلوحة المفاتيح. --}}
                <div class="hidden" aria-hidden="true">
                    <label for="website">اترك هذا الحقل فارغًا</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                @foreach ([
                    ['institute_name', 'اسم المعهد أو المسجد', 'مثال: معهد النور لتحفيظ القرآن', 'text', 'organization', 'sm:col-span-2'],
                    ['manager_first_name', 'اسمك الأول', 'المدير', 'text', 'given-name', ''],
                    ['manager_last_name', 'الكنية', '', 'text', 'family-name', ''],
                ] as [$field, $label, $placeholder, $type, $autocomplete, $span])
                    <div @class(['nz-field', $span, 'nz-field--error' => $errors->has($field)])>
                        <label for="{{ $field }}" class="nz-field__label">{{ $label }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" class="nz-field__input" placeholder="{{ $placeholder }}" required maxlength="150" autocomplete="{{ $autocomplete }}" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                        @error($field)<span id="{{ $field }}-error" class="nz-field__hint">{{ $message }}</span>@enderror
                    </div>
                @endforeach

                <x-site.phone-field name="phone" label="رقم الواتساب" required />

                <div @class(['nz-field', 'nz-field--error' => $errors->has('governorate')])>
                    <label for="governorate" class="nz-field__label">المحافظة</label>
                    <select id="governorate" name="governorate" class="nz-field__input" required @error('governorate') aria-invalid="true" aria-describedby="governorate-error" @enderror>
                        <option value="" disabled @selected(! old('governorate'))>اختر المحافظة</option>
                        @foreach (SyrianGovernorate::options() as $value => $label)
                            <option value="{{ $value }}" @selected(old('governorate') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('governorate')<span id="governorate-error" class="nz-field__hint">{{ $message }}</span>@enderror
                </div>

                <div @class(['nz-field', 'nz-field--error' => $errors->has('area')])>
                    <label for="area" class="nz-field__label">المنطقة</label>
                    <input id="area" name="area" type="text" value="{{ old('area') }}" class="nz-field__input" placeholder="الحيّ أو البلدة" required maxlength="150" @error('area') aria-invalid="true" aria-describedby="area-error" @enderror>
                    @error('area')<span id="area-error" class="nz-field__hint">{{ $message }}</span>@enderror
                </div>

                <div @class(['nz-field', 'nz-field--error' => $errors->has('audience')])>
                    <span id="audience-label" class="nz-field__label">الطلاب المستهدفون</span>
                    <div role="radiogroup" aria-labelledby="audience-label" @class([
                        'grid h-11 grid-cols-2 gap-1 rounded-sm border bg-raised p-1',
                        'border-line' => ! $errors->has('audience'),
                        'border-(--danger)' => $errors->has('audience'),
                    ])>
                        @foreach (RegistrationAudience::options() as $value => $label)
                            <label class="flex cursor-pointer items-center justify-center rounded-[calc(var(--radius-sm)-2px)] text-[15px] text-muted transition-colors hover:text-ink has-checked:bg-primary has-checked:font-semibold has-checked:text-on-primary has-focus-visible:outline-2 has-focus-visible:outline-offset-1 has-focus-visible:outline-(--focus) motion-reduce:transition-none">
                                <input type="radio" name="audience" value="{{ $value }}" class="sr-only" @checked(old('audience') === $value) required>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    @error('audience')<span class="nz-field__hint">{{ $message }}</span>@enderror
                </div>

                <div class="sm:col-span-2 border-t border-line pt-5">
                    <h3 class="text-[17px] font-semibold">حسابك في نزلاً</h3>
                    <p class="text-sm text-muted">بهما تدخل اللوحةَ والتطبيق. احفظهما.</p>
                </div>

                <div @class(['nz-field sm:col-span-2', 'nz-field--error' => $errors->has('username')])>
                    <label for="username" class="nz-field__label">اسم الدخول</label>
                    <input id="username" name="username" type="text" dir="ltr" value="{{ old('username') }}" class="nz-field__input" placeholder="abu.mahmoud" required minlength="4" maxlength="32" autocomplete="username" autocapitalize="none" spellcheck="false" @error('username') aria-invalid="true" aria-describedby="username-error" @enderror>
                    <span id="username-error" class="nz-field__hint">@error('username'){{ $message }}@else بالأحرف اللاتينية والأرقام، ويبدأ بحرف. @enderror</span>
                </div>

                @foreach ([['password', 'كلمة المرور'], ['password_confirmation', 'تأكيد كلمة المرور']] as [$field, $label])
                    <div @class(['nz-field', 'nz-field--error' => $errors->has($field)])>
                        <label for="{{ $field }}" class="nz-field__label">{{ $label }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="password" dir="ltr" class="nz-field__input" required minlength="8" maxlength="128" autocomplete="new-password" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                        @error($field)<span id="{{ $field }}-error" class="nz-field__hint">{{ $message }}</span>@enderror
                    </div>
                @endforeach

                <div @class(['nz-field sm:col-span-2', 'nz-field--error' => $errors->has('terms')])>
                    <label class="flex items-start gap-3 text-[15px]">
                        <input type="checkbox" name="terms" value="1" class="mt-1 size-4 accent-(--primary)" @checked(old('terms')) required>
                        <span>
                            قرأتُ <a href="{{ route('terms') }}" target="_blank" class="font-semibold text-primary underline-offset-4 hover:underline">الشروط</a>
                            و<a href="{{ route('privacy') }}" target="_blank" class="font-semibold text-primary underline-offset-4 hover:underline">سياسة الخصوصية</a>
                            وأوافق عليهما، وأتحمّل مسؤوليةَ بيانات طلاب معهدي وأوليائهم.
                        </span>
                    </label>
                    @error('terms')<span class="nz-field__hint">{{ $message }}</span>@enderror
                </div>

                @if ($turnstileSiteKey)
                    <div class="sm:col-span-2">
                        <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}" data-language="ar" data-test="turnstile"></div>
                        @error('captcha')<span class="nz-field__hint text-(--danger)">{{ $message }}</span>@enderror
                    </div>
                    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                @endif

                <div class="sm:col-span-2">
                    <button type="submit" class="nz-btn nz-btn--primary w-full sm:w-auto" data-test="submit-signup" data-submitting="جارٍ إنشاء معهدك…"><span>أنشئ معهدي</span></button>
                </div>
            </form>
        </div>
    </section>
</x-layouts::site>
