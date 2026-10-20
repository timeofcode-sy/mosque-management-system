{{--
    شعارُ نزلاً في أسفل القائمة الجانبية — رأسُها لشعار المعهد (x-app-logo). الشعارُ الأفقيّ في القائمة الموسّعة،
    والعلامةُ المصغّرة في المطويّة؛ وبنسختَي السمتين (الخضراء نهاراً والنحاسية ليلاً)، ورابطُه «حول نزلاً».
--}}
<a href="{{ route('about') }}" {{ $attributes->class('flex items-center justify-center rounded-sm px-2 py-2 opacity-80 transition hover:opacity-100') }} title="نزلاً · نظام إدارة الحلقات في المساجد والمعاهد" data-test="sidebar-nuzuln-brand">
    <img src="/brand/logos/nuzuln-lockup-horizontal-night.svg" alt="نزلاً · نظام إدارة الحلقات في المساجد والمعاهد" class="nz-only-light w-auto in-data-flux-sidebar-collapsed-desktop:hidden" style="height: 2.25rem">
    <img src="/brand/logos/nuzuln-lockup-horizontal-bronze.svg" alt="نزلاً · نظام إدارة الحلقات في المساجد والمعاهد" class="nz-only-dark w-auto in-data-flux-sidebar-collapsed-desktop:hidden" style="height: 2.25rem">
    <span class="hidden in-data-flux-sidebar-collapsed-desktop:inline-flex">
        <x-app-logo-icon :small="true" class="size-8" alt="نزلاً" />
    </span>
</a>
