{{-- حول المطوِّر: الشركةُ المالكة وخدماتُها وطرقُ التواصل معها — من config/developer.php. --}}
@php
    $serviceIcons = ['globe-alt', 'device-phone-mobile', 'sparkles', 'squares-2x2', 'megaphone', 'play'];
@endphp

<x-layouts::site
    title="حول المطوِّر: Time of Code"
    description="Time of Code شركةٌ سوريةٌ في دمشق تطوّر المواقع وتطبيقات الهاتف وتبني الهويّات البصرية، وهي مطوِّرةُ نظام نزلاً لإدارة حلقات التحفيظ ومالكتُه."
    page-type="AboutPage"
    :breadcrumbs="['حول المطوِّر' => 'developer']"
>
    <x-site.page-hero
        eyebrow="حول المطوِّر"
        :title="config('developer.arabic_name')"
        :lead="config('developer.about')"
        :trail="['حول المطوِّر' => 'developer']"
        id="developer-title"
    >
        <p class="mt-3 text-[#C9D6CF]" dir="ltr" style="text-align: right">{{ config('developer.name') }} · {{ config('developer.tagline') }}</p>
        <p class="mt-6 font-semibold text-bronze">نزلاً من تطوير <span dir="ltr">{{ config('developer.name') }}</span> وملكيّتها.</p>

        <x-slot:aside>
            <div class="site-mark site-mark--light grid place-items-center rounded-xl bg-star p-8">
                <img src="{{ config('developer.logo') }}" alt="{{ config('developer.name') }}" class="w-[min(260px,80%)]" width="435" height="338" fetchpriority="high">
            </div>
        </x-slot:aside>
    </x-site.page-hero>

    <section class="py-16 sm:py-20" aria-labelledby="services-title">
        <div class="nz-container">
            <x-site.section-heading eyebrow="ما نقدّمه" id="services-title" title="خدماتنا" lead="من الفكرة إلى المنتج المنشور: نصمّم ونطوّر ونبني الهويّة، ونرافق عملاءنا بعد الإطلاق." :center="true" />
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (config('developer.services') as $service)
                    <li class="site-card flex items-center gap-4 p-5" data-reveal style="--reveal-delay: {{ $loop->index * 70 }}ms">
                        <span class="site-icon shrink-0" aria-hidden="true"><flux:icon :icon="$serviceIcons[$loop->index] ?? 'sparkles'" class="size-6" /></span>
                        <span class="font-medium">{{ $service }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="nz-pattern-soft py-16 sm:py-20" aria-labelledby="contact-title">
        <div class="nz-container">
            <x-site.section-heading eyebrow="تواصل مع المطوِّر" id="contact-title" title="تواصل معنا" :center="true" />
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="developer-contacts">
                @foreach (config('developer.contacts') as $contact)
                    <li class="site-card site-channel" data-reveal style="--reveal-delay: {{ ($loop->index % 3) * 70 }}ms">
                        <a href="{{ $contact['url'] }}" @if (str_starts_with($contact['url'], 'https://')) target="_blank" rel="noopener" @endif class="flex min-w-0 flex-1 items-center gap-3 p-5">
                            <span class="site-icon shrink-0" aria-hidden="true"><flux:icon :icon="$contact['icon']" class="size-6" /></span>
                            <span class="min-w-0">
                                <span class="block font-semibold">{{ $contact['label'] }}</span>
                                <span class="block truncate text-muted" dir="ltr" style="text-align: right">{{ $contact['value'] }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
                <li class="site-card flex items-center gap-3 p-5" data-reveal>
                    <span class="site-icon shrink-0" aria-hidden="true"><flux:icon icon="map-pin" class="size-6" /></span>
                    <span>
                        <span class="block font-semibold">العنوان</span>
                        <span class="block text-muted">{{ config('developer.address') }}</span>
                    </span>
                </li>
            </ul>
        </div>
    </section>

    <section class="py-16 sm:py-20" aria-labelledby="product-title">
        <div class="nz-container flex flex-wrap items-center justify-between gap-6 site-card p-6 sm:p-8" data-reveal>
            <div class="flex items-center gap-5">
                <img src="/brand/logos/nuzuln-mark.svg" alt="شعار نزلاً" class="h-16 w-auto" width="45" height="64" loading="lazy">
                <div>
                    <h2 id="product-title" class="text-[19px] font-semibold">نزلاً، من أعمالنا</h2>
                    <p class="text-muted">نظامٌ لإدارة حلقات تحفيظ القرآن الكريم في المساجد والمعاهد.</p>
                </div>
            </div>
            <a href="{{ route('about') }}" class="nz-btn nz-btn--primary">حول التطبيق</a>
        </div>
    </section>
</x-layouts::site>
