@props(['eyebrow' => null, 'title', 'lead' => null, 'trail' => [], 'id' => 'page-title'])

{{--
    رأسُ الصفحات الفرعية: أرضيةُ night بالنقش المتحرّك ومسارُ الصفحة، ثم العنوانُ (h1 الوحيد في الصفحة)
    وتمهيدُه، وفي الجانب ما تضعه الصفحة في `aside` (أو العلامةُ إن لم تضع شيئاً).
--}}
<section class="site-hero nz-pattern-night pt-6 pb-14 text-star sm:pb-20" aria-labelledby="{{ $id }}">
    <div class="nz-container">
        @if ($trail !== [])
            <x-site.breadcrumbs :trail="$trail" :on-night="true" class="mb-8" />
        @endif

        <div class="grid items-center gap-10 lg:grid-cols-[1.25fr_.75fr]">
            <div data-reveal>
                @if ($eyebrow)
                    <span class="nz-tag" style="background: var(--night-line); color: var(--bronze)">{{ $eyebrow }}</span>
                @endif
                <h1 id="{{ $id }}" class="font-display my-4 text-balance text-[34px] leading-[1.3] font-bold sm:text-[46px]">{{ $title }}</h1>
                @if ($lead)
                    <p class="max-w-[38em] text-[17px] leading-[1.95] text-[#D9E2DD] sm:text-[18px]">{{ $lead }}</p>
                @endif
                {{ $slot }}
            </div>

            <div class="hidden place-items-center lg:grid" data-reveal style="--reveal-delay: 150ms">
                @isset($aside)
                    {{ $aside }}
                @else
                    <div class="site-mark">
                        <img src="/brand/logos/nuzuln-mark.svg" alt="شعار نزلاً" class="w-[min(220px,60%)]" width="220" height="313" fetchpriority="high">
                    </div>
                @endisset
            </div>
        </div>
    </div>
</section>
