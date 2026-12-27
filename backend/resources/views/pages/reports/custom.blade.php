<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\CourseCircle;
use App\Models\Shift;
use App\Queries\AttendanceBoardQuery;
use App\Queries\ReportQuery;
use App\Support\DateRange;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * 🔄 1.1.0 — التقريرُ المخصّص: الكيان × النوع × المدى × الترتيب × التجميع، ومرشّحا الدوام والحلقة.
 *
 * المحرّكُ نفسُه الذي يقرؤه برنامجُ الإدارة (`ReportQuery`، `GET /admin/reports`)، فالرقمُ واحدٌ في الطرفين.
 */
new #[Title('تقرير مخصّص')] class extends Component {
    use InteractsWithInstitute;

    #[Url]
    public string $entity = ReportQuery::ENTITY_STUDENTS;

    #[Url]
    public string $type = ReportQuery::TYPE_ATTENDANCE;

    #[Url]
    public string $range = DateRange::WEEK;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $sort = 'desc';

    #[Url]
    public string $group = ReportQuery::GROUP_INSTITUTE;

    #[Url]
    public string $shiftId = '';

    #[Url]
    public string $courseCircleId = '';

    public function mount(): void
    {
        $this->requireInstitute();
    }

    /**
     * @return Collection<int, Shift>
     */
    #[Computed]
    public function shifts(): Collection
    {
        return app(AttendanceBoardQuery::class)->shifts($this->currentCourse);
    }

    /**
     * @return Collection<int, CourseCircle>
     */
    #[Computed]
    public function courseCircles(): Collection
    {
        if ($this->currentCourse === null) {
            return new Collection;
        }

        return $this->currentCourse->courseCircles()
            ->with('circle')
            ->when($this->ownCircleIds !== null, fn ($query) => $query->whereKey($this->ownCircleIds))
            ->when($this->shiftId !== '', fn ($query) => $query->where('shift_id', (int) $this->shiftId))
            ->get()
            ->sortBy(fn (CourseCircle $courseCircle) => $courseCircle->circle->name)
            ->values();
    }

    public function updatedShiftId(): void
    {
        $this->courseCircleId = '';
    }

    #[Computed]
    public function dateRange(): DateRange
    {
        return DateRange::make($this->range, $this->currentCourse, $this->from ?: null, $this->to ?: null);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        return app(ReportQuery::class)->run($this->currentCourse, $this->dateRange, $this->criteria());
    }

    /**
     * @return array<string, mixed>
     */
    public function criteria(): array
    {
        return [
            'entity' => $this->entity,
            'type' => $this->type,
            'sort' => $this->sort,
            'group' => $this->group,
            'only' => $this->ownCircleIds,
            'shift_id' => $this->shiftId !== '' ? (int) $this->shiftId : null,
            'course_circle_id' => $this->courseCircleId !== '' ? (int) $this->courseCircleId : null,
        ];
    }

    /**
     * معاييرُ الصفحة كما تُرسل إلى صفحة الطباعة.
     *
     * @return array<string, string>
     */
    public function printQuery(): array
    {
        return array_filter([
            'entity' => $this->entity, 'type' => $this->type, 'range' => $this->range,
            'from' => $this->from, 'to' => $this->to, 'sort' => $this->sort, 'group' => $this->group,
            'shift' => $this->shiftId, 'circle' => $this->courseCircleId,
        ], fn ($value) => $value !== '');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="تقرير مخصّص" :subheading="$this->currentCourse?->name">
        <x-slot name="actions">
            <flux:button :href="route('reports.index')" wire:navigate icon="arrow-uturn-right" variant="ghost">التقارير اليومية</flux:button>
        </x-slot>
    </x-page-header>

    @if ($this->currentCourse === null)
        <flux:callout icon="calendar-days" variant="warning">
            <flux:callout.heading>لا توجد دورة جارية</flux:callout.heading>
            <flux:callout.text>فعّل دورة لتظهر التقارير.</flux:callout.text>
        </flux:callout>
    @else
        <div class="grid gap-3 rounded-xl border border-line bg-raised p-4 sm:grid-cols-2 lg:grid-cols-4">
            <flux:select wire:model.live="entity" label="الكيان" data-test="custom-entity">
                @foreach (ReportQuery::entities() as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="type" label="نوع التقرير" data-test="custom-type">
                @foreach (ReportQuery::types() as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="range" label="المدّة" data-test="custom-range">
                @foreach (DateRange::options() as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="sort" label="الترتيب" data-test="custom-sort">
                @foreach (ReportQuery::sorts() as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($this->range === DateRange::CUSTOM)
                <flux:input type="date" wire:model.live="from" label="من" class="latin-numerals" />
                <flux:input type="date" wire:model.live="to" label="إلى" class="latin-numerals" />
            @endif

            @if ($this->entity === ReportQuery::ENTITY_STUDENTS)
                <flux:select wire:model.live="group" label="التجميع" data-test="custom-group">
                    @foreach (ReportQuery::groupings() as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:select wire:model.live="shiftId" label="الدوام">
                <flux:select.option value="">كل أوقات الدوام</flux:select.option>
                @foreach ($this->shifts as $shift)
                    <flux:select.option :value="$shift->id">{{ $shift->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="courseCircleId" label="الحلقة">
                <flux:select.option value="">كل الحلقات</flux:select.option>
                @foreach ($this->courseCircles as $courseCircle)
                    <flux:select.option :value="$courseCircle->id">{{ $courseCircle->circle->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        @php($report = $this->report)

        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:badge color="zinc" class="latin-numerals">{{ $report['from'] }} → {{ $report['to'] }}</flux:badge>

            <flux:button
                size="sm"
                icon="printer"
                variant="primary"
                target="_blank"
                :href="route('reports.print.custom', $this->printQuery())"
                data-test="print-custom-report"
            >
                طباعة / PDF
            </flux:button>
        </div>

        @forelse ($report['groups'] as $section)
            <div class="rounded-xl border border-line bg-raised" wire:key="section-{{ $loop->index }}">
                <div class="flex flex-wrap items-center gap-2 border-b border-line p-4">
                    <flux:heading size="lg">{{ $section['title'] }}</flux:heading>
                    @if ($section['shift'])
                        <flux:badge size="sm" color="zinc">{{ $section['shift'] }}</flux:badge>
                    @endif
                    <flux:text size="sm" class="ms-auto latin-numerals">{{ count($section['rows']) }}</flux:text>
                </div>

                <x-report-table :report="$report" :rows="$section['rows']" />
            </div>
        @empty
            <flux:text class="rounded-xl border border-line bg-raised p-6 text-center" data-test="custom-empty">لا بيانات لهذه المعايير.</flux:text>
        @endforelse
    @endif
</div>
