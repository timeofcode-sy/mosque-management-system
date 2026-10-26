<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\CourseCircle;
use App\Models\JuzExam;
use App\Queries\JuzExamQuery;
use App\Support\SabrSettings;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * سجلُّ السبر في المعهد كلِّه: ما يكتبه الأساتذةُ من تبويب «الاختبارات» في تطبيقهم، مقروءاً هنا
 * بالطالب والحلقة والجزء والنتيجة. وسجلُّ الطالب الواحد في ملفّه أيضاً.
 */
new #[Title('الاختبارات')] class extends Component {
    use InteractsWithInstitute, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $circle = '';

    #[Url]
    public string $juz = '';

    #[Url]
    public string $result = '';

    public function mount(): void
    {
        $this->requireInstitute();
    }

    /**
     * @return LengthAwarePaginator<int, JuzExam>
     */
    #[Computed]
    public function exams(): LengthAwarePaginator
    {
        if ($this->institute === null) {
            return new Paginator([], 0, 20);
        }

        return app(JuzExamQuery::class)->paginate($this->institute, [
            'search' => $this->search,
            'circle' => $this->circle,
            'juz' => $this->juz,
            'result' => $this->result,
        ]);
    }

    /**
     * @return array{total: int, passed: int}
     */
    #[Computed]
    public function totals(): array
    {
        return $this->institute === null
            ? ['total' => 0, 'passed' => 0]
            : app(JuzExamQuery::class)->totals($this->institute);
    }

    #[Computed]
    public function sabr(): SabrSettings
    {
        return SabrSettings::for($this->institute);
    }

    /**
     * حلقاتُ الدورة الجارية لمرشّح الحلقة.
     *
     * @return Collection<int, CourseCircle>
     */
    #[Computed]
    public function circles(): Collection
    {
        if ($this->currentCourse === null) {
            return new Collection;
        }

        return CourseCircle::query()
            ->where('course_id', $this->currentCourse->id)
            ->with('circle', 'shift')
            ->get()
            ->sortBy(fn (CourseCircle $courseCircle): string => (string) $courseCircle->circle?->name)
            ->values();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'circle', 'juz', 'result'], true)) {
            $this->resetPage();
        }
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الاختبارات" :subheading="$this->institute?->name" />

    @php($totals = $this->totals)
    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card label="مجموع الاختبارات" :value="$totals['total']" />
        <x-stat-card label="ناجح" :value="$totals['passed']" tone="ink" />
        <x-stat-card
            label="نسبة النجاح"
            :value="$totals['total'] === 0 ? '—' : round($totals['passed'] * 100 / $totals['total']).'%'"
            :hint="'علامة النجاح '.$this->sabr->passMark().' من 100'"
            tone="gold"
        />
    </div>

    <div class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-raised p-4">
        <flux:input wire:model.live.debounce.300ms="search" label="بحث" placeholder="اسم الطالب أو رقم المعرف" class="max-w-64" icon="magnifying-glass" />

        <flux:select wire:model.live="circle" label="الحلقة" class="max-w-56" data-test="exam-circle-filter">
            <flux:select.option value="">كل الحلقات</flux:select.option>
            @foreach ($this->circles as $courseCircle)
                <flux:select.option :value="$courseCircle->id">{{ $courseCircle->circle?->name }} · {{ $courseCircle->shift?->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="juz" label="الجزء" class="max-w-36" data-test="exam-juz-filter">
            <flux:select.option value="">كل الأجزاء</flux:select.option>
            @foreach (range(1, 30) as $number)
                <flux:select.option :value="$number">الجزء {{ $number }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="result" label="النتيجة" class="max-w-40" data-test="exam-result-filter">
            <flux:select.option value="">الكل</flux:select.option>
            <flux:select.option value="passed">ناجح</flux:select.option>
            <flux:select.option value="failed">لم ينجح</flux:select.option>
        </flux:select>
    </div>

    <div class="rounded-xl border border-line bg-raised" data-test="exams-table">
        @if ($this->exams->isEmpty())
            <flux:text class="p-6 text-center">لا اختباراتَ مطابقة.</flux:text>
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>التاريخ</flux:table.column>
                    <flux:table.column>الطالب</flux:table.column>
                    <flux:table.column>الجزء</flux:table.column>
                    <flux:table.column>العلامة</flux:table.column>
                    <flux:table.column>الحلقة</flux:table.column>
                    <flux:table.column>الأستاذ</flux:table.column>
                    <flux:table.column>ملاحظات</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->exams as $exam)
                        @php($passed = $this->sabr->passed($exam->score))
                        <flux:table.row :key="$exam->id">
                            <flux:table.cell class="latin-numerals">{{ $exam->examined_on->toDateString() }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($exam->student && auth()->user()->can('students.manage'))
                                    <flux:link :href="route('students.show', $exam->student)" wire:navigate>{{ $exam->student->full_name }}</flux:link>
                                @else
                                    {{ $exam->student?->full_name ?? '—' }}
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $exam->juz }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$passed ? 'green' : 'red'" class="latin-numerals">{{ $exam->score }} · {{ $passed ? 'ناجح' : 'لم ينجح' }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>{{ $exam->courseCircle?->circle?->name ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $exam->teacher?->display_name ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $exam->notes ?: '—' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            <flux:pagination :paginator="$this->exams" />
        @endif
    </div>
</div>
