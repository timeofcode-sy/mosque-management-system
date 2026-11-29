<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\Lesson;
use App\Models\LessonCategory;
use App\Queries\LessonReportQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * ✅ م.12.2 — تقاريرُ الدروس الجماعية: درسٌ أو تصنيفٌ أو كلُّ الدروس في مدّة، بالمواعيد ونسبة حضور كلّ طالب، وطباعتُه.
 */
new #[Title('تقارير الدروس الجماعية')] class extends Component {
    use InteractsWithInstitute;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $lesson = '';

    #[Url]
    public string $category = '';

    public function mount(): void
    {
        $this->requireInstitute();
        $this->from = $this->from ?: Carbon::today()->startOfMonth()->toDateString();
        $this->to = $this->to ?: Carbon::today()->toDateString();
    }

    /**
     * @return Collection<int, Lesson>
     */
    #[Computed]
    public function lessons(): Collection
    {
        return Lesson::query()->where('institute_id', $this->institute->id)->orderBy('title')->get();
    }

    /**
     * @return Collection<int, LessonCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return LessonCategory::query()->where('institute_id', $this->institute->id)->orderBy('sort_order')->get();
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        $lessonId = $this->lessons->firstWhere('id', (int) $this->lesson)?->id;
        $categoryId = $this->categories->firstWhere('id', (int) $this->category)?->id;

        return app(LessonReportQuery::class)->build($this->institute, $this->validDate($this->from), $this->validDate($this->to), $lessonId, $categoryId);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function printQuery(): array
    {
        return array_filter([
            'from' => $this->validDate($this->from), 'to' => $this->validDate($this->to),
            'lesson' => $this->lesson, 'category' => $this->category,
        ]);
    }

    private function validDate(string $value): string
    {
        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return Carbon::today()->toDateString();
        }
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="تقارير الدروس الجماعية" :subheading="$this->institute?->name">
        <x-slot name="actions">
            <flux:button :href="route('lessons.index')" variant="ghost" icon="arrow-uturn-right" wire:navigate>الدروس</flux:button>
            <flux:button :href="route('lessons.print', $this->printQuery)" target="_blank" variant="primary" icon="printer" data-test="print-lesson-report">طباعة</flux:button>
        </x-slot>
    </x-page-header>

    <div class="grid gap-3 rounded-2xl border border-line bg-raised p-4 sm:grid-cols-4">
        <flux:input wire:model.live="from" type="date" label="من" />
        <flux:input wire:model.live="to" type="date" label="إلى" />
        <flux:select wire:model.live="category" label="التصنيف">
            <flux:select.option value="">كل التصنيفات</flux:select.option>
            @foreach ($this->categories as $item)
                <flux:select.option value="{{ $item->id }}">{{ $item->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="lesson" label="الدرس">
            <flux:select.option value="">كل الدروس</flux:select.option>
            @foreach ($this->lessons as $item)
                <flux:select.option value="{{ $item->id }}">{{ $item->title }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-6">
        @foreach (['sessions' => 'المواعيد', 'students' => 'الطلاب', 'present' => 'حاضر', 'late' => 'متأخر', 'excused' => 'معذور', 'absent' => 'غائب'] as $key => $label)
            <div class="rounded-xl border border-line bg-raised p-3 text-center">
                <p class="latin-numerals font-display text-2xl">{{ $this->report['totals'][$key] }}</p>
                <p class="text-xs text-muted">{{ $label }}</p>
            </div>
        @endforeach
    </div>

    @if ($this->report['students']->isEmpty())
        <div class="rounded-xl border border-line bg-raised p-8 text-center"><flux:text>لا حضورَ مسجَّلاً في هذه المدّة.</flux:text></div>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>الطالب</flux:table.column>
                <flux:table.column>الحلقة</flux:table.column>
                <flux:table.column>حاضر</flux:table.column>
                <flux:table.column>متأخر</flux:table.column>
                <flux:table.column>معذور</flux:table.column>
                <flux:table.column>غائب</flux:table.column>
                <flux:table.column>النسبة</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->report['students'] as $row)
                    <flux:table.row :key="'s-'.$row['student_id']">
                        <flux:table.cell>{{ $row['name'] }}</flux:table.cell>
                        <flux:table.cell>{{ $row['circle'] }}</flux:table.cell>
                        <flux:table.cell class="latin-numerals">{{ $row['present'] }}</flux:table.cell>
                        <flux:table.cell class="latin-numerals">{{ $row['late'] }}</flux:table.cell>
                        <flux:table.cell class="latin-numerals">{{ $row['excused'] }}</flux:table.cell>
                        <flux:table.cell class="latin-numerals">{{ $row['absent'] }}</flux:table.cell>
                        <flux:table.cell class="latin-numerals font-semibold">{{ $row['rate'] }}%</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
