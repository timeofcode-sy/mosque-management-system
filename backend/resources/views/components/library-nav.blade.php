@props(['enabled' => true])

@php
    /**
     * شريطُ المكتبة فوق صفحاتها الداخلية — 1.2.1. بدل الألسنة: مسارٌ يعود إلى بوّابة المكتبة،
     * وأبوابُها الأخرى أيقوناتٌ سداسيةٌ صغيرة يُنتقل بينها بنقرة، والبابُ الحاليّ ليليٌّ مضيء.
     */
    $doors = [
        'library.desk' => ['مكتب الإعارة', 'arrows-right-left'],
        'library.books' => ['الفهرس', 'bookshelf'],
        'library.readers' => ['القرّاء', 'trophy'],
        'library.challenges' => ['التحدّيات', 'flame'],
        'library.history' => ['الأرشيف', 'archive-box'],
    ];

    if (auth()->user()?->can('settings.manage')) {
        $doors['library.settings'] = ['الإعدادات', 'cog-6-tooth'];
    }

    $current = collect($doors)->first(fn ($door, $route) => request()->routeIs($route));
    $hex = 'clip-path: polygon(50% 0, 93.3% 25%, 93.3% 75%, 50% 100%, 6.7% 75%, 6.7% 25%)';
@endphp

<nav class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-raised px-3 py-2" aria-label="أبواب المكتبة" data-test="library-nav">
    <a href="{{ route('library.index') }}" wire:navigate class="group inline-flex items-center gap-2 rounded-lg px-2 py-1 text-sm text-muted hover:text-ink">
        <span class="grid size-8 place-items-center bg-night text-bronze transition group-hover:scale-105" style="{{ $hex }}">
            <flux:icon icon="book-open" class="size-4" />
        </span>
        <span class="font-display text-base text-ink">المكتبة</span>
        @if ($current)
            <flux:icon icon="chevron-left" class="size-4" />
            <span class="font-semibold text-ink">{{ $current[0] }}</span>
        @endif
    </a>

    <div class="flex items-center gap-1">
        @foreach ($doors as $route => [$label, $icon])
            @php($active = request()->routeIs($route))
            <a href="{{ route($route) }}" wire:navigate title="{{ $label }}" aria-label="{{ $label }}" @if ($active) aria-current="page" @endif
               class="group relative grid size-10 place-items-center">
                <span @class([
                    'absolute inset-0 transition',
                    'bg-night' => $active,
                    'bg-sunken group-hover:bg-bronze-soft' => ! $active,
                ]) style="{{ $hex }}"></span>
                <flux:icon :icon="$icon" @class(['relative size-[18px]', 'text-bronze' => $active, 'text-muted group-hover:text-bronze-ink' => ! $active]) />
            </a>
        @endforeach
    </div>
</nav>

@unless ($enabled)
    <div class="nz-pattern-soft overflow-hidden rounded-2xl border border-line p-10 text-center" data-test="library-disabled">
        <span class="mx-auto mb-4 grid size-16 place-items-center bg-night text-bronze" style="{{ $hex }}"><flux:icon icon="book-open" class="size-8" /></span>
        <flux:heading size="lg" class="font-display">المكتبة غير مفعّلة في هذا المعهد</flux:heading>
        <flux:text class="mt-2">فعّلها من إعداداتها لتبدأ الفهرسة والإعارة، وتظهر «مكتبتي» للطلاب وأولياء أمورهم.</flux:text>
        @can('settings.manage')
            <flux:button :href="route('library.settings')" variant="primary" class="mt-4" wire:navigate>تفعيل المكتبة</flux:button>
        @endcan
    </div>
@endunless
