@props(['label', 'value', 'hint' => null, 'tone' => 'brand', 'href' => null, 'featured' => false, 'icon' => null])

@php
    $tones = [
        'brand' => 'text-primary',
        'gold' => 'text-bronze-ink',
        'danger' => 'text-danger',
        'ink' => 'text-ink',
    ];
@endphp

{{-- 🔄 1.1.0 — [href] يجعل البطاقةَ رابطاً إلى بابها («الطلاب في المعهد» إلى الطلاب…) كما في برنامج الإدارة. --}}
<{{ $href ? 'a' : 'div' }}
    @if ($href) href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class([
        'rounded-xl bg-raised',
        'border border-line p-4' => ! $featured,
        'flex items-center gap-5 border-2 border-primary p-5' => $featured,
        'group transition hover:border-bronze' => $href,
        'block' => $href && ! $featured,
    ]) }}
    @if ($featured) data-featured @endif
>
    {{-- الرقمُ الأهمّ تربوياً في لوحته: أيقونتُه ورقمُه أكبرُ من جاراته. --}}
    @if ($featured && $icon)
        <span class="grid size-20 shrink-0 place-items-center rounded-xl bg-primary text-on-primary">
            <flux:icon :icon="$icon" class="size-12" />
        </span>
    @endif
    <div class="min-w-0 flex-1">
    <div class="flex items-center gap-2">
        <flux:text size="sm" class="text-muted">{{ $label }}</flux:text>
        @if ($href)
            <flux:icon.chevron-left variant="micro" class="ms-auto text-muted transition group-hover:-translate-x-0.5" />
        @endif
    </div>
    <p @class(['latin-numerals mt-2 font-display font-semibold', 'text-3xl' => ! $featured, 'text-5xl' => $featured, $tones[$tone] ?? $tones['brand']])>{{ $value }}</p>

    @if ($hint)
        <flux:text size="sm" class="mt-1 text-muted">{{ $hint }}</flux:text>
    @endif
    </div>
</{{ $href ? 'a' : 'div' }}>
