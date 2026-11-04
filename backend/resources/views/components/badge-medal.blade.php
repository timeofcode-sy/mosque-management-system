@props(['badge', 'size' => 'md', 'locked' => false, 'count' => null])

@php
    /**
     * وسامٌ سداسيّ بشكل سداسية الهوية — م.10.3. رتبتُه تحكم لونه وحده من ألوان نزلاً الثابتة:
     * الذهبيّ ليلٌ بنحاس، والفضيّ أرضيةٌ غائرة بحبر، والبرونزيّ نحاسٌ فاتح بحبر نحاسيّ.
     * والمقفلُ (لم يُنل بعد) باهتٌ بلا لون.
     */
    $tier = $badge->tier?->value ?? 'bronze';

    $palette = $locked
        ? 'bg-sunken text-muted'
        : match ($tier) {
            'gold' => 'bg-night text-bronze',
            'silver' => 'bg-sunken text-ink',
            default => 'bg-bronze-soft text-bronze-ink',
        };

    $ring = $locked ? 'bg-line' : match ($tier) {
        'gold' => 'bg-bronze',
        'silver' => 'bg-muted',
        default => 'bg-bronze-ink',
    };

    [$box, $icon] = match ($size) {
        'sm' => ['size-10', 'size-5'],
        'lg' => ['size-20', 'size-10'],
        default => ['size-14', 'size-7'],
    };

    $hex = 'clip-path: polygon(50% 0, 93.3% 25%, 93.3% 75%, 50% 100%, 6.7% 75%, 6.7% 25%)';
@endphp

<span {{ $attributes->class(['relative inline-grid shrink-0 place-items-center', $box]) }} title="{{ $badge->name }}">
    <span class="absolute inset-0 {{ $ring }}" style="{{ $hex }}"></span>
    <span class="absolute inset-[2px] grid place-items-center {{ $palette }}" style="{{ $hex }}">
        <flux:icon :icon="$badge->icon ?: 'medal'" class="{{ $icon }}" />
    </span>

    @if ($count !== null && $count > 1)
        <span class="latin-numerals absolute -bottom-1 -start-1 rounded-sm bg-primary px-1 text-[11px] font-semibold leading-4 text-on-primary">×{{ $count }}</span>
    @endif
</span>
