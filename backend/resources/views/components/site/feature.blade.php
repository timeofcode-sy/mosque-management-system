@props(['icon', 'title', 'delay' => 0])

{{-- بطاقةُ ميزة: أيقونةٌ في إطارٍ مشطوف، ثم عنوانٌ ونصّ. ترتفع قليلاً حين يمرّ عليها المؤشّر. --}}
<article {{ $attributes->class('site-card p-6') }} data-reveal style="--reveal-delay: {{ $delay }}ms">
    <span class="site-icon" aria-hidden="true"><flux:icon :icon="$icon" class="size-6" /></span>
    <h3 class="mt-4 mb-2 text-[19px] leading-[1.6] font-semibold">{{ $title }}</h3>
    <div class="leading-[1.9] text-muted">{{ $slot }}</div>
</article>
