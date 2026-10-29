{{--
    «سجّل مسجدك» — زرُّ الواجهة يصل إلى هنا. استمارةٌ قصيرة بما يلزم للتواصل مع صاحب المسجد،
    تُقرأ في اللوحة («طلبات التسجيل») عند المشرف الأعلى والمبرمج. وفوقها «كيف تبدأ» (config/site.php).
    ولا حساب، وتعمل بلا JS على أبطأ جوال وتعود بأخطائها وقيمها؛ وما يضيفه site.js تحقّقٌ حيّ وحالةُ الإرسال.
--}}
@php
    use App\Enums\RegistrationAudience;
    use App\Enums\SyrianGovernorate;
@endphp

<x-layouts::site
    title="سجّل مسجدك في نزلاً لإدارة حلقات التحفيظ"
    description="اطلب تسجيل مسجدك أو معهدك في نزلاً لإدارة حلقات تحفيظ القرآن: الحضور والتسميع والتقارير. أربع خطوات من الطلب إلى أول تفقّد."
    :breadcrumbs="['سجّل مسجدك' => 'mosque-registration.create']"
>
    <x-site.page-hero
        eyebrow="سجّل مسجدك"
        title="اطلب تسجيل مسجدك في نزلاً"
        lead="املأ الاستمارة في دقيقة، ونتواصل معك على واتساب لنعرّفك بالنظام ونجهّز حلقاتك وحسابات أساتذتك وطلابك."
        :trail="['سجّل مسجدك' => 'mosque-registration.create']"
        id="register-title"
    >
        <a href="#registration-form" class="nz-btn site-btn-glow mt-8" style="background: var(--bronze); color: var(--night)">
            إلى الاستمارة <flux:icon icon="arrow-down" variant="mini" class="size-5" />
        </a>
    </x-site.page-hero>

    <section class="py-16 sm:py-20" aria-labelledby="steps-title">
        <div class="nz-container grid items-start gap-10 lg:grid-cols-[.85fr_1.15fr] lg:gap-16">
            <div class="lg:sticky lg:top-28">
                <x-site.section-heading eyebrow="كيف تبدأ؟" id="steps-title" title="من الطلب إلى أول تفقّد" lead="نرافقك في كل خطوة، ولا تحتاج إلى خبرةٍ تقنية." class="mb-6!" />
                <ul class="grid gap-3 text-muted" data-reveal>
                    @foreach (['عرضٌ تجريبيّ للنظام قبل البدء', 'نستورد بياناتك الحالية من Excel', 'دعمٌ مباشر على واتساب'] as $point)
                        <li class="flex items-center gap-2"><flux:icon icon="check-circle" variant="mini" class="size-5 shrink-0 text-primary" />{{ $point }}</li>
                    @endforeach
                </ul>
            </div>
            <x-site.steps :steps="config('site.steps')" />
        </div>
    </section>

    <section id="registration-form" class="nz-pattern-soft scroll-mt-20 py-16 sm:py-20" aria-labelledby="form-title">
        <div class="nz-container max-w-[820px]">
            <x-site.section-heading eyebrow="الاستمارة" id="form-title" title="بيانات المسجد" lead="املأ البيانات التالية، ونتواصل معك على واتساب لنعرّفك بالنظام ونجهّز حلقاتك." :center="true" class="mb-8!" />

            @if (session('registered'))
                <div class="site-success site-card p-6" role="status" data-test="registration-received" data-scroll-on-load>
                    <div class="flex items-start gap-3">
                        <span class="site-success__icon"><flux:icon icon="check-circle" class="size-8 shrink-0 text-primary" /></span>
                        <div>
                            <h2 class="mb-1 text-[19px] font-semibold leading-[1.6]">وصل طلبك، جزاكم الله خيرًا</h2>
                            <p class="text-muted">سنتواصل معك على رقم الواتساب الذي أرسلته في أقرب وقت.</p>
                        </div>
                    </div>
                    <a href="{{ route('home') }}" class="nz-btn nz-btn--secondary nz-btn--sm mt-5">العودة إلى الرئيسية</a>
                </div>
            @else
                <form method="POST" action="{{ route('mosque-registration.store') }}" class="site-card grid gap-5 p-6 sm:grid-cols-2 sm:p-8" novalidate data-live-form data-reveal @if ($errors->any()) data-scroll-on-load @endif>
                    @csrf

                    {{-- مصيدةُ الروبوتات: حقلٌ لا يراه إنسانٌ ولا يصله بلوحة المفاتيح. --}}
                    <div class="hidden" aria-hidden="true">
                        <label for="website">اترك هذا الحقل فارغًا</label>
                        <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                    </div>

                    @foreach ([
                        ['mosque_name', 'اسم المسجد', 'مثال: مسجد النور', 'text', null],
                        ['manager_name', 'اسم المدير', 'الاسم الثلاثي', 'text', 'name'],
                    ] as [$field, $label, $placeholder, $type, $autocomplete])
                        <div @class(['nz-field', 'nz-field--error' => $errors->has($field)])>
                            <label for="{{ $field }}" class="nz-field__label">{{ $label }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" class="nz-field__input" placeholder="{{ $placeholder }}" required maxlength="150" @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                            @error($field)<span id="{{ $field }}-error" class="nz-field__hint">{{ $message }}</span>@enderror
                        </div>
                    @endforeach

                    <div @class(['nz-field', 'nz-field--error' => $errors->has('whatsapp')])>
                        <label for="whatsapp" class="nz-field__label">رقم التواصل (واتساب)</label>
                        <input id="whatsapp" name="whatsapp" type="tel" inputmode="tel" dir="ltr" value="{{ old('whatsapp') }}" class="nz-field__input text-end" placeholder="09xxxxxxxx" required maxlength="32" autocomplete="tel" @error('whatsapp') aria-invalid="true" aria-describedby="whatsapp-error" @enderror>
                        @error('whatsapp')<span id="whatsapp-error" class="nz-field__hint">{{ $message }}</span>@enderror
                    </div>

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

                    {{-- خيارٌ من اثنين بشكل الحقول حولَه: إطارٌ واحد بارتفاعها، نصفاه متساويان، والمختارُ ممتلئ. --}}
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

                    <div @class(['nz-field sm:col-span-2', 'nz-field--error' => $errors->has('notes')])>
                        <label for="notes" class="nz-field__label">ملاحظات عامة <span class="font-normal text-muted">(اختياري)</span></label>
                        <textarea id="notes" name="notes" rows="4" maxlength="2000" class="nz-field__input h-auto! py-2" placeholder="عدد الحلقات والطلاب تقريبًا، أو أي شيء تحبّ أن نعرفه">{{ old('notes') }}</textarea>
                        @error('notes')<span class="nz-field__hint">{{ $message }}</span>@enderror
                    </div>

                    <div class="sm:col-span-2">
                        <button type="submit" class="nz-btn nz-btn--primary w-full sm:w-auto" data-test="submit-registration" data-submitting="جارٍ الإرسال…"><span>أرسل الطلب</span></button>
                    </div>
                </form>
            @endif
        </div>
    </section>
</x-layouts::site>
