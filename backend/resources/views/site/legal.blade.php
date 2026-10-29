{{--
    «سياسة الخصوصية» أو «الشروط والأحكام» — من config/legal.php، نسخةِ ما في التطبيقات. أقسامٌ مرقّمة
    كما في شاشة التطبيق، ثم «التواصل معنا» من config/developer.php، ثم تاريخُ آخر تحديث.
--}}
@php
    $document = config("legal.$key");
    $developer = config('developer.name');
    $text = fn (string $line) => str_replace(':developer', $developer, $line);
    $contacts = collect(config('developer.contacts'))->keyBy('label');
@endphp

<x-layouts::site :title="$document['title']" :description="$document['description']" :breadcrumbs="[$document['title'] => $key]">
    <article class="pt-6 pb-12 sm:pb-16" aria-labelledby="legal-title" data-test="legal-document">
        <div class="nz-container max-w-[760px]">
            <x-site.breadcrumbs :trail="[$document['title'] => $key]" class="mb-8" />
            <div class="text-[13px] font-semibold text-bronze-ink">نزلاً</div>
            <h1 id="legal-title" class="font-display mt-2 mb-6 text-[34px] leading-[1.3] font-bold sm:text-[40px]">{{ $document['title'] }}</h1>
            <p class="text-[17px] leading-[1.9]">{{ $text($document['intro']) }}</p>

            @foreach ($document['sections'] as $section)
                <section class="mt-8">
                    <h2 class="mb-3 text-[20px] leading-[1.5] font-semibold"><span dir="ltr">{{ $loop->iteration }}.</span> {{ $section['heading'] }}</h2>

                    @if (! empty($section['points']))
                        <ul class="space-y-2">
                            @foreach ($section['points'] as $point)
                                <li class="flex items-start gap-3 leading-[1.9]">
                                    <span class="mt-[0.75em] size-1.5 shrink-0 bg-bronze-ink" aria-hidden="true"></span>
                                    <span>{{ $text($point) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @foreach ($section['paragraphs'] ?? [] as $paragraph)
                        <p class="mt-2 leading-[1.9]">{{ $text($paragraph) }}</p>
                    @endforeach
                </section>
            @endforeach

            <section class="mt-8">
                <h2 class="mb-3 text-[20px] leading-[1.5] font-semibold"><span dir="ltr">{{ count($document['sections']) + 1 }}.</span> التواصل معنا</h2>
                <p class="leading-[1.9]"><a href="{{ route('developer') }}" class="rounded-sm hover:underline" dir="ltr">{{ $developer }}</a> — {{ config('developer.address') }}.</p>
                <p class="mt-2 leading-[1.9]">
                    البريد: <a href="{{ $contacts['البريد']['url'] }}" class="rounded-sm hover:underline" dir="ltr">{{ $contacts['البريد']['value'] }}</a>
                    · الهاتف وواتساب: <a href="{{ $contacts['واتساب']['url'] }}" class="rounded-sm hover:underline" dir="ltr">{{ $contacts['الهاتف']['value'] }}</a>
                </p>
            </section>

            <p class="mt-10 border-t border-line pt-4 text-sm text-muted">{{ config('legal.updated') }}</p>
        </div>
    </article>
</x-layouts::site>
