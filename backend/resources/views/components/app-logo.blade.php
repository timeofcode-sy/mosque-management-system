@props([
    'sidebar' => false,
])

@php
    $institute = App\Models\Institute::query()->when(
        session('institute_id'),
        fn ($query) => $query->whereKey(session('institute_id')),
        fn ($query) => $query->where('is_active', true)->orderBy('id'),
    )->first();

    $brandName = $institute?->short_name ?: ($institute?->name ?: config('app.name'));
@endphp

{{--
    رأس القائمة الجانبية: شعارُ المعهد وحده — وشعارُ نزلاً في أسفل القائمة (x-sidebar-brand). الشعارُ يحمل اسمَ المعهد
    فلا يُكتب بجانبه، وعلى لوحةٍ بيضاء في السمة الليلية لأن حروفه عنّابية لا تُرى على الأرضية الداكنة. ومعهدٌ بلا
    شعارٍ يظهر باسمه، وفي القائمة المطويّة بحرفه الأول؛ والشعارُ فيها مصغّرٌ بعرضها.

    المقاساتُ في style لا أداةَ Tailwind: بناءُ CSS قديمٌ يُسقط الأداةَ فيظهر الشعارُ بمقاسه الأصلي.
--}}
<a {{ $attributes->class('flex min-w-0 items-center gap-3 rounded-sm py-1 text-ink') }} data-flux-sidebar-brand>
    @if ($institute?->logo_path)
        <img
            src="{{ Storage::url($institute->logo_path) }}"
            alt="{{ $institute->name }}"
            class="w-auto min-w-0 shrink object-contain in-data-flux-sidebar-collapsed-desktop:hidden dark:rounded-md dark:bg-white dark:p-1"
            style="height: 3.5rem; max-width: 11rem"
            data-test="sidebar-institute-logo"
        />
        <img
            src="{{ Storage::url($institute->logo_path) }}"
            alt="{{ $institute->name }}"
            class="hidden object-contain in-data-flux-sidebar-collapsed-desktop:block dark:rounded-sm dark:bg-white dark:p-0.5"
            style="width: 2.75rem; height: 2.75rem"
        />
    @else
        <span class="grid min-w-0 leading-tight in-data-flux-sidebar-collapsed-desktop:hidden">
            <span class="truncate text-[15px] font-bold">{{ $brandName }}</span>
            <span class="truncate text-xs text-muted">إدارة الحلقات</span>
        </span>
        <span class="hidden size-10 items-center justify-center rounded-md bg-sunken text-base font-bold in-data-flux-sidebar-collapsed-desktop:flex" aria-hidden="true">
            {{ mb_substr($brandName, 0, 1) }}
        </span>
    @endif
</a>
