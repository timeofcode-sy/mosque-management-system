{{--
    «تواصل معنا»: استمارةٌ تصل إلى «رسائل التواصل» في اللوحة (ContactController)، وبجانبها القنواتُ المباشرة
    — واتساب برسالةٍ جاهزة، وتيليغرام، والهاتف والبريد مع زرّ نسخ — ثم الأسئلةُ الشائعة كلُّها (#faq).
    والاستمارةُ تعمل بلا JS؛ وما يضيفه site.js تحقّقٌ حيّ وعدّادُ أحرف وحالةُ «جارٍ الإرسال».
--}}
@php
    use App\Enums\ContactSubject;
    use App\Support\PublicSite;

    $faqs = config('faq');
    $contacts = collect(config('developer.contacts'))->keyBy('label');
    $whatsappText = rawurlencode('السلام عليكم، أودّ الاستفسار عن نظام نزلاً لإدارة الحلقات.');

    $channels = [
        ['label' => 'واتساب', 'hint' => 'الأسرع ردّاً', 'value' => $contacts['واتساب']['value'], 'url' => $contacts['واتساب']['url'].'?text='.$whatsappText, 'icon' => 'chat-bubble-left-right', 'copy' => null],
        ['label' => 'الهاتف', 'hint' => 'اتصالٌ مباشر', 'value' => $contacts['الهاتف']['value'], 'url' => $contacts['الهاتف']['url'], 'icon' => 'phone', 'copy' => $contacts['الهاتف']['value']],
        ['label' => 'البريد', 'hint' => 'للمراسلات الرسمية', 'value' => $contacts['البريد']['value'], 'url' => $contacts['البريد']['url'].'?subject='.rawurlencode('استفسار عن نزلاً'), 'icon' => 'envelope', 'copy' => $contacts['البريد']['value']],
        ['label' => 'تيليغرام', 'hint' => 'راسلنا على تيليغرام', 'value' => $contacts['تيليغرام']['value'], 'url' => $contacts['تيليغرام']['url'], 'icon' => 'paper-airplane', 'copy' => null],
    ];
@endphp

<x-layouts::site
    title="تواصل معنا: استفسارات ودعم وعرض تجريبي"
    description="تواصل مع فريق نزلاً بواتساب أو الهاتف أو البريد، أو أرسل رسالتك من الاستمارة، واقرأ أجوبة الأسئلة الشائعة عن نظام إدارة الحلقات."
    page-type="ContactPage"
    :breadcrumbs="['تواصل معنا' => 'contact']"
    :schema="[PublicSite::faqPage($faqs)]"
>
    <x-site.page-hero
        eyebrow="تواصل معنا"
        title="يسعدنا أن نسمع منك"
        lead="سؤالٌ عن النظام، أو طلبُ عرضٍ تجريبي، أو مساعدةٌ في معهدك: اكتب لنا من الاستمارة أو من أيّ قناةٍ تفضّلها، ونردّ عليك في أقرب وقت."
        :trail="['تواصل معنا' => 'contact']"
    >
        <x-slot:aside>
            <div class="site-mark">
                <img src="/brand/logos/nuzuln-mark.svg" alt="شعار نزلاً" class="w-[min(200px,60%)]" width="200" height="285" fetchpriority="high">
            </div>
        </x-slot:aside>
    </x-site.page-hero>

    <section class="py-16 sm:py-20" aria-labelledby="form-title">
        <div class="nz-container grid items-start gap-10 lg:grid-cols-[1.25fr_.75fr]">
            <div class="site-card p-6 sm:p-8" data-reveal>
                <h2 id="form-title" class="font-display text-[26px] leading-[1.4] font-bold">أرسل رسالتك</h2>
                <p class="mt-2 mb-6 text-muted">اكتب رقم هاتفك أو بريدك لنردّ عليك، ويكفي أحدهما.</p>

                @if (session('sent'))
                    <div class="site-success rounded-xl border border-line bg-surface p-6" role="status" data-test="contact-sent" data-scroll-on-load>
                        <div class="flex items-start gap-3">
                            <span class="site-success__icon"><flux:icon icon="check-circle" class="size-8 text-primary" /></span>
                            <div>
                                <h3 class="mb-1 text-[19px] font-semibold leading-[1.6]">وصلت رسالتك، شكراً لك</h3>
                                <p class="text-muted">سنقرؤها ونردّ عليك في أقرب وقت. وللأمور العاجلة راسلنا على واتساب.</p>
                            </div>
                        </div>
                        <div class="mt-5 flex flex-wrap gap-3">
                            <a href="{{ route('home') }}" class="nz-btn nz-btn--secondary nz-btn--sm">العودة إلى الرئيسية</a>
                            <a href="{{ route('contact') }}" class="nz-btn nz-btn--quiet nz-btn--sm">رسالةٌ أخرى</a>
                        </div>
                    </div>
                @else
                    <form method="POST" action="{{ route('contact.store') }}" class="grid gap-5 sm:grid-cols-2" novalidate data-live-form @if ($errors->any()) data-scroll-on-load @endif>
                        @csrf

                        {{-- مصيدةُ الروبوتات: حقلٌ لا يراه إنسانٌ ولا يصله بلوحة المفاتيح. --}}
                        <div class="hidden" aria-hidden="true">
                            <label for="website">اترك هذا الحقل فارغاً</label>
                            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                        </div>

                        <div @class(['nz-field sm:col-span-2', 'nz-field--error' => $errors->has('name')])>
                            <label for="name" class="nz-field__label">الاسم</label>
                            <input id="name" name="name" type="text" value="{{ old('name') }}" class="nz-field__input" placeholder="اسمك الكريم" required maxlength="150" autocomplete="name" data-error="اكتب اسمك." @error('name') aria-invalid="true" @enderror aria-describedby="name-error">
                            <span id="name-error" class="nz-field__hint" data-field-error>@error('name'){{ $message }}@enderror</span>
                        </div>

                        <div @class(['nz-field', 'nz-field--error' => $errors->has('phone')])>
                            <label for="phone" class="nz-field__label">رقم الهاتف أو واتساب</label>
                            <input id="phone" name="phone" type="tel" inputmode="tel" dir="ltr" value="{{ old('phone') }}" class="nz-field__input text-end" placeholder="09xxxxxxxx" maxlength="32" pattern="\+?[0-9\s\-()]{7,}" autocomplete="tel" data-error="اكتب رقماً صحيحاً، مثل 0933123456." @error('phone') aria-invalid="true" @enderror aria-describedby="phone-error">
                            <span id="phone-error" class="nz-field__hint" data-field-error>@error('phone'){{ $message }}@enderror</span>
                        </div>

                        <div @class(['nz-field', 'nz-field--error' => $errors->has('email')])>
                            <label for="email" class="nz-field__label">البريد الإلكتروني</label>
                            <input id="email" name="email" type="email" dir="ltr" value="{{ old('email') }}" class="nz-field__input text-end" placeholder="name@example.com" maxlength="150" autocomplete="email" data-error="اكتب بريداً صحيحاً." @error('email') aria-invalid="true" @enderror aria-describedby="email-error">
                            <span id="email-error" class="nz-field__hint" data-field-error>@error('email'){{ $message }}@enderror</span>
                        </div>

                        <div @class(['nz-field sm:col-span-2', 'nz-field--error' => $errors->has('subject')])>
                            <label for="subject" class="nz-field__label">الموضوع</label>
                            <select id="subject" name="subject" class="nz-field__input" required data-error="اختر موضوع الرسالة." @error('subject') aria-invalid="true" @enderror aria-describedby="subject-error">
                                <option value="" disabled @selected(! old('subject'))>اختر الموضوع</option>
                                @foreach (ContactSubject::options() as $value => $label)
                                    <option value="{{ $value }}" @selected(old('subject') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <span id="subject-error" class="nz-field__hint" data-field-error>@error('subject'){{ $message }}@enderror</span>
                        </div>

                        <div @class(['nz-field sm:col-span-2', 'nz-field--error' => $errors->has('message')])>
                            <div class="flex items-baseline justify-between gap-3">
                                <label for="message" class="nz-field__label">الرسالة</label>
                                <span class="latin-numerals text-xs text-muted" data-char-count="message" aria-hidden="true"></span>
                            </div>
                            <textarea id="message" name="message" rows="5" minlength="10" maxlength="3000" required class="nz-field__input h-auto! py-2" placeholder="كيف نستطيع مساعدتك؟" data-error="اكتب رسالتك (عشرة أحرف على الأقل)." @error('message') aria-invalid="true" @enderror aria-describedby="message-error">{{ old('message') }}</textarea>
                            <span id="message-error" class="nz-field__hint" data-field-error>@error('message'){{ $message }}@enderror</span>
                        </div>

                        <div class="flex flex-wrap items-center gap-4 sm:col-span-2">
                            <button type="submit" class="nz-btn nz-btn--primary w-full sm:w-auto" data-test="submit-contact" data-submitting="جارٍ الإرسال…">
                                <flux:icon icon="paper-airplane" variant="mini" class="size-5 -scale-x-100" />
                                <span>أرسل الرسالة</span>
                            </button>
                            <span class="text-sm text-muted">نستعمل بياناتك للردّ عليك فقط.</span>
                        </div>
                    </form>
                @endif
            </div>

            <aside aria-labelledby="channels-title" class="grid gap-4">
                <h2 id="channels-title" class="font-display text-[22px] font-bold" data-reveal>أو تواصل مباشرةً</h2>
                <ul class="grid gap-3" data-test="contact-channels">
                    @foreach ($channels as $channel)
                        <li class="site-card site-channel" data-reveal style="--reveal-delay: {{ $loop->index * 80 }}ms">
                            <a href="{{ $channel['url'] }}" @if (str_starts_with($channel['url'], 'https://')) target="_blank" rel="noopener" @endif class="flex min-w-0 flex-1 items-center gap-3 p-4">
                                <span class="site-icon shrink-0" aria-hidden="true"><flux:icon :icon="$channel['icon']" class="size-6" /></span>
                                <span class="min-w-0">
                                    <span class="block font-semibold">{{ $channel['label'] }} <span class="text-xs font-normal text-muted">· {{ $channel['hint'] }}</span></span>
                                    <span class="block truncate text-muted" dir="ltr" style="text-align: right">{{ $channel['value'] }}</span>
                                </span>
                            </a>
                            @if ($channel['copy'])
                                <button type="button" class="site-copy" data-copy="{{ $channel['copy'] }}" aria-label="نسخ {{ $channel['label'] }}">
                                    <flux:icon icon="document-duplicate" variant="mini" class="size-5" />
                                </button>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <div class="site-card flex items-start gap-3 p-4" data-reveal>
                    <span class="site-icon shrink-0" aria-hidden="true"><flux:icon icon="map-pin" class="size-6" /></span>
                    <div>
                        <div class="font-semibold">العنوان</div>
                        <div class="text-muted">{{ config('developer.address') }}</div>
                    </div>
                </div>

                <div class="site-card bg-bronze-soft! p-5" data-reveal>
                    <div class="font-semibold">تريد تسجيل مسجدك؟</div>
                    <p class="mt-1 text-muted">للتسجيل استمارةٌ خاصّة أسرع، نتواصل بعدها معك لنجهّز معهدك.</p>
                    <a href="{{ route('mosque-registration.create') }}" class="site-link mt-3 inline-flex items-center gap-1">إلى استمارة التسجيل <flux:icon icon="arrow-left" variant="micro" class="size-4" /></a>
                </div>
            </aside>
        </div>
    </section>

    <section id="faq" class="nz-pattern-soft scroll-mt-20 py-16 sm:py-20" aria-labelledby="faq-title">
        <div class="nz-container max-w-[880px]">
            <x-site.section-heading eyebrow="الأسئلة الشائعة" id="faq-title" title="لعلّ جوابك هنا" lead="أكثر ما يسألنا عنه أصحاب المساجد والمعاهد وأولياء الأمور." :center="true" />
            <x-site.faq :items="$faqs" />
        </div>
    </section>
</x-layouts::site>
