@props([
    'title' => null,
    'description' => null,
    'image' => null,
    'type' => 'website',
    'pageType' => 'WebPage',
    'breadcrumbs' => [],
    'schema' => [],
])

{{--
    هيكلُ صفحات الموقع العام كلِّها — الرئيسيةُ و«حول التطبيق» و«تواصل معنا» و«سجّل مسجدك» و«حول المطوِّر»
    والوثائقُ القانونية. الشريطُ العلوي صفحاتٌ لا أقسام (config/site.php)، وعلى الجوال قائمةٌ جانبية.

    ولمحرّكات البحث: وصفٌ ورابطٌ قانوني وبطاقةُ مشاركة (Open Graph) وبياناتٌ منظّمة (App\Support\PublicSite).
    ولا Livewire ولا Flux JS هنا: الصفحاتُ ثابتة، وحيويّتُها من resources/js/site.js وحده.
--}}
@php
    use App\Support\PublicSite;

    $fullTitle = filled($title) ? $title.' · '.config('app.name', 'نزلاً') : config('app.name', 'نزلاً').' · '.config('site.tagline');
    $canonical = PublicSite::canonical();
    $shareImage = PublicSite::absolute($image ?? config('site.og_image'));
    $graph = PublicSite::graph($fullTitle, $description, $pageType, $breadcrumbs, $schema);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        @include('partials.head', ['title' => $title, 'indexable' => true])
        @if ($description)
            <meta name="description" content="{{ $description }}">
        @endif
        <link rel="canonical" href="{{ $canonical }}">

        <meta property="og:type" content="{{ $type }}">
        <meta property="og:locale" content="ar_SY">
        <meta property="og:site_name" content="{{ config('site.name') }}">
        <meta property="og:title" content="{{ $fullTitle }}">
        @if ($description)
            <meta property="og:description" content="{{ $description }}">
        @endif
        <meta property="og:url" content="{{ $canonical }}">
        <meta property="og:image" content="{{ $shareImage }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="نزلاً · {{ config('site.tagline') }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $fullTitle }}">
        @if ($description)
            <meta name="twitter:description" content="{{ $description }}">
        @endif
        <meta name="twitter:image" content="{{ $shareImage }}">

        <script type="application/ld+json">{!! json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>

        {{-- site-js قبل أول رسم: ما سيظهر بحركةٍ يُخفى من البداية فلا يومض. وإن لم يعمل site.js أظهرته مهلةُ الأمان في site.css. --}}
        <script>document.documentElement.classList.add('site-js')</script>
        @vite('resources/js/site.js')
    </head>
    <body class="bg-surface text-ink antialiased">
        <a href="#main-content" class="sr-only z-50 rounded-sm bg-primary px-4 py-2 text-on-primary focus:not-sr-only focus:fixed focus:start-4 focus:top-4">
            تخطَّ إلى المحتوى
        </a>

        <header class="site-header sticky top-0 z-30 border-b border-line bg-raised" data-site-header>
            <div class="site-header__bar nz-container flex items-center gap-4">
                <a href="{{ route('home') }}" class="shrink-0 rounded-sm" aria-label="نزلاً · الصفحة الرئيسية">
                    <img class="site-header__logo nz-only-light w-auto" src="/brand/logos/nuzuln-lockup-horizontal-night.svg" alt="نزلاً · نظام إدارة الحلقات في المساجد والمعاهد" width="82" height="44">
                    <img class="site-header__logo nz-only-dark w-auto" src="/brand/logos/nuzuln-lockup-horizontal-bronze.svg" alt="نزلاً · نظام إدارة الحلقات في المساجد والمعاهد" width="82" height="44">
                </a>

                <nav aria-label="صفحات الموقع" class="ms-auto hidden items-center gap-1 lg:flex" data-test="site-nav">
                    @foreach (config('site.nav') as $route => $label)
                        <a href="{{ route($route) }}" @class(['site-nav__link', 'is-current' => request()->routeIs($route)]) @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>

                {{-- الغلافُ يُخفى لا الزرّ: nz-btn من nuzul-kit خارج طبقات Tailwind فلا يغلبه `hidden`. --}}
                <div class="ms-auto hidden sm:block lg:ms-0">
                    <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="nz-btn nz-btn--primary nz-btn--sm">
                        {{ auth()->check() ? 'حسابي' : 'تسجيل الدخول' }}
                    </a>
                </div>

                <button type="button" class="site-menu-button ms-auto sm:ms-0 lg:hidden" aria-controls="site-menu" aria-expanded="false" data-menu-open>
                    <flux:icon icon="bars-3" class="size-6" />
                    <span class="sr-only">القائمة</span>
                </button>
            </div>
        </header>

        {{-- قائمةُ الجوال: <dialog> يحبس التركيز ويُغلق بـ Esc وحده؛ ومن غير JS فالتذييلُ يحمل الروابطَ نفسها. --}}
        <dialog id="site-menu" class="site-drawer" aria-label="صفحات الموقع" data-menu>
            <div class="flex items-center justify-between gap-4 border-b border-line p-4">
                <img class="nz-only-light h-10 w-auto" src="/brand/logos/nuzuln-lockup-horizontal-night.svg" alt="" width="75" height="40">
                <img class="nz-only-dark h-10 w-auto" src="/brand/logos/nuzuln-lockup-horizontal-bronze.svg" alt="" width="75" height="40">
                <button type="button" class="site-menu-button" data-menu-close>
                    <flux:icon icon="x-mark" class="size-6" />
                    <span class="sr-only">إغلاق القائمة</span>
                </button>
            </div>
            <nav aria-label="صفحات الموقع" class="grid gap-1 p-4">
                @foreach (config('site.nav') as $route => $label)
                    <a href="{{ route($route) }}" @class(['site-drawer__link', 'is-current' => request()->routeIs($route)]) style="--i: {{ $loop->index }}" @if (request()->routeIs($route)) aria-current="page" @endif>
                        {{ $label }}
                        <flux:icon icon="chevron-left" variant="mini" class="size-5 opacity-50" />
                    </a>
                @endforeach
            </nav>
            <div class="mt-auto border-t border-line p-4">
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="nz-btn nz-btn--primary w-full">
                    {{ auth()->check() ? 'حسابي' : 'تسجيل الدخول' }}
                </a>
            </div>
        </dialog>

        <main id="main-content" tabindex="-1">
            {{ $slot }}
        </main>

        <x-site-footer />

        <a href="#main-content" class="site-top" data-back-to-top aria-label="العودة إلى أعلى الصفحة">
            <flux:icon icon="arrow-up" class="size-5" />
        </a>
        <div class="site-toast" role="status" aria-live="polite" data-toast></div>
    </body>
</html>
