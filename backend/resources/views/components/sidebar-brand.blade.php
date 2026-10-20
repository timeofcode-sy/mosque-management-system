{{--
    شعارُ نزلاً في أسفل القائمة الجانبية — رأسُها لشعار المعهد (x-app-logo). في الموسّعة العلامةُ الكاملة (48px) وبجانبها
    الوصفُ نصّاً حقيقياً: الشعارُ الأفقيّ بهوامشه الآمنة كان يصغُر في عرض القائمة حتى لا يُقرأ. وفي المطويّة العلامةُ
    المصغّرة. والعلامةُ هي الكلمة نفسها فلا يُكتب «نزلاً» بجانبها؛ ورابطُه «حول نزلاً».
--}}
<a href="{{ route('about') }}" {{ $attributes->class('flex items-center gap-3 rounded-sm px-2 py-2 transition hover:bg-surface in-data-flux-sidebar-collapsed-desktop:justify-center') }} title="نزلاً · نظام إدارة الحلقات في المساجد والمعاهد" data-test="sidebar-nuzuln-brand">
    <span class="contents in-data-flux-sidebar-collapsed-desktop:hidden">
        <x-app-logo-icon class="h-12 w-auto" alt="نزلاً" />
    </span>
    <span class="grid leading-snug in-data-flux-sidebar-collapsed-desktop:hidden">
        <span class="text-sm font-bold text-ink">نظام إدارة الحلقات</span>
        <span class="text-xs text-muted">في المساجد والمعاهد</span>
    </span>
    <span class="hidden in-data-flux-sidebar-collapsed-desktop:inline-flex">
        <x-app-logo-icon :small="true" class="size-8" alt="نزلاً" />
    </span>
</a>
