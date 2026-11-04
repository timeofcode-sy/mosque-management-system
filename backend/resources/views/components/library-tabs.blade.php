@props(['enabled' => true])

{{-- أبوابُ المكتبة الستة في شريطٍ واحد — م.10.3. والمكتبةُ الموقوفة تُظهر سببها ورابطَ تفعيلها لمن يملكه. --}}
<nav class="flex flex-wrap gap-1 border-b border-line" aria-label="أبواب المكتبة">
    @foreach ([
        'library.index' => ['الإعارة والإرجاع', 'arrows-right-left'],
        'library.books' => ['الفهرس', 'bookshelf'],
        'library.readers' => ['القرّاء ولوحة التميّز', 'trophy'],
        'library.challenges' => ['تحدّيات القراءة', 'flame'],
        'library.history' => ['الأرشيف', 'archive-box'],
    ] as $route => [$label, $icon])
        <a href="{{ route($route) }}" wire:navigate @class([
            '-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium',
            'border-primary text-ink' => request()->routeIs($route),
            'border-transparent text-muted hover:text-ink' => ! request()->routeIs($route),
        ])>
            <flux:icon :icon="$icon" class="size-4" />{{ $label }}
        </a>
    @endforeach

    @can('settings.manage')
        <a href="{{ route('library.settings') }}" wire:navigate @class([
            '-mb-px ms-auto inline-flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium',
            'border-primary text-ink' => request()->routeIs('library.settings'),
            'border-transparent text-muted hover:text-ink' => ! request()->routeIs('library.settings'),
        ])>
            <flux:icon icon="cog-6-tooth" class="size-4" />الإعدادات
        </a>
    @endcan
</nav>

@unless ($enabled)
    <div class="rounded-xl border border-line bg-raised p-10 text-center" data-test="library-disabled">
        <flux:heading size="lg">المكتبة غير مفعّلة في هذا المعهد</flux:heading>
        <flux:text class="mt-2">فعّلها من إعداداتها لتبدأ الفهرسة والإعارة، وتظهر «مكتبتي» للطلاب وأولياء أمورهم.</flux:text>
        @can('settings.manage')
            <flux:button :href="route('library.settings')" variant="primary" class="mt-4" wire:navigate>تفعيل المكتبة</flux:button>
        @endcan
    </div>
@endunless
