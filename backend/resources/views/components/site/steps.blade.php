@props(['steps'])

{{-- «كيف تبدأ»: خطٌّ زمنيٌّ مرقّم يمتلئ حين يبلغه القارئ. --}}
<ol {{ $attributes->class('site-steps') }} data-test="getting-started">
    @foreach ($steps as $step)
        <li class="site-steps__item" data-reveal style="--reveal-delay: {{ $loop->index * 120 }}ms">
            <span class="site-steps__number latin-numerals" aria-hidden="true">{{ $loop->iteration }}</span>
            <div>
                <h3 class="text-[19px] leading-[1.6] font-semibold">{{ $step['title'] }}</h3>
                <p class="mt-1 text-muted">{{ $step['text'] }}</p>
            </div>
        </li>
    @endforeach
</ol>
