<?php

use App\Actions\ReturnLibraryBook;
use App\Concerns\InteractsWithInstitute;
use App\Enums\ReadingLevel;
use App\Models\LibraryLoan;
use App\Support\LibrarySettings;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * أرشيفُ الإعارات — م.10.3: ما أُرجع بمستواه ونقاطه، وتصحيحُ تقييمٍ أخطأ فيه أمينُ المكتبة (يعيد
 * حسابَ نقاط تلك الإعارة وحدها)، وإلغاءُ إعارةٍ سُجّلت خطأً.
 */
new #[Title('أرشيف الإعارات')] class extends Component {
    use InteractsWithInstitute, WithPagination;

    public string $search = '';

    public ?int $correctingId = null;

    public string $level = 'read';

    public bool $onTime = true;

    public string $notes = '';

    public function mount(): void
    {
        $this->requireInstitute();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function enabled(): bool
    {
        return LibrarySettings::for($this->institute)->enabled();
    }

    #[Computed]
    public function loans(): LengthAwarePaginator
    {
        $q = trim($this->search);

        return LibraryLoan::query()
            ->returned()
            ->whereHas('student', fn ($query) => $query->where('institute_id', $this->institute->id))
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereHas('book', fn ($book) => $book->where('title', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"))
                ->orWhereHas('student', fn ($student) => $student->where('first_name', 'like', "%{$q}%")->orWhere('family_name', 'like', "%{$q}%"))))
            ->with(['book.shelf', 'student'])
            ->orderByDesc('returned_on')
            ->orderByDesc('id')
            ->paginate(25);
    }

    public function correct(int $id): void
    {
        $loan = $this->owned($id);

        $this->correctingId = $loan->id;
        $this->level = $loan->level?->value ?? 'read';
        $this->onTime = $loan->on_time;
        $this->notes = (string) $loan->notes;

        Flux::modal('correct-form')->show();
    }

    public function saveCorrection(): void
    {
        $this->validate(['level' => ['required', 'in:'.implode(',', array_column(ReadingLevel::cases(), 'value'))]]);

        app(ReturnLibraryBook::class)->correct($this->owned($this->correctingId), ['level' => $this->level, 'on_time' => $this->onTime, 'notes' => $this->notes]);

        unset($this->loans);
        Flux::modal('correct-form')->close();
        Flux::toast(variant: 'success', text: 'صُحّح التقييم وأُعيد حسابُ نقاط الإعارة.');
    }

    public function cancel(int $id): void
    {
        $this->owned($id)->delete();

        unset($this->loans);
        Flux::modal('correct-form')->close();
        Flux::toast(variant: 'warning', text: 'أُلغيت الإعارة وسقطت نقاطها من مجموع الطالب.');
    }

    private function owned(?int $id): LibraryLoan
    {
        return LibraryLoan::query()->whereHas('student', fn ($query) => $query->where('institute_id', $this->institute->id))->findOrFail($id);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="أرشيف الإعارات" :subheading="$this->institute?->name" />

    <x-library-tabs :enabled="$this->enabled" />

    @if ($this->enabled)
        <flux:input wire:model.live.debounce.300ms="search" placeholder="ابحث بالكتاب أو الطالب" icon="magnifying-glass" class="max-w-sm" />

        <flux:table :paginate="$this->loans">
            <flux:table.columns>
                <flux:table.column>الكتاب</flux:table.column>
                <flux:table.column>الطالب</flux:table.column>
                <flux:table.column>الإعارة</flux:table.column>
                <flux:table.column>الإرجاع</flux:table.column>
                <flux:table.column>الإنجاز</flux:table.column>
                <flux:table.column>النقاط</flux:table.column>
                <flux:table.column>ملاحظات</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->loans as $loan)
                    <flux:table.row :key="'history-'.$loan->id">
                        <flux:table.cell>[{{ $loan->book?->code }}] {{ $loan->book?->title }}</flux:table.cell>
                        <flux:table.cell>{{ $loan->student?->full_name }}</flux:table.cell>
                        <flux:table.cell class="latin-numerals">{{ $loan->loaned_on->toDateString() }}</flux:table.cell>
                        <flux:table.cell class="latin-numerals">{{ $loan->returned_on->toDateString() }} @unless ($loan->on_time) <flux:badge size="sm" color="red">متأخر</flux:badge> @endunless</flux:table.cell>
                        <flux:table.cell>{{ $loan->level?->label() }}</flux:table.cell>
                        <flux:table.cell><span class="latin-numerals nz-tag nz-tag--bronze">+{{ (float) $loan->points }}</span></flux:table.cell>
                        <flux:table.cell class="text-sm text-muted">{{ $loan->notes ?: '—' }}</flux:table.cell>
                        <flux:table.cell><flux:button wire:click="correct({{ $loan->id }})" size="sm" variant="ghost" icon="pencil">تصحيح</flux:button></flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="8" class="text-center text-muted">لا إعاراتٍ مُرجَعة بعد.</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <flux:modal name="correct-form" class="w-full max-w-md">
            <form wire:submit="saveCorrection" class="flex flex-col gap-4">
                <flux:heading size="lg">تصحيح التقييم</flux:heading>
                <flux:radio.group wire:model="level" label="مستوى الإنجاز">
                    @foreach (ReadingLevel::cases() as $option)
                        <flux:radio value="{{ $option->value }}" label="{{ $option->label() }}" />
                    @endforeach
                </flux:radio.group>
                <flux:checkbox wire:model="onTime" label="التزم بموعد الإرجاع" />
                <flux:input wire:model="notes" label="ملاحظات" />
                <div class="flex justify-between gap-2">
                    <flux:button wire:click="cancel({{ $correctingId ?? 0 }})" wire:confirm="إلغاءُ الإعارة كلّها؟ تسقط نقاطها." variant="danger" icon="trash">إلغاء الإعارة</flux:button>
                    <div class="flex gap-2">
                        <flux:modal.close><flux:button variant="ghost">إغلاق</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" data-test="save-correction">حفظ</flux:button>
                    </div>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
