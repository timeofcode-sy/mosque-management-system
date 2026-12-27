@props(['label', 'value', 'hint' => null, 'tone' => 'brand', 'href' => null])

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
    {{ $attributes->class(['rounded-xl border border-line bg-raised p-4', 'group block transition hover:border-bronze' => $href]) }}
>
    <div class="flex items-center gap-2">
        <flux:text size="sm" class="text-muted">{{ $label }}</flux:text>
        @if ($href)
            <flux:icon.chevron-left variant="micro" class="ms-auto text-muted transition group-hover:-translate-x-0.5" />
        @endif
    </div>
    <p class="latin-numerals mt-2 font-display text-3xl font-semibold {{ $tones[$tone] ?? $tones['brand'] }}">{{ $value }}</p>

    @if ($hint)
        <flux:text size="sm" class="mt-1 text-muted">{{ $hint }}</flux:text>
    @endif
</{{ $href ? 'a' : 'div' }}>
