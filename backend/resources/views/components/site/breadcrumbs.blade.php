@props(['trail' => [], 'onNight' => false])

{{-- مسارُ الصفحة من الرئيسية: [نصّ => اسمُ المسار]، والأخيرُ الصفحةُ نفسها. ونظيرُه في البيانات المنظّمة (BreadcrumbList). --}}
<nav aria-label="مسار الصفحة" {{ $attributes->class(['text-sm', 'text-[#C9D6CF]' => $onNight, 'text-muted' => ! $onNight]) }} data-test="breadcrumbs">
    <ol class="flex flex-wrap items-center gap-2">
        <li><a href="{{ route('home') }}" @class(['rounded-sm hover:underline', 'hover:text-star' => $onNight, 'hover:text-ink' => ! $onNight])>الرئيسية</a></li>
        @foreach ($trail as $label => $route)
            <li aria-hidden="true"><flux:icon icon="chevron-left" variant="micro" class="size-3.5" /></li>
            <li>
                @if ($loop->last)
                    <span aria-current="page" @class(['text-star' => $onNight, 'text-ink' => ! $onNight])>{{ $label }}</span>
                @else
                    <a href="{{ route($route) }}" class="rounded-sm hover:underline">{{ $label }}</a>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
