@props(['eyebrow' => null, 'title', 'id', 'lead' => null, 'center' => false])

{{-- عنوانُ القسم: سطرٌ نحاسيٌّ صغير فوق h2، ثم تمهيدٌ اختياري. --}}
<div {{ $attributes->class(['mb-10', 'mx-auto max-w-[46em] text-center' => $center]) }} data-reveal>
    @if ($eyebrow)
        <div class="site-eyebrow">{{ $eyebrow }}</div>
    @endif
    <h2 id="{{ $id }}" class="font-display mt-2 text-balance text-[28px] leading-[1.4] font-bold sm:text-[36px]">{{ $title }}</h2>
    @if ($lead)
        <p class="mt-4 text-[17px] leading-[1.95] text-muted">{{ $lead }}</p>
    @endif
</div>
