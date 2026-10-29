{{--
    تذييلُ الموقع العام: نبذةٌ وأعمدةُ الروابط (صفحاتُ الموقع من config/site.php، والوثائقُ القانونية، والتواصل)،
    ثم الحقوق. بياناتُ التواصل العامة من config/nuzuln.php (لا تُعرض ما لم تُضبط)، وقنواتُ المطوِّر من
    config/developer.php. والأرقامُ لاتينية.
--}}
@php
    $contacts = collect(config('developer.contacts'))->keyBy('label');
@endphp

<footer id="contact" class="site-footer nz-pattern-night text-[#C9D6CF]" data-test="site-footer">
    <div class="nz-container grid gap-10 py-14 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1.2fr]">
        <div>
            <a href="{{ route('home') }}" class="inline-block rounded-sm" aria-label="شعار نزلاً">
                <img src="/brand/logos/nuzuln-lockup-horizontal-on-night.svg" alt="نزلاً" class="h-12 w-auto" width="90" height="48" loading="lazy">
            </a>
            <p class="mt-4 max-w-[30em] leading-[1.9]">
                نظامٌ لإدارة حلقات تحفيظ القرآن الكريم في المساجد والمعاهد: الحضورُ والتسميعُ والنقاطُ والتقارير، على الهاتف والحاسوب، حتى دون اتصال.
            </p>
            <a href="{{ route('mosque-registration.create') }}" class="nz-btn nz-btn--sm mt-5" style="background: var(--bronze); color: var(--night)">انضمّ إلى نزلاً</a>
        </div>

        <nav aria-label="صفحات الموقع">
            <h2 class="mb-4 text-sm font-semibold text-bronze">الموقع</h2>
            <ul class="grid gap-2.5">
                @foreach (config('site.footer') as $route => $label)
                    <li><a href="{{ route($route) }}" class="site-footer__link">{{ $label }}</a></li>
                @endforeach
                <li><a href="{{ route('about') }}#features" class="site-footer__link">مزايا النظام</a></li>
                <li><a href="{{ route('contact') }}#faq" class="site-footer__link">الأسئلة الشائعة</a></li>
            </ul>
        </nav>

        <nav aria-label="الوثائق">
            <h2 class="mb-4 text-sm font-semibold text-bronze">الوثائق</h2>
            <ul class="grid gap-2.5">
                <li><a href="{{ route('privacy') }}" class="site-footer__link">سياسة الخصوصية</a></li>
                <li><a href="{{ route('terms') }}" class="site-footer__link">الشروط والأحكام</a></li>
                <li><a href="{{ route('account-deletion') }}" class="site-footer__link">طلب حذف الحساب</a></li>
                <li><a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="site-footer__link">{{ auth()->check() ? 'لوحة التحكم' : 'الدخول إلى اللوحة' }}</a></li>
            </ul>
        </nav>

        <div>
            <h2 class="mb-4 text-sm font-semibold text-bronze">تواصل معنا</h2>
            <address class="grid gap-2.5 not-italic">
                <span class="flex items-center gap-2"><flux:icon icon="map-pin" variant="mini" class="size-4 shrink-0 text-bronze" />{{ config('nuzuln.place') }}</span>
                @if (config('nuzuln.phone'))
                    <a href="tel:{{ preg_replace('/\s+/', '', config('nuzuln.phone')) }}" dir="ltr" class="site-footer__link justify-end">{{ config('nuzuln.phone') }}</a>
                @endif
                @if (config('nuzuln.email'))
                    <a href="mailto:{{ config('nuzuln.email') }}" dir="ltr" class="site-footer__link justify-end">{{ config('nuzuln.email') }}</a>
                @endif
                @foreach (['واتساب', 'البريد', 'تيليغرام'] as $label)
                    @isset($contacts[$label])
                        <a href="{{ $contacts[$label]['url'] }}" @if (str_starts_with($contacts[$label]['url'], 'https://')) target="_blank" rel="noopener" @endif class="site-footer__link">
                            <flux:icon :icon="$contacts[$label]['icon']" variant="mini" class="size-4 shrink-0 text-bronze" />
                            <span>{{ $label }}: <span dir="ltr">{{ $contacts[$label]['value'] }}</span></span>
                        </a>
                    @endisset
                @endforeach
            </address>
        </div>
    </div>

    <div class="border-t border-night-line">
        <div class="nz-container flex flex-wrap items-center justify-between gap-3 py-5 text-sm">
            <span>© <span dir="ltr">{{ now()->year }}</span> نزلاً · جميع الحقوق محفوظة</span>
            <span>تطوير <a href="{{ route('developer') }}" class="site-footer__link inline" dir="ltr">{{ config('developer.name') }}</a></span>
        </div>
    </div>
</footer>
