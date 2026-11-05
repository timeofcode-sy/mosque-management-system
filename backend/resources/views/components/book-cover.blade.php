@props(['book', 'size' => 'md'])

@php
    /**
     * غلافُ كتاب — م.10.3. الصورةُ إن رُفعت، وإلا غلافٌ مولَّد بهوية نزلاً: ليلٌ منقوش، وشريطٌ
     * بلون التصنيف على الحافة، والعنوانُ بالخط الكوفي. نسبةُ الغلاف 2:3 دائماً.
     */
    $width = match ($size) {
        'sm' => 'w-12',
        'lg' => 'w-40',
        default => 'w-24',
    };

    $color = $book->shelf?->color ?: '#7A5F46';
@endphp

<div {{ $attributes->class(['relative aspect-[2/3] shrink-0 overflow-hidden rounded-sm border border-line shadow-sm', $width]) }}>
    @if ($book->cover_path)
        <img src="{{ Storage::url($book->cover_path) }}" alt="{{ $book->title }}" class="h-full w-full object-cover" loading="lazy" />
    @else
        {{-- 1.2.1 — غلافٌ هادئ: ليلٌ متدرّج، وكعبٌ بلون التصنيف يحدّه خطٌّ نحاسي، وإطارٌ نحاسيٌّ رفيع، والعنوانُ بالكوفي. --}}
        <div class="relative h-full w-full bg-linear-to-b from-night-raised to-night">
            <span class="absolute inset-y-0 start-0 w-[9%]" style="background: {{ $color }}"></span>
            <span class="absolute inset-y-0 start-[9%] w-px bg-bronze/45"></span>
            @if ($size !== 'sm')
                <div class="absolute inset-y-[5%] end-[7%] start-[16%] flex flex-col items-center justify-between border border-bronze/35 p-2 text-center">
                    <span class="flex flex-1 items-center font-display text-[13px] leading-5 text-bronze line-clamp-4">{{ $book->title }}</span>
                    <flux:icon icon="star" class="size-3 text-bronze/70" />
                    @if ($size === 'lg')<span class="mt-1 truncate text-[11px] text-mist/75">{{ $book->author }}</span>@endif
                </div>
            @endif
        </div>
    @endif
</div>
