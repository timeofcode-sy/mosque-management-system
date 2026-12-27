<?php

use App\Actions\ImportLibraryFile;
use App\Actions\ImportLibraryCsv;
use App\Actions\ReplaceStoredImage;
use App\Actions\SaveLibraryBook;
use App\Actions\SaveLibraryShelf;
use App\Concerns\InteractsWithInstitute;
use App\Models\LibraryBook;
use App\Models\LibraryShelf;
use App\Queries\LibraryCatalogQuery;
use App\Support\LibraryForm;
use App\Support\LibrarySettings;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * فهرسُ المكتبة — م.10.3: الكتبُ بأغلفتها، والتصنيفاتُ بنقاط أساسها، والاستيرادُ من ملف المكتبة
 * القديم (JSON) أو CSV، والتصديرُ إلى Excel.
 */
new #[Title('فهرس المكتبة')] class extends Component {
    use InteractsWithInstitute, WithFileUploads, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $shelf = '';

    #[Url]
    public string $status = '';

    /** من زرّ «كتابٌ جديد» في واجهة المكتبة: تُفتح الاستمارةُ مرّةً ثم يُمحى من الرابط. */
    #[Url(except: false)]
    public bool $new = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public $cover = null;

    public ?string $existingCover = null;

    public bool $removeCover = false;

    public ?int $shelfEditingId = null;

    /** @var array<string, mixed> */
    public array $shelfForm = [];

    public $importFile = null;

    /** @var array<string, mixed>|null */
    public ?array $importResult = null;

    public function mount(): void
    {
        $this->requireInstitute();

        if ($this->new && $this->enabled) {
            $this->create();
        }

        $this->new = false;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'shelf', 'status'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function enabled(): bool
    {
        return LibrarySettings::for($this->institute)->enabled();
    }

    #[Computed]
    public function books(): LengthAwarePaginator
    {
        return app(LibraryCatalogQuery::class)->search($this->institute, ['q' => $this->search, 'shelf' => $this->shelf, 'status' => $this->status], 24);
    }

    /**
     * @return Collection<int, LibraryShelf>
     */
    #[Computed]
    public function shelves(): Collection
    {
        return LibraryShelf::query()->where('institute_id', $this->institute->id)->withCount('books')->orderBy('sort_order')->get();
    }

    public function create(): void
    {
        $this->editingId = null;
        $this->form = [
            'code' => app(LibraryCatalogQuery::class)->nextCode($this->institute),
            'title' => '', 'author' => '', 'shelf_uuid' => $this->shelves->first()?->uuid, 'pages' => null,
            'copies' => 1, 'loanable' => true, 'age_min' => null, 'age_max' => null, 'notes' => '',
        ];
        $this->reset('cover', 'existingCover', 'removeCover');
        $this->resetValidation();

        Flux::modal('book-form')->show();
    }

    public function edit(int $id): void
    {
        $book = $this->owned($id);

        $this->editingId = $book->id;
        $this->form = [
            'code' => $book->code, 'title' => $book->title, 'author' => $book->author, 'shelf_uuid' => $book->shelf?->uuid,
            'pages' => $book->pages, 'copies' => $book->copies, 'loanable' => $book->loanable,
            'age_min' => $book->age_min, 'age_max' => $book->age_max, 'notes' => $book->notes,
        ];
        $this->cover = null;
        $this->existingCover = $book->cover_path;
        $this->removeCover = false;
        $this->resetValidation();

        Flux::modal('book-form')->show();
    }

    public function save(): void
    {
        $book = $this->editingId ? $this->owned($this->editingId) : null;

        $rules = collect(LibraryForm::bookRules($this->institute, $book))
            ->mapWithKeys(fn (array $rule, string $key): array => ["form.$key" => array_map(
                fn ($item) => is_string($item) ? str_replace('age_min', 'form.age_min', $item) : $item,
                $rule,
            )])
            ->put('cover', ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:'.ReplaceStoredImage::MAX_KILOBYTES])
            ->all();

        $validated = $this->validate($rules, attributes: [
            'form.code' => 'رمز الكتاب', 'form.title' => 'العنوان', 'form.shelf_uuid' => 'التصنيف', 'cover' => 'الغلاف',
        ]);

        $book = app(SaveLibraryBook::class)->handle($this->institute, $validated['form'], $book);

        $images = app(ReplaceStoredImage::class);

        if ($this->cover !== null) {
            $images->store($book, 'cover_path', 'books', $this->cover);
        } elseif ($this->removeCover) {
            $images->remove($book, 'cover_path');
        }

        $this->reset('cover', 'removeCover');
        unset($this->books, $this->shelves);

        Flux::modal('book-form')->close();
        Flux::toast(variant: 'success', text: "حُفظ «{$book->title}».");
    }

    public function delete(int $id): void
    {
        $book = $this->owned($id);

        if ($book->openLoans()->exists()) {
            Flux::toast(variant: 'danger', text: 'الكتاب مُعارٌ الآن — سجّل إرجاعه قبل حذفه.');

            return;
        }

        $book->delete();
        unset($this->books, $this->shelves);

        Flux::modal('book-form')->close();
        Flux::toast(variant: 'warning', text: 'حُذف الكتاب من الفهرس، وتبقى إعاراتُه في أرشيف قرّائه.');
    }

    public function createShelf(): void
    {
        $this->shelfEditingId = null;
        $this->shelfForm = ['name' => '', 'base_points' => 10, 'color' => '#7D0A0A', 'is_reference' => false];
        $this->resetValidation();

        Flux::modal('shelf-form')->show();
    }

    public function editShelf(int $id): void
    {
        $shelf = LibraryShelf::query()->where('institute_id', $this->institute->id)->findOrFail($id);

        $this->shelfEditingId = $shelf->id;
        $this->shelfForm = ['name' => $shelf->name, 'base_points' => (float) $shelf->base_points, 'color' => $shelf->color ?? '#7D0A0A', 'is_reference' => $shelf->is_reference];
        $this->resetValidation();

        Flux::modal('shelf-form')->show();
    }

    public function saveShelf(): void
    {
        $rules = collect(LibraryForm::shelfRules())->mapWithKeys(fn (array $rule, string $key): array => ["shelfForm.$key" => $rule])->all();
        $validated = $this->validate($rules, attributes: ['shelfForm.name' => 'اسم التصنيف', 'shelfForm.base_points' => 'نقاط الأساس'])['shelfForm'];

        $shelf = $this->shelfEditingId ? LibraryShelf::query()->where('institute_id', $this->institute->id)->findOrFail($this->shelfEditingId) : null;
        app(SaveLibraryShelf::class)->handle($this->institute, $validated, $shelf);

        unset($this->shelves, $this->books);
        Flux::modal('shelf-form')->close();
        Flux::toast(variant: 'success', text: 'حُفظ التصنيف.');
    }

    public function deleteShelf(int $id): void
    {
        $shelf = LibraryShelf::query()->where('institute_id', $this->institute->id)->withCount('books')->findOrFail($id);

        if ($shelf->books_count > 0) {
            $this->addError('shelfForm.name', 'في هذا التصنيف كتبٌ — انقلها إلى تصنيفٍ آخر أولاً.');

            return;
        }

        $shelf->delete();
        unset($this->shelves);
        Flux::modal('shelf-form')->close();
    }

    public function import(): void
    {
        $this->validate(['importFile' => ['required', 'file', 'max:10240', 'mimes:json,csv,txt']], attributes: ['importFile' => 'الملف']);

        try {
            $this->importResult = app(ImportLibraryFile::class)->handle($this->institute, (string) file_get_contents($this->importFile->getRealPath()));
        } catch (RuntimeException $exception) {
            $this->addError('importFile', $exception->getMessage());

            return;
        }

        $this->reset('importFile');
        unset($this->books, $this->shelves);
    }

    public function export(): StreamedResponse
    {
        $csv = ImportLibraryCsv::export($this->institute);

        return response()->streamDownload(fn () => print ($csv), 'library-catalogue-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    private function owned(int $id): LibraryBook
    {
        return LibraryBook::query()->where('institute_id', $this->institute->id)->findOrFail($id);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-library-nav :enabled="$this->enabled" />

    <x-page-header heading="فهرس المكتبة" :subheading="$this->institute?->name">
        @if ($this->enabled)
            <x-slot name="actions">
                <flux:button wire:click="export" icon="arrow-down-tray">تصدير CSV</flux:button>
                <flux:modal.trigger name="import-form"><flux:button icon="arrow-up-tray">استيراد</flux:button></flux:modal.trigger>
                <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-book">إضافة كتاب</flux:button>
            </x-slot>
        @endif
    </x-page-header>


    @if ($this->enabled)
        <div class="flex flex-wrap items-center gap-2" data-test="shelves-bar">
            <button type="button" wire:click="$set('shelf', '')" @class(['nz-tag', 'nz-tag--bronze' => $shelf === ''])>الكل</button>
            @foreach ($this->shelves as $item)
                <span class="inline-flex items-center gap-1">
                    <button type="button" wire:click="$set('shelf', '{{ $item->uuid }}')" @class(['nz-tag', 'nz-tag--bronze' => $shelf === $item->uuid])>
                        <span class="inline-block size-2" style="background: {{ $item->color }}"></span>
                        {{ $item->name }} <span class="latin-numerals">({{ $item->books_count }})</span>
                    </button>
                    <button type="button" wire:click="editShelf({{ $item->id }})" class="text-muted hover:text-ink" aria-label="تعديل التصنيف">
                        <flux:icon icon="pencil" class="size-4" />
                    </button>
                </span>
            @endforeach
            <flux:button wire:click="createShelf" size="sm" variant="ghost" icon="plus" data-test="new-shelf">تصنيف</flux:button>
        </div>

        <div class="grid gap-3 sm:grid-cols-[1fr_14rem]">
            <flux:input wire:model.live.debounce.300ms="search" placeholder="ابحث بالرمز أو العنوان أو المؤلف" icon="magnifying-glass" />
            <flux:select wire:model.live="status">
                <flux:select.option value="">كلّ الحالات</flux:select.option>
                <flux:select.option value="available">متاح للإعارة</flux:select.option>
                <flux:select.option value="loaned">مُعار</flux:select.option>
                <flux:select.option value="internal">للمطالعة داخل المكتبة</flux:select.option>
            </flux:select>
        </div>

        @if ($this->books->isEmpty())
            <div class="rounded-xl border border-line bg-raised p-10 text-center"><flux:text>لا كتبَ مطابقة.</flux:text></div>
        @else
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6" data-test="book-grid">
                @foreach ($this->books as $book)
                    <button type="button" wire:key="book-{{ $book->id }}" wire:click="edit({{ $book->id }})" class="group flex flex-col gap-2 text-start" data-test="book-card">
                        <x-book-cover :book="$book" size="lg" class="w-full! transition group-hover:-translate-y-0.5" />
                        <div class="min-w-0">
                            <div class="truncate font-semibold text-ink">{{ $book->title }}</div>
                            <div class="latin-numerals truncate text-sm text-muted">{{ $book->code }} · {{ $book->author ?: '—' }}</div>
                            @if (! $book->loanable)
                                <span class="nz-tag mt-1">داخل المكتبة</span>
                            @elseif ($book->open_loans_count >= $book->copies)
                                <flux:badge size="sm" color="amber" class="mt-1">مُعار</flux:badge>
                            @else
                                <flux:badge size="sm" color="lime" class="latin-numerals mt-1">متاح {{ $book->copies - $book->open_loans_count }}/{{ $book->copies }}</flux:badge>
                            @endif
                        </div>
                    </button>
                @endforeach
            </div>

            <flux:pagination :paginator="$this->books" />
        @endif

        <flux:modal name="book-form" class="w-full max-w-2xl">
            <form wire:submit="save" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ $editingId ? 'تعديل بيانات الكتاب' : 'إضافة كتاب جديد' }}</flux:heading>

                <div class="grid gap-4 sm:grid-cols-[8rem_1fr]">
                    <flux:input wire:model="form.code" label="الرمز" placeholder="ق1" data-test="book-code" />
                    <flux:input wire:model="form.title" label="العنوان" data-test="book-title" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.author" label="المؤلف" />
                    <flux:select wire:model="form.shelf_uuid" label="التصنيف" data-test="book-shelf">
                        @foreach ($this->shelves as $item)
                            <flux:select.option value="{{ $item->uuid }}">{{ $item->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <div class="grid gap-4 sm:grid-cols-4">
                    <flux:input wire:model="form.pages" type="number" min="0" label="الصفحات" />
                    <flux:input wire:model="form.copies" type="number" min="1" label="النسخ" />
                    <flux:input wire:model="form.age_min" type="number" label="من عمر" />
                    <flux:input wire:model="form.age_max" type="number" label="إلى عمر" />
                </div>
                <flux:checkbox wire:model="form.loanable" label="متاحٌ للإعارة" description="وإلا فللمطالعة داخل المكتبة فقط." />
                <flux:textarea wire:model="form.notes" label="ملاحظات" rows="2" placeholder="مثال: مناسب لمن تجاوزوا 12 سنة" />

                <x-image-upload
                    model="cover"
                    label="صورة الغلاف (اختيارية)"
                    :existing-url="$existingCover && ! $removeCover ? Storage::url($existingCover) : null"
                    size="h-36 w-24"
                    hint="صورةٌ طولية للغلاف — PNG أو JPG أو WebP حتى 2 ميغابايت. وبلا صورةٍ يُرسم غلافٌ بلون التصنيف."
                    wire:key="book-cover-{{ $editingId ?? 'new' }}"
                />
                @if ($existingCover && ! $removeCover && $cover === null)
                    <flux:button wire:click="$set('removeCover', true)" size="sm" variant="ghost" icon="trash" class="self-start">حذف الغلاف</flux:button>
                @endif

                <div class="flex justify-between gap-2">
                    @if ($editingId)
                        <flux:button wire:click="delete({{ $editingId }})" wire:confirm="حذفُ الكتاب من الفهرس؟" variant="danger" icon="trash">حذف</flux:button>
                    @endif
                    <div class="ms-auto flex gap-2">
                        <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" data-test="save-book">حفظ الكتاب</flux:button>
                    </div>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="shelf-form" class="w-full max-w-md">
            <form wire:submit="saveShelf" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ $shelfEditingId ? 'تعديل تصنيف' : 'تصنيف جديد' }}</flux:heading>
                <flux:input wire:model="shelfForm.name" label="الاسم" data-test="shelf-name" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="shelfForm.base_points" type="number" step="0.5" min="0" label="نقاط الأساس" description="تُضرب في معامل مستوى الإنجاز." />
                    <flux:input wire:model="shelfForm.color" type="color" label="لون الغلاف المولَّد" />
                </div>
                <flux:checkbox wire:model="shelfForm.is_reference" label="مرجعيّ (كتبه للمطالعة الداخلية افتراضياً)" />
                <div class="flex justify-between gap-2">
                    @if ($shelfEditingId)
                        <flux:button wire:click="deleteShelf({{ $shelfEditingId }})" wire:confirm="حذف هذا التصنيف من المكتبة؟" variant="danger" icon="trash">حذف</flux:button>
                    @endif
                    <div class="ms-auto flex gap-2">
                        <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" data-test="save-shelf">حفظ</flux:button>
                    </div>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="import-form" class="w-full max-w-lg">
            <form wire:submit="import" class="flex flex-col gap-4">
                <flux:heading size="lg">استيراد إلى المكتبة</flux:heading>
                <flux:text>
                    <b>نسخةُ ملف المكتبة القديم (JSON)</b>: التصنيفاتُ والكتبُ والإعاراتُ بنقاطها، ويُطابَق كلُّ قارئٍ باسمه في طلاب المعهد.
                    أو <b>فهرسٌ CSV</b> من الملف نفسه أو من تطبيق Book Catalogue. وما سبق رمزُه لا يتكرّر.
                </flux:text>
                <flux:input type="file" wire:model="importFile" accept=".json,.csv" data-test="import-file" />
                <flux:error name="importFile" />

                @if ($importResult)
                    <div class="flex flex-col gap-1 rounded-lg bg-success-soft p-3 text-sm text-success" data-test="import-result">
                        <span class="latin-numerals">أُضيف {{ $importResult['books'] }} كتاباً و{{ $importResult['shelves'] }} تصنيفاً{{ isset($importResult['loans']) ? ' و'.$importResult['loans'].' إعارة' : '' }}.</span>
                        @if (! empty($importResult['unmatched']))
                            <span class="text-warning">لم يُطابَق في الطلاب: {{ implode('، ', $importResult['unmatched']) }} — صحّح أسماءهم أو سجّلهم ثم أعد الاستيراد.</span>
                        @endif
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">إغلاق</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="run-import">استيراد</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
