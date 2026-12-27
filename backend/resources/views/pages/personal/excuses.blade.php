<?php

use App\Actions\SubmitAbsenceExcuse;
use App\Concerns\InteractsWithInstitute;
use App\Enums\ExcuseStatus;
use App\Models\AbsenceExcuse;
use App\Models\Guardian;
use App\Models\Student;
use App\Queries\GuardianChildrenQuery;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * أعذارُ أبناء وليّ الأمر وتقديمُ عذرٍ جديد — نظيرُ شاشتَي التطبيق، بالقواعد نفسِها (`GuardianController`).
 */
new #[Title('أعذار الغياب')] class extends Component {
    use InteractsWithInstitute;

    public string $childUuid = '';

    public string $from_date = '';

    public string $to_date = '';

    public string $reason = '';

    public function mount(): void
    {
        $this->guardian();
    }

    private function guardian(): Guardian
    {
        return auth()->user()->guardian ?? abort(404);
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function children(): Collection
    {
        return app(GuardianChildrenQuery::class)->children($this->guardian());
    }

    /**
     * @return Collection<int, AbsenceExcuse>
     */
    #[Computed]
    public function excuses(): Collection
    {
        return app(GuardianChildrenQuery::class)->excuses($this->guardian());
    }

    public function create(): void
    {
        $this->reset('reason');
        $this->resetValidation();
        $this->from_date = $this->to_date = today()->toDateString();
        $this->childUuid = (string) ($this->children->count() === 1 ? $this->children->first()->uuid : '');

        Flux::modal('new-excuse')->show();
    }

    public function save(SubmitAbsenceExcuse $submit): void
    {
        $validated = $this->validate([
            'childUuid' => ['required', 'uuid'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'max:500'],
        ], ['to_date.after_or_equal' => 'نهايةُ العذر لا تسبق بدايتَه.'], attributes: ['childUuid' => 'الابن', 'from_date' => 'من تاريخ', 'to_date' => 'إلى تاريخ', 'reason' => 'السبب']);

        $child = app(GuardianChildrenQuery::class)->child($this->guardian(), $validated['childUuid']);

        $submit->handle($child, $validated, auth()->user());

        unset($this->excuses);
        Flux::modal('new-excuse')->close();
        Flux::toast(variant: 'success', text: 'وصل العذر إلى إدارة المعهد، وتظهر نتيجتُه هنا.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="أعذار الغياب" :subheading="$this->institute?->name">
        <x-slot name="actions">
            @if ($this->children->isNotEmpty())
                <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-excuse">عذر جديد</flux:button>
            @endif
        </x-slot>
    </x-page-header>

    <div class="rounded-xl border border-line bg-raised">
        @forelse ($this->excuses as $excuse)
            <div class="flex flex-col gap-1 border-b border-line p-4 last:border-0" wire:key="excuse-{{ $excuse->id }}">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold">{{ $excuse->student?->full_name }}</span>
                    <flux:badge size="sm" :color="match ($excuse->status) {
                        ExcuseStatus::Approved => 'green',
                        ExcuseStatus::Rejected => 'red',
                        ExcuseStatus::Pending => 'amber',
                    }">{{ $excuse->status->label() }}</flux:badge>
                    <flux:text size="sm" class="latin-numerals ms-auto">{{ $excuse->from_date->toDateString() }}{{ $excuse->to_date->equalTo($excuse->from_date) ? '' : ' إلى '.$excuse->to_date->toDateString() }}</flux:text>
                </div>
                <p>{{ $excuse->reason }}</p>
                @if ($excuse->review_note)
                    <flux:text size="sm">ردّ الإدارة: {{ $excuse->review_note }}</flux:text>
                @endif
            </div>
        @empty
            <flux:text class="p-6 text-center">لم يُقدَّم عذر بعد.</flux:text>
        @endforelse
    </div>

    <flux:modal name="new-excuse" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">عذر غياب جديد</flux:heading>

            <flux:select wire:model="childUuid" label="الابن">
                <flux:select.option value="">اختر</flux:select.option>
                @foreach ($this->children as $child)
                    <flux:select.option :value="$child->uuid">{{ $child->full_name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="date" wire:model="from_date" label="من تاريخ" class="latin-numerals" />
                <flux:input type="date" wire:model="to_date" label="إلى تاريخ" class="latin-numerals" />
            </div>

            <flux:textarea wire:model="reason" label="السبب" rows="3" maxlength="500" placeholder="سفر عائلي، موعد طبي، ظرف عائلي" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="save-excuse">إرسال</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
