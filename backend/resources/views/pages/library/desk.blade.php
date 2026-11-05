<?php

use App\Actions\LendLibraryBook;
use App\Actions\ReturnLibraryBook;
use App\Concerns\InteractsWithInstitute;
use App\Enums\ReadingLevel;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\Student;
use App\Support\LibraryPoints;
use App\Support\LibrarySettings;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * مكتبُ الإعارة — 1.2.1: الإعارةُ خطواتٌ ثلاث مرقّمة (القارئ ← الكتاب من شبكة أغلفة ← المدّة)
 * يلخّصها سطرٌ واحد قبل التأكيد؛ والإعاراتُ الجاريةُ لوحةٌ بثلاثة أعمدة بحسب الإلحاح (متأخرة ·
 * تُستحقّ قريباً · جارية)؛ والإرجاعُ بلاطاتٌ كبيرة لمستوى الإنجاز ونقاطُه تُحسب أمام العين.
 */
new #[Title('مكتب الإعارة')] class extends Component {
    use InteractsWithInstitute;

    public string $bookSearch = '';

    public ?int $bookId = null;

    public string $studentSearch = '';

    public ?int $studentId = null;

    public int $days = 14;

    #[Url(as: 'q')]
    public string $loanSearch = '';

    public ?int $returningId = null;

    public string $level = 'read';

    public bool $onTime = true;

    public string $notes = '';

    public function mount(): void
    {
        $this->requireInstitute();
        $this->days = $this->settings()->defaultLoanDays();
    }

    #[Computed]
    public function enabled(): bool
    {
        return $this->settings()->enabled();
    }

    /**
     * الكتبُ المعروضة في الخطوة الثانية: نتائجُ البحث، أو أحدثُ ما يُعار حين لا بحث — فيُختار بالغلاف.
     *
     * @return Collection<int, LibraryBook>
     */
    #[Computed]
    public function books(): Collection
    {
        $q = trim($this->bookSearch);

        return LibraryBook::query()
            ->where('institute_id', $this->institute->id)
            ->where('loanable', true)
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('code', 'like', "%{$q}%")
                ->orWhere('title', 'like', "%{$q}%")
                ->orWhere('author', 'like', "%{$q}%")))
            ->with('shelf')
            ->withCount('openLoans')
            ->latest('id')
            ->limit($q === '' ? 8 : 16)
            ->get();
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function studentMatches(): Collection
    {
        $q = trim($this->studentSearch);

        if (mb_strlen($q) < 2) {
            return new Collection;
        }

        return Student::query()
            ->where('institute_id', $this->institute->id)
            ->where(fn ($query) => $query->where('first_name', 'like', "%{$q}%")
                ->orWhere('family_name', 'like', "%{$q}%")
                ->orWhere('registration_no', 'like', "%{$q}%"))
            ->withCount(['libraryLoans as open_loans_count' => fn ($loans) => $loans->whereNull('returned_on')])
            ->limit(6)
            ->get();
    }

    /**
     * مَن استعار في الأيام الأخيرة — يُختار بنقرةٍ قبل أن يُكتب اسمُه: أكثرُ المستعيرين يعودون.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function recentReaders(): Collection
    {
        $ids = LibraryLoan::query()
            ->whereHas('student', fn ($query) => $query->where('institute_id', $this->institute->id))
            ->latest('loaned_on')
            ->latest('id')
            ->limit(40)
            ->pluck('student_id')
            ->unique()
            ->take(8);

        return Student::query()->whereIn('id', $ids)->get()->sortBy(fn (Student $student) => $ids->search($student->id))->values();
    }

    #[Computed]
    public function book(): ?LibraryBook
    {
        return $this->bookId === null ? null : LibraryBook::query()->where('institute_id', $this->institute->id)->with('shelf')->withCount('openLoans')->find($this->bookId);
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentId === null ? null : Student::query()->where('institute_id', $this->institute->id)->find($this->studentId);
    }

    /**
     * بطاقةُ القارئ المختار: ما معه الآن، وحدُّه، ونقاطُه في المكتبة.
     *
     * @return array{open: Collection<int, LibraryLoan>, limit: int, points: float, books: int}|null
     */
    #[Computed]
    public function reader(): ?array
    {
        if ($this->student === null) {
            return null;
        }

        $loans = LibraryLoan::query()->where('student_id', $this->student->id);

        return [
            'open' => (clone $loans)->open()->with('book.shelf')->get(),
            'limit' => $this->settings()->maxActiveLoans(),
            'points' => (float) (clone $loans)->sum('points'),
            'books' => (clone $loans)->returned()->whereNot('level', ReadingLevel::Returned->value)->count(),
        ];
    }

    /**
     * الإعاراتُ الجارية في ثلاثة أعمدة بحسب الإلحاح.
     *
     * @return array<string, Collection<int, LibraryLoan>>
     */
    #[Computed]
    public function board(): array
    {
        $q = trim($this->loanSearch);
        $today = Carbon::today();

        $loans = LibraryLoan::query()
            ->open()
            ->whereHas('student', fn ($query) => $query->where('institute_id', $this->institute->id))
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereHas('book', fn ($book) => $book->where('title', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"))
                ->orWhereHas('student', fn ($student) => $student->where('first_name', 'like', "%{$q}%")->orWhere('family_name', 'like', "%{$q}%"))))
            ->with(['book.shelf', 'student'])
            ->orderBy('due_on')
            ->get();

        return [
            'overdue' => $loans->filter(fn (LibraryLoan $loan) => $loan->due_on->lt($today))->values(),
            'soon' => $loans->filter(fn (LibraryLoan $loan) => $loan->due_on->gte($today) && $loan->due_on->lte($today->copy()->addDays(3)))->values(),
            'later' => $loans->filter(fn (LibraryLoan $loan) => $loan->due_on->gt($today->copy()->addDays(3)))->values(),
        ];
    }

    #[Computed]
    public function returning(): ?LibraryLoan
    {
        return $this->returningId === null ? null : LibraryLoan::query()->open()
            ->whereHas('student', fn ($query) => $query->where('institute_id', $this->institute->id))
            ->with(['book.shelf', 'student'])
            ->find($this->returningId);
    }

    /**
     * @return array{base: float, multiplier: float, level: float, pages: float, on_time: float, total: float}|null
     */
    #[Computed]
    public function preview(): ?array
    {
        $loan = $this->returning;
        $level = ReadingLevel::tryFrom($this->level);

        return $loan === null || $level === null ? null : LibraryPoints::for($loan->book, $level, $this->onTime, $this->settings());
    }

    /**
     * @return array<string, array{label: string, icon: string, multiplier: float, hint: string}>
     */
    #[Computed]
    public function levels(): array
    {
        $hints = [
            'returned' => 'رجع الكتاب ولم يُسأل عنه',
            'read' => 'سُئل عنه فأجاب وفهم',
            'summary' => 'كتب ملخّصاً أو عرضه',
            'activity' => 'مسرحيةٌ أو نشاطٌ من الكتاب',
        ];
        $icons = ['returned' => 'arrow-uturn-left', 'read' => 'book-open', 'summary' => 'pencil-square', 'activity' => 'sparkles'];

        return collect(ReadingLevel::cases())->mapWithKeys(fn (ReadingLevel $level) => [$level->value => [
            'label' => $level->label(),
            'icon' => $icons[$level->value],
            'multiplier' => $this->settings()->levelMultiplier($level),
            'hint' => $hints[$level->value],
        ]])->all();
    }

    public function chooseBook(int $id): void
    {
        $this->bookId = $id;
        $this->bookSearch = '';
        $this->resetErrorBag('bookId');
    }

    public function chooseStudent(int $id): void
    {
        $this->studentId = $id;
        $this->studentSearch = '';
        $this->resetErrorBag('studentId');
    }

    public function lend(): void
    {
        $this->validate([
            'bookId' => ['required', 'integer'],
            'studentId' => ['required', 'integer'],
            'days' => ['required', 'integer', 'min:1', 'max:90'],
        ], attributes: ['bookId' => 'الكتاب', 'studentId' => 'الطالب', 'days' => 'مدة الإعارة']);

        try {
            app(LendLibraryBook::class)->handle($this->book, $this->student, auth()->user(), $this->days);
        } catch (RuntimeException $exception) {
            $this->addError('bookId', $exception->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: "أُعير «{$this->book->title}» إلى {$this->student->first_name}.");
        $this->reset('bookId', 'studentId');
        unset($this->board, $this->books, $this->reader);
    }

    public function openReturn(int $id): void
    {
        $this->returningId = $id;
        $loan = $this->returning;
        abort_if($loan === null, 404);

        $this->level = 'read';
        $this->onTime = $loan->due_on->toDateString() >= Carbon::today()->toDateString();
        $this->notes = '';
        $this->resetValidation();

        Flux::modal('return-form')->show();
    }

    public function confirmReturn(): void
    {
        $this->validate(['level' => ['required', 'in:'.implode(',', array_column(ReadingLevel::cases(), 'value'))]]);

        $loan = $this->returning;
        abort_if($loan === null, 404);

        app(ReturnLibraryBook::class)->handle($loan, ['level' => $this->level, 'on_time' => $this->onTime, 'notes' => $this->notes], auth()->user());

        Flux::modal('return-form')->close();
        Flux::toast(variant: 'success', text: "أُرجع الكتاب ومُنح {$loan->student->first_name} ".rtrim(rtrim((string) $loan->refresh()->points, '0'), '.').' نقطة.');

        $this->returningId = null;
        unset($this->board, $this->books, $this->reader);
    }

    private function settings(): LibrarySettings
    {
        return LibrarySettings::for($this->institute);
    }
}; ?>

@php
    $hex = 'clip-path: polygon(50% 0, 93.3% 25%, 93.3% 75%, 50% 100%, 6.7% 75%, 6.7% 25%)';
    $dueLabel = function ($loan) {
        $days = (int) \Illuminate\Support\Carbon::today()->diffInDays($loan->due_on, false);

        return match (true) {
            $days < -1 => ['متأخّر '.abs($days).' يوماً', 'bg-danger-soft text-danger'],
            $days === -1 => ['متأخّر يوماً', 'bg-danger-soft text-danger'],
            $days === 0 => ['موعده اليوم', 'bg-warning-soft text-warning'],
            $days === 1 => ['موعده غداً', 'bg-warning-soft text-warning'],
            $days <= 3 => ['بعد '.$days.' أيام', 'bg-warning-soft text-warning'],
            default => ['بعد '.$days.' يوماً', 'bg-success-soft text-success'],
        };
    };
@endphp

<div class="flex w-full flex-col gap-6">
    <x-library-nav :enabled="$this->enabled" />

    @if ($this->enabled)
        {{-- الإعارة: ثلاث خطوات مرقّمة على شريطٍ واحد --}}
        <section class="overflow-hidden rounded-2xl border border-line bg-raised" data-test="lend-flow">
            <header class="nz-pattern-night flex flex-wrap items-center justify-between gap-3 px-6 py-5">
                <div>
                    <h1 class="font-display text-2xl text-mist">إعارةٌ جديدة</h1>
                    <p class="text-sm text-mist/70">اختر القارئ، ثم الكتاب من رفّه، ثم المدّة.</p>
                </div>
                <div class="flex items-center gap-2 text-sm">
                    @foreach (['القارئ' => (bool) $this->student, 'الكتاب' => (bool) $this->book, 'المدّة' => $this->student && $this->book] as $step => $done)
                        <span @class(['inline-flex items-center gap-2 rounded-sm px-3 py-1', 'bg-bronze text-night' => $done, 'bg-night-raised text-mist/70' => ! $done])>
                            <span class="latin-numerals grid size-5 place-items-center rounded-sm bg-night/20 text-xs font-bold">{{ $loop->iteration }}</span>{{ $step }}
                        </span>
                    @endforeach
                </div>
            </header>

            <div class="grid gap-0 lg:grid-cols-[22rem_1fr]">
                {{-- ١ — القارئ --}}
                <div class="flex flex-col gap-3 border-b border-line p-5 lg:border-b-0 lg:border-e">
                    <div class="flex items-center gap-2 text-sm font-semibold text-muted"><span class="latin-numerals grid size-6 place-items-center rounded-sm bg-sunken">1</span>القارئ</div>

                    @if ($this->student && ($reader = $this->reader))
                        <div class="rounded-xl border border-line bg-sunken p-4" data-test="reader-card">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-display text-lg">{{ $this->student->full_name }}</div>
                                    <div class="latin-numerals text-sm text-muted">{{ $this->student->registration_no }}</div>
                                </div>
                                <flux:button wire:click="$set('studentId', null)" size="sm" variant="ghost" icon="x-mark" aria-label="تغيير القارئ" />
                            </div>
                            <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                                <div class="rounded-lg bg-raised p-2"><div class="latin-numerals font-display text-xl">{{ $reader['open']->count() }}<span class="text-sm text-muted">/{{ $reader['limit'] }}</span></div><div class="text-xs text-muted">معه الآن</div></div>
                                <div class="rounded-lg bg-raised p-2"><div class="latin-numerals font-display text-xl">{{ $reader['books'] }}</div><div class="text-xs text-muted">قرأها</div></div>
                                <div class="rounded-lg bg-raised p-2"><div class="latin-numerals font-display text-xl text-bronze-ink">{{ rtrim(rtrim(number_format($reader['points'], 1), '0'), '.') }}</div><div class="text-xs text-muted">نقطة</div></div>
                            </div>
                            @if ($reader['open']->count() >= $reader['limit'])
                                <div class="mt-3 flex items-center gap-2 rounded-lg bg-warning-soft px-3 py-2 text-sm text-warning"><flux:icon icon="exclamation-triangle" class="size-4" />بلغ حدَّ الإعارات المفتوحة — يُرجع كتاباً أولاً.</div>
                            @endif
                            @foreach ($reader['open'] as $open)
                                <div class="mt-2 flex items-center gap-2 text-sm"><x-book-cover :book="$open->book" size="sm" class="w-7!" /><span class="truncate">{{ $open->book?->title }}</span><span class="ms-auto rounded-sm px-2 text-xs {{ $dueLabel($open)[1] }}">{{ $dueLabel($open)[0] }}</span></div>
                            @endforeach
                        </div>
                    @else
                        <flux:input wire:model.live.debounce.300ms="studentSearch" placeholder="اسمه أو رقمه" icon="magnifying-glass" data-test="loan-student-search" />
                        <div class="flex flex-col gap-1">
                            @forelse ($this->studentMatches as $match)
                                <button type="button" wire:click="chooseStudent({{ $match->id }})" class="flex items-center gap-3 rounded-lg px-3 py-2 text-start transition hover:bg-sunken" data-test="loan-student-option">
                                    <span class="grid size-9 place-items-center bg-bronze-soft font-display text-bronze-ink" style="{{ $hex }}">{{ mb_substr($match->first_name, 0, 1) }}</span>
                                    <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $match->full_name }}</span><span class="latin-numerals text-xs text-muted">{{ $match->registration_no }}</span></span>
                                    @if ($match->open_loans_count)<span class="latin-numerals rounded-sm bg-sunken px-2 text-xs text-muted">معه {{ $match->open_loans_count }}</span>@endif
                                </button>
                            @empty
                                @if (mb_strlen(trim($studentSearch)) < 2 && $this->recentReaders->isNotEmpty())
                                    <p class="px-1 text-xs text-muted">قرّاءُ الأيام الأخيرة — أو ابحث باسمه أو رقمه:</p>
                                    <div class="flex flex-wrap gap-2" data-test="recent-readers">
                                        @foreach ($this->recentReaders as $recent)
                                            <button type="button" wire:click="chooseStudent({{ $recent->id }})" class="inline-flex items-center gap-2 rounded-sm border border-line bg-raised py-1 pe-3 ps-1 text-sm transition hover:border-bronze">
                                                <span class="grid size-7 place-items-center bg-bronze-soft font-display text-bronze-ink" style="{{ $hex }}">{{ mb_substr($recent->first_name, 0, 1) }}</span>{{ $recent->first_name }} {{ $recent->family_name }}
                                            </button>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="px-1 text-sm text-muted">{{ mb_strlen(trim($studentSearch)) < 2 ? 'اكتب حرفين من اسمه أو رقمه.' : 'لا قارئ بهذا الاسم.' }}</p>
                                @endif
                            @endforelse
                        </div>
                    @endif
                    <flux:error name="studentId" />
                </div>

                {{-- ٢ — الكتاب من شبكة أغلفة --}}
                <div class="flex flex-col gap-3 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-2 text-sm font-semibold text-muted"><span class="latin-numerals grid size-6 place-items-center rounded-sm bg-sunken">2</span>الكتاب</div>
                        <flux:input wire:model.live.debounce.250ms="bookSearch" placeholder="عنوانه أو رمزه أو مؤلّفه" icon="magnifying-glass" class="max-w-xs" data-test="loan-book-search" />
                    </div>

                    <div class="grid grid-cols-[repeat(auto-fill,minmax(7.5rem,1fr))] gap-4">
                        @forelse ($this->books as $item)
                            @php($available = max(0, $item->copies - $item->open_loans_count))
                            <button type="button" wire:click="chooseBook({{ $item->id }})" @disabled($available === 0)
                                @class(['group flex flex-col items-center gap-2 rounded-xl p-2 text-center transition disabled:cursor-not-allowed disabled:opacity-40',
                                        'bg-bronze-soft ring-2 ring-bronze' => $bookId === $item->id, 'hover:bg-sunken' => $bookId !== $item->id])
                                data-test="loan-book-option">
                                <x-book-cover :book="$item" class="transition group-hover:-translate-y-1 group-hover:shadow-md" />
                                <span class="line-clamp-2 text-sm font-semibold leading-5">{{ $item->title }}</span>
                                <span @class(['latin-numerals rounded-sm px-2 text-xs', 'bg-success-soft text-success' => $available > 0, 'bg-sunken text-muted' => $available === 0])>{{ $available > 0 ? $available.' متاح' : 'كلُّه مُعار' }}</span>
                            </button>
                        @empty
                            <p class="col-span-full text-sm text-muted">لا كتابَ بهذا البحث.</p>
                        @endforelse
                    </div>
                    <flux:error name="bookId" />
                </div>
            </div>

            {{-- ٣ — المدّة والتأكيد --}}
            <footer class="flex flex-wrap items-center gap-4 border-t border-line bg-sunken/60 px-5 py-4">
                <div class="flex items-center gap-2 text-sm font-semibold text-muted"><span class="latin-numerals grid size-6 place-items-center rounded-sm bg-raised">3</span>المدّة</div>
                <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="مدة الإعارة">
                    @foreach ([7, 10, 14, 21, 30] as $option)
                        <button type="button" wire:click="$set('days', {{ $option }})" role="radio" aria-checked="{{ $days === $option ? 'true' : 'false' }}"
                            @class(['latin-numerals rounded-sm border px-4 py-1.5 text-sm transition', 'border-primary bg-primary text-on-primary' => $days === $option, 'border-line bg-raised hover:border-bronze' => $days !== $option])>{{ $option }} يوماً</button>
                    @endforeach
                </div>

                <div class="ms-auto flex flex-wrap items-center gap-3">
                    @if ($this->book && $this->student)
                        <p class="text-sm" data-test="lend-summary">
                            «<b>{{ $this->book->title }}</b>» إلى <b>{{ $this->student->first_name }}</b>،
                            يُرجعه قبل <b class="latin-numerals">{{ \Illuminate\Support\Carbon::today()->addDays($days)->locale('ar')->translatedFormat('l j F') }}</b>
                        </p>
                    @endif
                    <flux:button wire:click="lend" variant="primary" icon="arrows-right-left" :disabled="! ($this->book && $this->student)" data-test="lend">تسجيل الإعارة</flux:button>
                </div>
            </footer>
        </section>

        {{-- لوحةُ الإعارات الجارية بحسب الإلحاح --}}
        <section class="flex flex-col gap-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="font-display text-xl">ما في أيدي القرّاء</h2>
                    <p class="text-sm text-muted">المتأخرُ أولاً — ومن كلّ بطاقةٍ يُسجَّل الإرجاع.</p>
                </div>
                <flux:input wire:model.live.debounce.300ms="loanSearch" placeholder="ابحث بالكتاب أو القارئ" icon="magnifying-glass" class="max-w-xs" />
            </div>

            <div class="grid gap-4 lg:grid-cols-3" data-test="loans-board">
                @foreach ([
                    'overdue' => ['متأخرة', 'exclamation-triangle', 'text-danger', 'bg-danger'],
                    'soon' => ['تُستحقّ خلال ثلاثة أيام', 'clock', 'text-warning', 'bg-warning'],
                    'later' => ['جارية', 'book-open', 'text-success', 'bg-success'],
                ] as $column => [$title, $icon, $tone, $bar])
                    <div class="flex flex-col gap-3 rounded-2xl border border-line bg-sunken/50 p-3">
                        <div class="flex items-center gap-2 px-1">
                            <flux:icon :icon="$icon" class="size-5 {{ $tone }}" />
                            <span class="font-semibold">{{ $title }}</span>
                            <span class="latin-numerals ms-auto rounded-sm bg-raised px-2 text-sm">{{ $this->board[$column]->count() }}</span>
                        </div>

                        @forelse ($this->board[$column] as $loan)
                            <article wire:key="loan-{{ $loan->id }}" class="relative flex gap-3 overflow-hidden rounded-xl border border-line bg-raised p-3 ps-4 shadow-xs">
                                <span class="absolute inset-y-0 start-0 w-1 {{ $bar }}"></span>
                                <x-book-cover :book="$loan->book" size="sm" class="w-11!" />
                                <div class="min-w-0 flex-1">
                                    <div class="truncate font-semibold">{{ $loan->book?->title }}</div>
                                    <div class="truncate text-sm text-muted">{{ $loan->student?->full_name }}</div>
                                    <div class="mt-1 flex items-center gap-2">
                                        <span class="rounded-sm px-2 text-xs {{ $dueLabel($loan)[1] }}">{{ $dueLabel($loan)[0] }}</span>
                                        <flux:button wire:click="openReturn({{ $loan->id }})" size="xs" variant="primary" icon="check" class="ms-auto" data-test="open-return">إرجاع</flux:button>
                                    </div>
                                </div>
                            </article>
                        @empty
                            <p class="px-1 py-6 text-center text-sm text-muted">لا شيء هنا.</p>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </section>

        {{-- الإرجاع: بلاطاتُ المستوى ونقاطٌ تُحسب أمام العين --}}
        <flux:modal name="return-form" class="w-full max-w-2xl">
            @if ($loan = $this->returning)
                <form wire:submit="confirmReturn" class="flex flex-col gap-5">
                    <div class="flex items-center gap-4">
                        <x-book-cover :book="$loan->book" />
                        <div>
                            <p class="text-sm text-muted">إرجاعُ كتابٍ وتقييمُ الإنجاز</p>
                            <h2 class="font-display text-2xl">{{ $loan->book?->title }}</h2>
                            <p class="text-sm text-muted">{{ $loan->student?->full_name }} · {{ $loan->book?->shelf?->name }}</p>
                            <span class="mt-2 inline-block rounded-sm px-2 text-xs {{ $dueLabel($loan)[1] }}">{{ $dueLabel($loan)[0] }}</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" role="radiogroup" aria-label="مستوى الإنجاز" data-test="return-level">
                        @foreach ($this->levels as $value => $option)
                            <button type="button" wire:click="$set('level', '{{ $value }}')" role="radio" aria-checked="{{ $level === $value ? 'true' : 'false' }}"
                                @class(['flex flex-col items-center gap-2 rounded-xl border p-3 text-center transition',
                                        'border-bronze bg-night text-mist shadow-md' => $level === $value,
                                        'border-line bg-raised hover:border-bronze' => $level !== $value])>
                                <span @class(['grid size-11 place-items-center', 'bg-bronze text-night' => $level === $value, 'bg-sunken text-bronze-ink' => $level !== $value]) style="{{ $hex }}"><flux:icon :icon="$option['icon']" class="size-5" /></span>
                                <span class="font-semibold leading-5">{{ $option['label'] }}</span>
                                <span dir="ltr" @class(['latin-numerals font-display text-lg', 'text-bronze' => $level === $value, 'text-bronze-ink' => $level !== $value])>×{{ rtrim(rtrim(number_format($option['multiplier'], 2), '0'), '.') }}</span>
                                <span @class(['text-xs leading-4', 'text-mist/70' => $level === $value, 'text-muted' => $level !== $value])>{{ $option['hint'] }}</span>
                            </button>
                        @endforeach
                    </div>

                    <div class="grid gap-4 sm:grid-cols-[1fr_15rem]">
                        <div class="flex flex-col gap-3">
                            <flux:switch wire:model.live="onTime" label="التزم بموعد الإرجاع" />
                            <flux:textarea wire:model="notes" rows="3" label="ملاحظات (اختيارية)" placeholder="مثال: أبدى فهماً جيداً لمحتوى الكتاب" />
                        </div>

                        @if ($preview = $this->preview)
                            <div class="nz-pattern-night flex flex-col gap-1 rounded-xl p-4 text-mist" data-test="return-preview">
                                <div class="latin-numerals flex justify-between text-sm"><span class="text-mist/70">الرف × المستوى</span><span dir="ltr">{{ $preview['base'] }} × {{ $preview['multiplier'] }}</span></div>
                                <div class="latin-numerals flex justify-between text-sm"><span class="text-mist/70">الصفحات</span><span dir="ltr">+{{ $preview['pages'] }}</span></div>
                                <div class="latin-numerals flex justify-between text-sm"><span class="text-mist/70">الموعد</span><span dir="ltr">+{{ $preview['on_time'] }}</span></div>
                                <div class="mt-auto border-t border-night-line pt-2 text-center">
                                    <div class="latin-numerals font-display text-5xl text-bronze">{{ $preview['total'] }}</div>
                                    <div class="text-sm text-mist/70">نقطةً للقارئ</div>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="flex justify-end gap-2">
                        <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" icon="check" data-test="confirm-return">تأكيد الإرجاع</flux:button>
                    </div>
                </form>
            @endif
        </flux:modal>
    @endif
</div>
