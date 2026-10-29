@props([
    'announcement',
    'clickable' => true,
])

@php
    use App\Models\Announcement;
@endphp

{{--
    بطاقةُ الإعلان بهوية نزلاً (1.1.0): الصورةُ بنسبة 16:9 — وبلا صورةٍ نقشُ الليل وعلامةُ نزلاً — ثم العنوانُ
    بالكوفي، وشاراتُ الفئات بالشطف، وتاريخُ النشر. ونظيرُها في التطبيقات `NzAnnouncementCard`.
--}}
<article {{ $attributes->class([
    'group flex flex-col overflow-hidden rounded-xl border border-line bg-raised transition',
    'cursor-pointer hover:border-bronze hover:shadow-sm' => $clickable,
]) }}>
    <div class="relative aspect-video w-full overflow-hidden">
        @if ($announcement->image_path)
            <img
                src="{{ Storage::url($announcement->image_path) }}"
                alt=""
                loading="lazy"
                class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]"
            />
        @else
            <div class="nz-pattern-night flex h-full w-full items-center justify-center">
                <img src="{{ asset('brand/logos/nuzuln-mark-on-night.svg') }}" alt="" class="h-14 w-14 opacity-90" />
            </div>
        @endif

        @if ($announcement->published_at === null)
            <span class="absolute start-3 top-3 rounded-md bg-surface/90 px-2 py-0.5 text-xs font-medium text-ink">مسودّة</span>
        @endif
    </div>

    <div class="flex flex-1 flex-col gap-3 p-4">
        <h3 class="font-display text-lg leading-snug text-ink">{{ $announcement->title }}</h3>

        <p class="line-clamp-3 text-sm text-muted">{{ $announcement->body }}</p>

        <div class="mt-auto flex flex-wrap items-center gap-2 pt-1">
            @foreach ($announcement->audience ?? ['students'] as $audienceKey)
                <span class="nz-tag nz-tag--bronze">{{ Announcement::AUDIENCE_LABELS[$audienceKey] ?? $audienceKey }}</span>
            @endforeach

            <span class="latin-numerals ms-auto text-xs text-muted">
                {{ ($announcement->published_at ?? $announcement->created_at)?->format('Y-m-d') }}
            </span>
        </div>

        @isset($actions)
            <div class="flex flex-wrap gap-1 border-t border-line pt-3" x-on:click.stop>
                {{ $actions }}
            </div>
        @endisset
    </div>
</article>
