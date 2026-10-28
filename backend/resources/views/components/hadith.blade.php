{{--
    الحديثُ الذي سُمّي منه النظام — في الموقع ورئيسيّة اللوحة، كما في رئيسيّة كل تطبيق.
    يظهر كلمةً بعد كلمة ثم مصدرُه حين يبلغه القارئ (resources/js/hadith.js). وبلا JS، أو مع
    تقليل الحركة، يظهر كاملاً كما هو.
--}}
@php
    $words = explode(' ', 'مَن غدا إلى المسجدِ أو راحَ، أعدَّ اللهُ له نُزُلاً من الجنّةِ كلّما غدا أو راحَ');
    $text = collect($words)
        ->map(fn ($word, $i) => '<span class="nz-quote__word" style="--i: '.$i.'">'.e($word).'</span>')
        ->implode(' ');
@endphp

<figure {{ $attributes->class('nz nz-quote w-full') }} data-hadith wire:ignore style="--nz-quote-words: {{ count($words) }}">
    <blockquote class="nz-quote__text">{!! $text !!}</blockquote>
    <figcaption class="nz-quote__src">متفق عليه</figcaption>
</figure>
