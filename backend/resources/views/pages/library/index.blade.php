<?php

use App\Actions\LendLibraryBook;
use App\Actions\ReturnLibraryBook;
use App\Concerns\InteractsWithInstitute;
use App\Enums\ReadingLevel;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\Student;
use App\Queries\LibraryCatalogQuery;
use App\Support\LibraryPoints;
use App\Support\LibrarySettings;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * الإعارةُ والإرجاع — م.10.3، البابُ الأوّل لأمين المكتبة: أرقامُ المكتبة، وإعارةٌ سريعة،
 * والإعاراتُ الجارية (المتأخرةُ أولاً)، ونافذةُ الإرجاع بمعاينةٍ حيّة للنقاط قبل تأكيدها.
 */
new #[Title('المكتبة')] class extends Component {
    use InteractsWithInstitute;

    public string $bookSearch = '';

    public ?int $bookId = null;

    public string $studentSearch = '';

    public ?int $studentId = null;

    public int $days = 14;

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
     * @return array{loanable: int, reference: int, active: int, overdue: int, readers: int}
     */
    #[Computed]
    public function counts(): array
    {
        return app(LibraryCatalogQuery::class)->overview($this->institute);
    }

    /**
     * @return Collection<int, LibraryBook>
     */
    #[Computed]
    public function bookMatches(): Collection
    {
        $q = trim($this->bookSearch);

        if ($q === '') {
            return new Collection;
        }

        return LibraryBook::query()
            ->where('institute_id', $this->institute->id)
            ->where('loanable', true)
            ->where(fn ($query) => $query->where('code', 'like', "%{$q}%")->orWhere('title', 'like', "%{$q}%"))
            ->with('shelf')
            ->withCount('openLoans')
            ->limit(8)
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
            ->limit(8)
            ->get();
    }

    #[Computed]
    public function book(): ?LibraryBook
    {
        return $this->bookId === null ? null : LibraryBook::query()->where('institute_id', $this->institute->id)->with('shelf')->find($this->bookId);
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentId === null ? null : Student::query()->where('institute_id', $this->institute->id)->find($this->studentId);
    }

    /**
     * @return Collection<int, LibraryLoan>
     */
    #[Computed]
    public function openLoans(): Collection
    {
        $q = trim($this->loanSearch);

        return LibraryLoan::query()
            ->open()
            ->whereHas('student', fn ($query) => $query->where('institute_id', $this->institute->id))
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereHas('book', fn ($book) => $book->where('title', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"))
                ->orWhereHas('student', fn ($student) => $student->where('first_name', 'like', "%{$q}%")->orWhere('family_name', 'like', "%{$q}%"))))
            ->with(['book.shelf', 'student'])
            ->orderBy('due_on')
            ->get();
    }

    #[Computed]
    public function returning(): ?LibraryLoan
    {
        return $this->returningId === null ? null : $this->openLoans->firstWhere('id', $this->returningId);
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

    public function chooseBook(int $id): void
    {
        $this->bookId = $id;
        $this->bookSearch = '';
    }

    public function chooseStudent(int $id): void
    {
        $this->studentId = $id;
        $this->studentSearch = '';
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
        unset($this->openLoans, $this->counts);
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
        Flux::toast(variant: 'success', text: "أُرجع الكتاب ومُنح {$loan->student->first_name} ".rtrim(rtrim((string) $loan->points, '0'), '.').' نقطة.');

        $this->returningId = null;
        unset($this->openLoans, $this->counts);
    }

    private function settings(): LibrarySettings
    {
        return LibrarySettings::for($this->institute);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="مكتبة الشباب واليافعين" :subheading="$this->institute?->name" />

    <x-library-tabs :enabled="$this->enabled" />

    @if ($this->enabled)
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-test="library-counts">
            @foreach ([
                ['نسخٌ قابلة للإعارة', $this->counts['loanable'], '+'.$this->counts['reference'].' للمطالعة الداخلية', 'text-ink'],
                ['إعاراتٌ جارية', $this->counts['active'], null, 'text-warning'],
                ['إعاراتٌ متأخرة', $this->counts['overdue'], null, 'text-danger'],
                ['قرّاءٌ أنجزوا كتاباً', $this->counts['readers'], null, 'text-success'],
            ] as [$label, $value, $hint, $color])
                <div class="rounded-xl border border-line bg-raised p-4">
                    <flux:text size="sm">{{ $label }}</flux:text>
                    <div class="latin-numerals mt-1 font-display text-3xl {{ $color }}">{{ $value }}</div>
                    @if ($hint)<flux:text size="sm" class="latin-numerals">{{ $hint }}</flux:text>@endif
                </div>
            @endforeach
        </div>

        <section class="flex flex-col gap-4 rounded-xl border border-line bg-raised p-5">
            <flux:heading size="lg">إعارة جديدة</flux:heading>

            <form wire:submit="lend" class="grid items-start gap-4 lg:grid-cols-[1fr_1fr_10rem_auto]">
                <div class="flex flex-col gap-1">
                    @if ($this->book)
                        <div class="flex items-center gap-3 rounded-lg border border-line bg-sunken p-2">
                            <x-book-cover :book="$this->book" size="sm" />
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-semibold">{{ $this->book->title }}</div>
                                <div class="latin-numerals text-sm text-muted">{{ $this->book->code }}</div>
                            </div>
                            <flux:button wire:click="$set('bookId', null)" size="sm" variant="ghost">تغيير</flux:button>
                        </div>
                    @else
                        <flux:input wire:model.live.debounce.250ms="bookSearch" label="الكتاب" placeholder="رمزه أو عنوانه" icon="magnifying-glass" data-test="loan-book-search" />
                        @foreach ($this->bookMatches as $match)
                            <button type="button" wire:click="chooseBook({{ $match->id }})" @disabled($match->open_loans_count >= $match->copies) class="flex items-center justify-between rounded-md px-3 py-2 text-start hover:bg-sunken disabled:opacity-50" data-test="loan-book-option">
                                <span>[{{ $match->code }}] {{ $match->title }}</span>
                                <span class="latin-numerals text-sm text-muted">{{ max(0, $match->copies - $match->open_loans_count) }} متاح</span>
                            </button>
                        @endforeach
                    @endif
                    <flux:error name="bookId" />
                </div>

                <div class="flex flex-col gap-1">
                    @if ($this->student)
                        <div class="flex items-center justify-between rounded-lg border border-line bg-sunken p-3">
                            <span class="font-semibold">{{ $this->student->full_name }}</span>
                            <flux:button wire:click="$set('studentId', null)" size="sm" variant="ghost">تغيير</flux:button>
                        </div>
                    @else
                        <flux:input wire:model.live.debounce.300ms="studentSearch" label="الطالب" placeholder="اسمه أو رقمه" icon="magnifying-glass" data-test="loan-student-search" />
                        @foreach ($this->studentMatches as $match)
                            <button type="button" wire:click="chooseStudent({{ $match->id }})" class="rounded-md px-3 py-2 text-start hover:bg-sunken" data-test="loan-student-option">
                                {{ $match->full_name }} <span class="latin-numerals text-sm text-muted">{{ $match->registration_no }}</span>
                            </button>
                        @endforeach
                    @endif
                    <flux:error name="studentId" />
                </div>

                <flux:select wire:model="days" label="المدة">
                    @foreach ([7, 10, 14, 21, 30] as $option)
                        <flux:select.option value="{{ $option }}">{{ $option }} يوماً</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:button type="submit" variant="primary" class="lg:mt-6" data-test="lend">تسجيل الإعارة</flux:button>
            </form>
        </section>

        <section class="flex flex-col gap-3">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <flux:heading size="lg">الإعارات الجارية</flux:heading>
                <flux:input wire:model.live.debounce.300ms="loanSearch" placeholder="ابحث بالكتاب أو الطالب" icon="magnifying-glass" class="max-w-xs" />
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>الكتاب</flux:table.column>
                    <flux:table.column>المستعير</flux:table.column>
                    <flux:table.column>الإعارة</flux:table.column>
                    <flux:table.column>الموعد</flux:table.column>
                    <flux:table.column>الحالة</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->openLoans as $loan)
                        <flux:table.row :key="'loan-'.$loan->id">
                            <flux:table.cell>
                                <div class="flex items-center gap-3">
                                    <x-book-cover :book="$loan->book" size="sm" />
                                    <div>
                                        <div class="font-semibold">{{ $loan->book?->title }}</div>
                                        <div class="latin-numerals text-sm text-muted">{{ $loan->book?->code }}</div>
                                    </div>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $loan->student?->full_name }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $loan->loaned_on->toDateString() }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $loan->due_on->toDateString() }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($loan->isOverdue())
                                    <flux:badge size="sm" color="red">متأخرة</flux:badge>
                                @else
                                    <flux:badge size="sm" color="amber">جارية</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:button wire:click="openReturn({{ $loan->id }})" size="sm" variant="primary" icon="check" data-test="open-return">تسجيل الإرجاع</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="text-center text-muted">لا إعاراتٍ جارية.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </section>

        <flux:modal name="return-form" class="w-full max-w-lg">
            @if ($loan = $this->returning)
                <form wire:submit="confirmReturn" class="flex flex-col gap-4">
                    <flux:heading size="lg">إرجاعُ كتابٍ وتقييمُ الإنجاز</flux:heading>

                    <div class="flex items-center gap-3">
                        <x-book-cover :book="$loan->book" size="sm" />
                        <div>
                            <div class="font-semibold">{{ $loan->book?->title }}</div>
                            <div class="text-sm text-muted">{{ $loan->student?->full_name }} · {{ $loan->book?->shelf?->name }}</div>
                        </div>
                    </div>

                    <flux:radio.group wire:model.live="level" label="مستوى الإنجاز" data-test="return-level">
                        @foreach (ReadingLevel::cases() as $option)
                            <flux:radio value="{{ $option->value }}" label="{{ $option->label() }}" />
                        @endforeach
                    </flux:radio.group>

                    <flux:checkbox wire:model.live="onTime" label="التزم بموعد الإرجاع" />
                    <flux:input wire:model="notes" label="ملاحظات (اختيارية)" placeholder="مثال: أبدى فهماً جيداً لمحتوى الكتاب" />

                    @if ($preview = $this->preview)
                        <div class="flex flex-col gap-1 rounded-lg bg-bronze-soft p-4 text-bronze-ink" data-test="return-preview">
                            <div class="latin-numerals flex justify-between text-sm"><span>أساس التصنيف × المستوى</span><span>{{ $preview['base'] }} × {{ $preview['multiplier'] }} = {{ $preview['level'] }}</span></div>
                            <div class="latin-numerals flex justify-between text-sm"><span>مكافأة الصفحات</span><span>{{ $preview['pages'] }}</span></div>
                            <div class="latin-numerals flex justify-between text-sm"><span>الالتزام بالموعد</span><span>{{ $preview['on_time'] }}</span></div>
                            <div class="latin-numerals mt-1 flex justify-between border-t border-bronze-ink/30 pt-2 font-semibold"><span>المجموع</span><span class="text-2xl">{{ $preview['total'] }}</span></div>
                        </div>
                    @endif

                    <div class="flex justify-end gap-2">
                        <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" data-test="confirm-return">تأكيد الإرجاع</flux:button>
                    </div>
                </form>
            @endif
        </flux:modal>
    @endif
</div>
