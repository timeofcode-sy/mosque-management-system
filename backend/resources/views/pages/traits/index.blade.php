<?php

use App\Actions\ReorderRecords;
use App\Actions\SavePersonalTrait;
use App\Concerns\InteractsWithInstitute;
use App\Enums\TraitPolarity;
use App\Models\PersonalTrait;
use App\Queries\InstituteCatalogQuery;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * الصفات الشخصية والسلوكية في قسمين: العامّةُ المشتركة بين المعاهد يكتبها المشرفُ الأعلى والمبرمجُ
 * ومشرفُ المعاهد، وصفاتُ المعهد يكتبها مديرُه. والترتيبُ بالسحب داخل كل قسم.
 */
new #[Title('الصفات')] class extends Component {
    use InteractsWithInstitute;

    public ?int $editingId = null;

    public string $name = '';

    public string $polarity = 'positive';

    /** نطاقُ الصفة الجديدة: «global» أو «institute» — يختاره من يكتب العامّة، ولغيره صفاتُ المعهد وحدها. */
    public string $scope = '';

    public bool $is_active = true;

    public function mount(): void
    {
        $this->requireInstitute();
    }

    /**
     * @return Collection<int, PersonalTrait>
     */
    #[Computed]
    public function personalTraits(): Collection
    {
        return app(InstituteCatalogQuery::class)->personalTraits($this->institute);
    }

    /**
     * @return Collection<int, PersonalTrait>
     */
    #[Computed]
    public function globalTraits(): Collection
    {
        return $this->personalTraits->whereNull('institute_id')->values();
    }

    /**
     * @return Collection<int, PersonalTrait>
     */
    #[Computed]
    public function ownTraits(): Collection
    {
        return $this->personalTraits->whereNotNull('institute_id')->values();
    }

    #[Computed]
    public function managesGlobal(): bool
    {
        return (bool) auth()->user()?->managesGlobalTraits();
    }

    private function mayWrite(PersonalTrait $personalTrait): bool
    {
        if ($personalTrait->institute_id === null) {
            return $this->managesGlobal;
        }

        return $personalTrait->institute_id === $this->institute?->id;
    }

    private function refuse(): void
    {
        Flux::toast(variant: 'danger', text: 'الصفات العامّة يكتبها المشرف الأعلى أو مشرف المعاهد.');
    }

    public function create(): void
    {
        $this->reset('editingId', 'name');
        $this->polarity = TraitPolarity::Positive->value;
        $this->scope = $this->managesGlobal ? '' : 'institute';
        $this->is_active = true;
        $this->resetValidation();

        Flux::modal('trait-form')->show();
    }

    public function edit(PersonalTrait $personalTrait): void
    {
        if (! $this->mayWrite($personalTrait)) {
            $this->refuse();

            return;
        }

        $this->editingId = $personalTrait->id;
        $this->name = $personalTrait->name;
        $this->polarity = $personalTrait->polarity->value;
        $this->scope = $personalTrait->institute_id === null ? 'global' : 'institute';
        $this->is_active = $personalTrait->is_active;
        $this->resetValidation();

        Flux::modal('trait-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'polarity' => ['required', Rule::enum(TraitPolarity::class)],
            'scope' => ['required', Rule::in($this->managesGlobal ? ['global', 'institute'] : ['institute'])],
            'is_active' => ['boolean'],
        ], attributes: ['name' => 'اسم الصفة', 'scope' => 'النطاق']);

        $existing = $this->editingId === null ? null : PersonalTrait::findOrFail($this->editingId);

        if ($existing !== null && ! $this->mayWrite($existing)) {
            $this->refuse();

            return;
        }

        $global = $validated['scope'] === 'global';
        $attributes = collect($validated)->except('scope')->all();

        // الكتابةُ نفسُها في برنامج الإدارة (`/admin/traits`). والجديدةُ في آخر قسمها؛ ويُعاد ترتيبُها بالسحب.
        app(SavePersonalTrait::class)->handle(
            $this->institute,
            $existing === null ? [...$attributes, 'sort_order' => ($global ? $this->globalTraits : $this->ownTraits)->count()] : $attributes,
            $existing,
            $global,
        );

        unset($this->personalTraits, $this->globalTraits, $this->ownTraits);
        Flux::modal('trait-form')->close();
        Flux::toast(variant: 'success', text: 'حُفظت الصفة.');
    }

    /** السحبُ والإفلات بين صفات المعهد. */
    public function reorder(string $key, int $position): void
    {
        app(ReorderRecords::class)->handle($this->ownTraits, $key, $position);

        unset($this->personalTraits, $this->globalTraits, $this->ownTraits);
    }

    /** السحبُ والإفلات بين الصفات العامّة — لمن يكتبها وحده. */
    public function reorderGlobal(string $key, int $position): void
    {
        if (! $this->managesGlobal) {
            $this->refuse();

            return;
        }

        app(ReorderRecords::class)->handle($this->globalTraits, $key, $position);

        unset($this->personalTraits, $this->globalTraits, $this->ownTraits);
    }

    public function delete(PersonalTrait $personalTrait): void
    {
        if (! $this->mayWrite($personalTrait)) {
            $this->refuse();

            return;
        }

        try {
            app(SavePersonalTrait::class)->delete($personalTrait);
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->personalTraits, $this->globalTraits, $this->ownTraits);
        Flux::toast(variant: 'success', text: 'حُذفت الصفة.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الصفات الشخصية والسلوكية" subheading="الصفات العامّة مشتركة بين المعاهد — وصفات المعهد خاصّة به">
        <x-slot name="actions">
            <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-trait">صفة جديدة</flux:button>
        </x-slot>
    </x-page-header>

    @foreach ([
        ['heading' => 'الصفات العامّة', 'hint' => 'تظهر في كل المعاهد', 'rows' => $this->globalTraits, 'writable' => $this->managesGlobal, 'sort' => 'reorderGlobal', 'test' => 'global-traits'],
        ['heading' => 'صفات المعهد', 'hint' => 'خاصّة بهذا المعهد', 'rows' => $this->ownTraits, 'writable' => true, 'sort' => 'reorder', 'test' => 'institute-traits'],
    ] as $section)
        <div class="rounded-xl border border-line bg-raised" wire:key="{{ $section['test'] }}" data-test="{{ $section['test'] }}">
            <div class="flex items-baseline gap-2 border-b border-line p-4">
                <flux:heading size="lg">{{ $section['heading'] }}</flux:heading>
                <flux:text size="sm">{{ $section['hint'] }}</flux:text>
            </div>

            @if ($section['rows']->isEmpty())
                <flux:text class="p-6 text-center">لا صفات بعد.</flux:text>
            @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column class="w-10"></flux:table.column>
                        <flux:table.column>الصفة</flux:table.column>
                        <flux:table.column>الاتجاه</flux:table.column>
                        <flux:table.column>الطلاب</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows :wire:sort="$section['writable'] ? $section['sort'] : null">
                        @foreach ($section['rows'] as $personalTrait)
                            <flux:table.row :key="$personalTrait->id" :wire:sort:item="$section['writable'] ? $personalTrait->uuid : null">
                                @if ($section['writable'])
                                    <x-sort-handle />
                                @else
                                    <flux:table.cell class="w-10"></flux:table.cell>
                                @endif
                                <flux:table.cell>{{ $personalTrait->name }}</flux:table.cell>
                                <flux:table.cell>{{ $personalTrait->polarity->label() }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $personalTrait->students_count }}</flux:table.cell>
                                <flux:table.cell>
                                    @if ($section['writable'])
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button icon="ellipsis-horizontal" size="sm" variant="subtle" />
                                            <flux:menu>
                                                <flux:menu.item wire:click="edit('{{ $personalTrait->uuid }}')" icon="pencil">تعديل</flux:menu.item>
                                                <flux:menu.separator />
                                                <flux:menu.item wire:click="delete('{{ $personalTrait->uuid }}')" wire:confirm="حذف هذه الصفة نهائياً؟" icon="trash" variant="danger">حذف</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </div>
    @endforeach

    <flux:modal name="trait-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'تعديل الصفة' : 'صفة جديدة' }}</flux:heading>

            <flux:input wire:model="name" label="اسم الصفة" required />

            <flux:select wire:model="polarity" label="الاتجاه">
                @foreach (TraitPolarity::options() as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($this->managesGlobal && $editingId === null)
                <flux:select wire:model="scope" label="النطاق" placeholder="اختر النطاق" data-test="trait-scope">
                    <flux:select.option value="global">عامّة لكل المعاهد</flux:select.option>
                    <flux:select.option value="institute">خاصّة بهذا المعهد</flux:select.option>
                </flux:select>
            @endif

            <flux:switch wire:model="is_active" label="صفة فعّالة" />

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="save-trait">حفظ</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>
</div>
