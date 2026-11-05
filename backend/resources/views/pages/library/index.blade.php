<?php

use App\Concerns\InteractsWithInstitute;
use App\Enums\ReadingLevel;
use App\Models\LibraryBook;
use App\Models\LibraryChallenge;
use App\Models\LibraryLoan;
use App\Models\LibraryShelf;
use App\Queries\LibraryCatalogQuery;
use App\Queries\LibraryLeaderboardQuery;
use App\Support\LibrarySettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * بوّابةُ المكتبة — 1.2.1. لا ألسنةَ فوق الصفحة: لوحةٌ ليلية بأرقام المكتبة الحيّة، ثم أبوابُها
 * بطاقاتٍ كبيرة يحمل كلٌّ منها خبرَه (كم متأخر، من الأول، أيُّ تحدٍّ جارٍ)، ثم ما يحتاج انتباهاً
 * الآن: ما يُستحقّ قريباً، وآخرُ ما أُرجع، وأكثرُ الكتب قراءة على رفٍّ خشبي.
 */
new #[Title('المكتبة')] class extends Component {
    use InteractsWithInstitute;

    public function mount(): void
    {
        $this->requireInstitute();
    }

    #[Computed]
    public function enabled(): bool
    {
        return LibrarySettings::for($this->institute)->enabled();
    }

    /**
     * @return array{loanable: int, reference: int, active: int, overdue: int, readers: int}
     */
    #[Computed]
    public function counts(): array
    {
        return app(LibraryCatalogQuery::class)->overview($this->institute);
    }

    /**
     * @return Collection<int, LibraryShelf>
     */
    #[Computed]
    public function shelves(): Collection
    {
        return LibraryShelf::query()->where('institute_id', $this->institute->id)->withCount('books')->orderBy('sort_order')->get();
    }

    /**
     * @return array{books: int, pages: int}
     */
    #[Computed]
    public function month(): array
    {
        $loans = $this->loans()->returned()
            ->whereNot('level', ReadingLevel::Returned->value)
            ->whereDate('returned_on', '>=', Carbon::today()->startOfMonth());

        return [
            'books' => (clone $loans)->count(),
            'pages' => (int) (clone $loans)->join('library_books', 'library_books.id', '=', 'library_loans.library_book_id')->sum('library_books.pages'),
        ];
    }

    /**
     * @return Collection<int, LibraryLoan>
     */
    #[Computed]
    public function dueSoon(): Collection
    {
        return $this->loans()->open()
            ->whereDate('due_on', '<=', Carbon::today()->addDays(3))
            ->with(['book.shelf', 'student'])
            ->orderBy('due_on')
            ->limit(6)
            ->get();
    }

    /**
     * @return Collection<int, LibraryLoan>
     */
    #[Computed]
    public function recent(): Collection
    {
        return $this->loans()->returned()->with(['book.shelf', 'student'])->latest('returned_on')->latest('id')->limit(6)->get();
    }

    /**
     * @return Collection<int, LibraryBook>
     */
    #[Computed]
    public function popular(): Collection
    {
        return LibraryBook::query()
            ->where('institute_id', $this->institute->id)
            ->with('shelf')
            ->whereHas('loans', $read = fn ($loans) => $loans->whereNotNull('returned_on')->whereNot('level', ReadingLevel::Returned->value))
            ->withCount(['loans as reads_count' => $read])
            ->orderByDesc('reads_count')
            ->limit(8)
            ->get();
    }

    /**
     * أوائلُ الشهر من كلّ المستويات، الأعلى نقاطاً أوّلاً.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function leaders(): array
    {
        $board = app(LibraryLeaderboardQuery::class)->build($this->institute, 'month', forStaff: true);

        return collect($board['levels'])
            ->flatMap(fn (array $level) => collect($level['entries'])->take(1)->map(fn (array $entry) => [...$entry, 'level' => $level['level']]))
            ->sortByDesc('points')
            ->take(3)
            ->values()
            ->all();
    }

    #[Computed]
    public function challenge(): ?LibraryChallenge
    {
        return LibraryChallenge::query()
            ->where('institute_id', $this->institute->id)
            ->runningOn(Carbon::today()->toDateString())
            ->withCount('completions')
            ->orderBy('ends_on')
            ->first();
    }

    private function loans()
    {
        return LibraryLoan::query()->whereHas('student', fn ($query) => $query->where('institute_id', $this->institute->id));
    }
}; ?>

@php
    $hex = 'clip-path: polygon(50% 0, 93.3% 25%, 93.3% 75%, 50% 100%, 6.7% 75%, 6.7% 25%)';
    $num = fn ($value) => rtrim(rtrim(number_format((float) $value, 1), '0'), '.');
    $levelIcon = ['returned' => 'arrow-uturn-left', 'read' => 'book-open', 'summary' => 'pencil-square', 'activity' => 'sparkles'];
@endphp

<div class="flex w-full flex-col gap-6">
    @if (! $this->enabled)
        <x-library-nav :enabled="false" />
    @else
        {{-- اللوحةُ الليلية: اسمُ المكتبة وأرقامُها الحيّة --}}
        <section class="nz-pattern-night relative overflow-hidden rounded-3xl px-6 py-8 sm:px-10" data-test="library-hero">
                        <div class="relative grid items-center gap-8 lg:grid-cols-[1fr_auto]">
                <div class="flex flex-col gap-3">
                    <span class="text-sm text-mist/70">{{ $this->institute->name }}</span>
                    <h1 class="font-display text-4xl leading-tight text-bronze sm:text-5xl">مكتبة الشباب واليافعين</h1>
                    <p class="latin-numerals text-mist/85">
                        هذا الشهر: <b class="text-mist">{{ $this->month['books'] }}</b> كتاباً قُرئت، و<b class="text-mist">{{ number_format($this->month['pages']) }}</b> صفحة.
                    </p>
                    <div class="mt-2 flex flex-wrap gap-3">
                        <a href="{{ route('library.desk') }}" wire:navigate class="inline-flex items-center gap-2 rounded-xl bg-bronze px-5 py-2.5 font-semibold text-night shadow-lg shadow-black/20 transition hover:-translate-y-0.5">
                            <flux:icon icon="arrows-right-left" class="size-5" />إعارةٌ أو إرجاع
                        </a>
                        <a href="{{ route('library.books') }}" wire:navigate class="inline-flex items-center gap-2 rounded-xl border border-night-line bg-night-raised/60 px-5 py-2.5 text-mist transition hover:border-bronze">
                            <flux:icon icon="plus" class="size-5" />كتابٌ جديد
                        </a>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" data-test="library-counts">
                    @foreach ([
                        ['نسخةً تُعار', $this->counts['loanable'], 'bookshelf', 'text-bronze'],
                        ['في أيدي القرّاء', $this->counts['active'], 'book-open', 'text-mist'],
                        ['متأخرة', $this->counts['overdue'], 'exclamation-triangle', $this->counts['overdue'] ? 'text-danger' : 'text-mist'],
                        ['قارئاً أنجز', $this->counts['readers'], 'trophy', 'text-bronze'],
                    ] as [$label, $value, $icon, $tone])
                        <div class="flex flex-col items-center gap-2 text-center">
                            <span class="relative grid size-20 place-items-center">
                                <span class="absolute inset-0 bg-bronze/40" style="{{ $hex }}"></span>
                                <span class="absolute inset-[2px] grid place-items-center bg-night" style="{{ $hex }}">
                                    <span class="latin-numerals font-display text-2xl {{ $tone }}">{{ $value }}</span>
                                </span>
                            </span>
                            <span class="flex items-center gap-1 text-xs text-mist/75"><flux:icon :icon="$icon" class="size-3.5" />{{ $label }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- الأبواب: بطاقاتٌ كبيرة يحمل كلٌّ منها خبرَه --}}
        @php
            $leader = $this->leaders[0] ?? null;
            $doors = [
                ['library.desk', 'مكتب الإعارة', 'arrows-right-left', 'أعِر بثلاث خطوات، وأرجِع بتقييمٍ ونقاطٍ تُحسب أمامك.',
                    $this->counts['active'].' في الأيدي'.($this->counts['overdue'] ? ' · '.$this->counts['overdue'].' متأخرة' : ''), $this->counts['overdue'] ? 'danger' : 'neutral'],
                ['library.books', 'الفهرس', 'bookshelf', 'الكتبُ بأغلفتها على رفوفها، والإضافةُ والاستيراد والتصدير.',
                    $this->shelves->sum('books_count').' عنواناً على '.$this->shelves->count().' رفوف', 'neutral'],
                ['library.readers', 'القرّاء ولوحة التميّز', 'trophy', 'أوائلُ كلّ مستوى، وملفُّ كلّ قارئ بكتبه ونقاطه.',
                    $leader ? 'الأول هذا الشهر: '.$leader['name'] : 'لا قراءة هذا الشهر بعد', 'bronze'],
                ['library.challenges', 'تحدّيات القراءة', 'flame', 'أهدافٌ بعدد الكتب أو الصفحات في مدّة، بمكافأةٍ ووسام.',
                    $this->challenge ? '«'.$this->challenge->title.'» · '.$this->challenge->completions_count.' أتمّوه' : 'لا تحدّيَ جارياً', $this->challenge ? 'bronze' : 'neutral'],
                ['library.history', 'الأرشيف', 'archive-box', 'كلُّ إعارةٍ أُرجعت بنقاطها، وتصحيحُ ما أُخطئ فيه.',
                    ($last = $this->recent->first()) ? 'آخر إرجاع: '.$last->returned_on->locale('ar')->diffForHumans() : 'لا إرجاعَ بعد', 'neutral'],
            ];
            if (auth()->user()->can('settings.manage')) {
                $doors[] = ['library.settings', 'الإعدادات', 'cog-6-tooth', 'التفعيل، وصيغةُ النقاط، وأوائلُ كلّ مستوى، واستيرادُ الملف القديم.', 'لمدير المعهد', 'neutral'];
            }
        @endphp

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" data-test="library-doors">
            @foreach ($doors as [$route, $title, $icon, $about, $news, $tone])
                <a href="{{ route($route) }}" wire:navigate class="group relative flex flex-col gap-4 overflow-hidden rounded-2xl border border-line bg-raised p-5 transition hover:-translate-y-1 hover:border-bronze hover:shadow-lg" data-test="door-{{ str($route)->after('library.') }}">
                    <span class="pointer-events-none absolute -end-8 -top-8 size-28 opacity-0 transition group-hover:opacity-100 nz-pattern-soft" style="{{ $hex }}"></span>
                    <div class="flex items-start gap-4">
                        <span class="relative grid size-14 shrink-0 place-items-center">
                            <span class="absolute inset-0 bg-bronze transition group-hover:rotate-[30deg]" style="{{ $hex }}"></span>
                            <span class="absolute inset-[2px] grid place-items-center bg-night text-bronze" style="{{ $hex }}"><flux:icon :icon="$icon" class="size-6" /></span>
                        </span>
                        <div class="min-w-0 flex-1">
                            <h2 class="font-display text-xl">{{ $title }}</h2>
                            <p class="text-sm leading-6 text-muted">{{ $about }}</p>
                        </div>
                        <flux:icon icon="chevron-left" class="size-5 text-muted transition group-hover:-translate-x-1 group-hover:text-bronze-ink" />
                    </div>
                    <span @class(['latin-numerals mt-auto self-start rounded-sm px-3 py-1 text-sm',
                                  'bg-danger-soft text-danger' => $tone === 'danger',
                                  'bg-bronze-soft text-bronze-ink' => $tone === 'bronze',
                                  'bg-sunken text-muted' => $tone === 'neutral'])>{{ $news }}</span>
                </a>
            @endforeach
        </section>

        {{-- ما يحتاج انتباهاً الآن --}}
        <section class="grid gap-4 lg:grid-cols-2 2xl:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-3 rounded-2xl border border-line bg-raised p-5" data-test="due-soon">
                <div class="flex items-center gap-2"><flux:icon icon="clock" class="size-5 text-warning" /><h2 class="font-display text-lg">يُستحقّ قريباً</h2></div>
                @forelse ($this->dueSoon as $loan)
                    @php($days = (int) \Illuminate\Support\Carbon::today()->diffInDays($loan->due_on, false))
                    <a href="{{ route('library.desk', ['q' => $loan->book?->code]) }}" wire:navigate class="flex items-center gap-3 rounded-lg p-1 transition hover:bg-sunken">
                        <x-book-cover :book="$loan->book" size="sm" class="w-9!" />
                        <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $loan->book?->title }}</span><span class="block truncate text-sm text-muted">{{ $loan->student?->full_name }}</span></span>
                        <span @class(['latin-numerals shrink-0 rounded-sm px-2 text-xs', 'bg-danger-soft text-danger' => $days < 0, 'bg-warning-soft text-warning' => $days >= 0])>
                            {{ $days < 0 ? 'متأخّر '.abs($days) : ($days === 0 ? 'اليوم' : 'بعد '.$days) }}
                        </span>
                    </a>
                @empty
                    <p class="py-6 text-center text-sm text-muted">لا شيءَ يُستحقّ في الأيام الثلاثة القادمة.</p>
                @endforelse
            </div>

            <div class="flex min-w-0 flex-col gap-3 rounded-2xl border border-line bg-raised p-5" data-test="recent-returns">
                <div class="flex items-center gap-2"><flux:icon icon="sparkles" class="size-5 text-bronze-ink" /><h2 class="font-display text-lg">آخرُ ما أُرجع</h2></div>
                @forelse ($this->recent as $loan)
                    <div class="flex items-center gap-3">
                        <span class="grid size-9 shrink-0 place-items-center bg-bronze-soft text-bronze-ink" style="{{ $hex }}"><flux:icon :icon="$levelIcon[$loan->level?->value ?? 'returned']" class="size-4" /></span>
                        <span class="min-w-0 flex-1 text-sm leading-5"><b>{{ $loan->student?->first_name }}</b> {{ $loan->level?->label() ?? 'أرجع' }} «{{ $loan->book?->title }}»</span>
                        <span dir="ltr" class="latin-numerals shrink-0 font-display text-bronze-ink">+{{ $num($loan->points) }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-muted">لم يُرجع كتابٌ بعد.</p>
                @endforelse
            </div>

            <div class="flex min-w-0 flex-col gap-3 rounded-2xl border border-line bg-raised p-5" data-test="popular-books">
                <div class="flex items-center gap-2"><flux:icon icon="star" class="size-5 text-bronze-ink" /><h2 class="font-display text-lg">الأكثرُ قراءة</h2></div>
                @if ($this->popular->isEmpty())
                    <p class="py-6 text-center text-sm text-muted">يظهر هنا ما يتداوله القرّاء.</p>
                @else
                    <div class="relative min-w-0 px-2 pt-2">
                        <div class="flex items-end gap-2 overflow-x-auto pb-1">
                            @foreach ($this->popular as $book)
                                <div class="group relative shrink-0" title="{{ $book->title }} · قُرئ {{ $book->reads_count }} مرّات">
                                    <x-book-cover :book="$book" class="w-16! transition group-hover:-translate-y-2" />
                                    <span class="latin-numerals absolute -top-2 -end-2 grid size-6 place-items-center rounded-sm bg-night text-[11px] font-bold text-bronze">{{ $book->reads_count }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="h-2.5 rounded-sm bg-linear-to-b from-bronze-ink to-bronze-ink/70 shadow-md"></div>
                    </div>
                @endif

                @if ($this->leaders)
                    <div class="mt-2 flex flex-col gap-2 border-t border-line pt-3">
                        <span class="text-xs text-muted">أوائلُ الشهر</span>
                        @foreach ($this->leaders as $entry)
                            <div class="flex items-center gap-2 text-sm">
                                <flux:icon :icon="$loop->first ? 'crown' : 'medal'" @class(['size-4', 'text-bronze-ink' => $loop->first, 'text-muted' => ! $loop->first]) />
                                <span class="font-semibold">{{ $entry['name'] }}</span>
                                <span class="text-muted">· {{ $entry['level'] }}</span>
                                <span class="latin-numerals ms-auto font-display">{{ $num($entry['points']) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        {{-- طيفُ الرفوف: كلُّ رفٍّ بلونه ونصيبه من الفهرس --}}
        @if ($this->shelves->sum('books_count') > 0)
            <section class="flex flex-col gap-2" data-test="shelves-spectrum">
                <div class="flex h-3 overflow-hidden rounded-sm">
                    @foreach ($this->shelves as $shelf)
                        @if ($shelf->books_count)
                            <span style="width: {{ 100 * $shelf->books_count / $this->shelves->sum('books_count') }}%; background: {{ $shelf->color ?: '#7A5F46' }}" title="{{ $shelf->name }}"></span>
                        @endif
                    @endforeach
                </div>
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                    @foreach ($this->shelves as $shelf)
                        <a href="{{ route('library.books', ['shelf' => $shelf->uuid]) }}" wire:navigate class="inline-flex items-center gap-1 hover:text-ink">
                            <span class="size-2.5 rounded-sm" style="background: {{ $shelf->color ?: '#7A5F46' }}"></span>{{ $shelf->name }} <span class="latin-numerals">({{ $shelf->books_count }})</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    @endif
</div>
