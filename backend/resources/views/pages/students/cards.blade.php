<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\Circle;
use App\Queries\StudentCardsQuery;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * ✅ م.12.2 — بطاقاتُ الطلاب ذات رمز QR: يختار المديرُ أو المشرفُ حلقةً (أو المعهد كلّه)، ويُبقي من يشاء، ثم يفتح
 * صفحةَ الطباعة. والرمزُ يُمسح في تطبيق «نزلاً» لتسجيل الحضور في الدروس الجماعية.
 */
new #[Title('بطاقات الطلاب')] class extends Component {
    use InteractsWithInstitute;

    #[Url]
    public string $circle = '';

    /** @var list<string> */
    public array $selected = [];

    public function mount(): void
    {
        $this->requireInstitute();
        $this->selectAll();
    }

    public function updatedCircle(): void
    {
        unset($this->rows);
        $this->selectAll();
    }

    public function selectAll(): void
    {
        $this->selected = $this->rows->map(fn (array $row) => (string) $row['student']->id)->all();
    }

    public function selectNone(): void
    {
        $this->selected = [];
    }

    /**
     * @return Collection<int, Circle>
     */
    #[Computed]
    public function circles(): Collection
    {
        return Circle::query()->where('institute_id', $this->institute->id)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, array{student: \App\Models\Student, circle: string|null, circle_id: int|null}>
     */
    #[Computed]
    public function rows(): Collection
    {
        return app(StudentCardsQuery::class)->rows($this->institute, $this->circle !== '' ? (int) $this->circle : null);
    }

    #[Computed]
    public function printUrl(): string
    {
        return route('student-cards.print', array_filter([
            'circle' => $this->circle,
            'students' => implode(',', $this->selected),
        ]));
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="بطاقات الطلاب" subheading="وجهٌ ببيانات الطالب وظهرٌ برمز QR. اطبع على الوجهين بقلب الورقة على الحافة الطويلة">
        <x-slot name="actions">
            <flux:button :href="$this->printUrl" target="_blank" variant="primary" icon="printer" :disabled="$selected === []" data-test="print-student-cards">
                طباعة {{ count($selected) }} بطاقة
            </flux:button>
        </x-slot>
    </x-page-header>

    <div class="flex flex-wrap items-end gap-3 rounded-2xl border border-line bg-raised p-4">
        <flux:select wire:model.live="circle" label="الحلقة" class="max-w-64">
            <flux:select.option value="">كل الحلقات</flux:select.option>
            @foreach ($this->circles as $item)
                <flux:select.option value="{{ $item->id }}">{{ $item->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:button wire:click="selectAll" variant="ghost" size="sm">تحديد الكل</flux:button>
        <flux:button wire:click="selectNone" variant="ghost" size="sm">إلغاء التحديد</flux:button>
        <flux:text class="ms-auto">عشرُ بطاقاتٍ في كل ورقة، وجهٌ وظهر، بقلب الورقة على الحافة الطويلة. وتُفتح الطباعةُ على دفعاتٍ من 50 طالباً.</flux:text>
    </div>

    @if ($this->rows->isEmpty())
        <div class="rounded-xl border border-line bg-raised p-8 text-center"><flux:text>لا طلاب نشطين في هذا الاختيار.</flux:text></div>
    @else
        <flux:checkbox.group wire:model.live="selected">
            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->rows as $row)
                    <label wire:key="card-{{ $row['student']->id }}" class="flex items-center gap-3 rounded-xl border border-line bg-raised px-3 py-2">
                        <flux:checkbox value="{{ $row['student']->id }}" />
                        <span class="flex-1">{{ $row['student']->full_name }}</span>
                        <span class="text-xs text-muted">{{ $row['circle'] ?? 'بلا حلقة' }}</span>
                    </label>
                @endforeach
            </div>
        </flux:checkbox.group>
    @endif
</div>
