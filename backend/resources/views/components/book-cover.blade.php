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
        <div class="nz-pattern-night flex h-full w-full flex-col justify-between p-2 ps-3">
            <span class="absolute inset-y-0 start-0 w-1.5" style="background: {{ $color }}"></span>
            @if ($size !== 'sm')
                <span class="font-display text-[13px] leading-5 text-bronze line-clamp-4">{{ $book->title }}</span>
                <span class="truncate text-[11px] text-mist/80">{{ $book->author }}</span>
            @endif
        </div>
    @endif
</div>
