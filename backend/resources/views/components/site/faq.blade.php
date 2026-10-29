@props(['items'])

{{--
    الأسئلةُ الشائعة من config/faq.php: <details> تُفتح وتُطوى بلا JS، ونصُّها كاملٌ في الصفحة لمحرّك البحث.
    والبياناتُ المنظّمة (FAQPage) تبنيها الصفحةُ من القائمة نفسها.
--}}
<div {{ $attributes->class('grid gap-3') }} data-test="faq">
    @foreach ($items as $faq)
        <details class="site-faq group" data-reveal style="--reveal-delay: {{ min($loop->index, 6) * 60 }}ms" @if ($loop->first) open @endif>
            <summary class="site-faq__question">
                <span>{{ $faq['question'] }}</span>
                <span class="site-faq__icon" aria-hidden="true"><flux:icon icon="plus" variant="mini" class="size-5" /></span>
            </summary>
            <div class="site-faq__answer">
                <p>{{ $faq['answer'] }}</p>
                @isset($faq['link'])
                    <a href="{{ route($faq['link'][0]) }}" class="site-link mt-3 inline-flex items-center gap-1">
                        {{ $faq['link'][1] }} <flux:icon icon="arrow-left" variant="micro" class="size-4" />
                    </a>
                @endisset
            </div>
        </details>
    @endforeach
</div>
