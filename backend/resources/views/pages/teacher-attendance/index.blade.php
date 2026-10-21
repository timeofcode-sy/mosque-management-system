<?php

use App\Concerns\InteractsWithInstitute;
use App\Enums\AttendanceStatus;
use App\Models\Teacher;
use App\Queries\AttendanceBoardQuery;
use App\Queries\TeacherAttendanceQuery;
use App\Support\DateRange;
use App\Support\PanelScope;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * متابعةُ تفقّد الأساتذة: حضورُ كلِّ أستاذٍ في جلسات حلقاته على مدى تواريخ، وسجلُّه يوماً بيوم.
 * التسجيلُ نفسُه في شاشة تفقّد الحلقة؛ هذه للقراءة والمتابعة.
 */
new #[Title('تفقّد الأساتذة')] class extends Component {
    use InteractsWithInstitute;

    #[Url]
    public string $range = DateRange::WEEK;

    #[Url]
    public string $rangeFrom = '';

    #[Url]
    public string $rangeTo = '';

    #[Url]
    public string $shiftId = '';

    public ?int $logTeacherId = null;

    public function mount(): void
    {
        $this->requireInstitute();
    }

    #[Computed]
    public function dateRange(): DateRange
    {
        return DateRange::make($this->range, $this->currentCourse, $this->rangeFrom ?: null, $this->rangeTo ?: null);
    }

    /**
     * @return Collection<int, \App\Models\Shift>
     */
    #[Computed]
    public function shifts(): Collection
    {
        return app(AttendanceBoardQuery::class)->shifts($this->currentCourse);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function rows(): Collection
    {
        return app(TeacherAttendanceQuery::class)->summary(
            $this->currentCourse,
            $this->dateRange->from,
            $this->dateRange->to,
            $this->shiftId === '' ? null : (int) $this->shiftId,
        );
    }

    /**
     * @return array{sessions: int, present: int, late: int, absent: int, unrecorded: int}
     */
    #[Computed]
    public function totals(): array
    {
        return [
            'sessions' => $this->rows->sum('sessions'),
            'present' => $this->rows->sum('present'),
            'late' => $this->rows->sum('late'),
            'absent' => $this->rows->sum('absent') + $this->rows->sum('excused'),
            'unrecorded' => $this->rows->sum('unrecorded'),
        ];
    }

    #[Computed]
    public function logTeacher(): ?Teacher
    {
        return $this->logTeacherId === null ? null : $this->findOwned(Teacher::class, $this->logTeacherId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function log(): Collection
    {
        return $this->logTeacher === null
            ? new Collection
            : app(TeacherAttendanceQuery::class)->log($this->logTeacher, $this->currentCourse, $this->dateRange->from, $this->dateRange->to);
    }

    public function showLog(int $teacherId): void
    {
        $this->logTeacherId = $teacherId;
        unset($this->logTeacher, $this->log);

        Flux::modal('teacher-log')->show();
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="تفقّد الأساتذة" subheading="حضور كل أستاذ في جلسات حلقاته — يُسجَّل من شاشة تفقّد الحلقة" />

    @if ($this->currentCourse === null)
        <flux:callout icon="calendar-days" variant="warning">
            <flux:callout.heading>لا توجد دورة جارية</flux:callout.heading>
            <flux:callout.text>فعّل دورة ليبدأ التفقّد.</flux:callout.text>
        </flux:callout>
    @else
        <div class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-raised p-4">
            <flux:select wire:model.live="range" label="المدى" class="max-w-40" data-test="teacher-attendance-range">
                @foreach (DateRange::options() as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($range === DateRange::CUSTOM)
                <flux:input type="date" wire:model.live="rangeFrom" label="من" class="latin-numerals max-w-44" />
                <flux:input type="date" wire:model.live="rangeTo" label="إلى" class="latin-numerals max-w-44" />
            @else
                <flux:badge color="zinc" class="latin-numerals mb-2">{{ $this->dateRange->from }} → {{ $this->dateRange->to }}</flux:badge>
            @endif

            <flux:select wire:model.live="shiftId" label="الدوام" class="max-w-56">
                <flux:select.option value="">كل أوقات الدوام</flux:select.option>
                @foreach ($this->shifts as $shift)
                    <flux:select.option :value="$shift->id">{{ $shift->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <x-stat-card label="جلسات الحلقات" :value="$this->totals['sessions']" tone="ink" />
            <x-stat-card label="حضور" :value="$this->totals['present']" />
            <x-stat-card label="تأخّر" :value="$this->totals['late']" tone="gold" />
            <x-stat-card label="غياب" :value="$this->totals['absent']" tone="danger" />
            <x-stat-card label="بلا تسجيل" :value="$this->totals['unrecorded']" tone="ink" hint="جلساتٌ لم يُسجَّل فيها حضور الأستاذ" />
        </div>

        <div class="rounded-xl border border-line bg-raised">
            @if ($this->rows->isEmpty())
                <flux:text class="p-6 text-center">لا أساتذة مسنَدون إلى حلقات هذه الدورة.</flux:text>
            @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>الأستاذ</flux:table.column>
                        <flux:table.column>الحلقات</flux:table.column>
                        <flux:table.column>الجلسات</flux:table.column>
                        <flux:table.column>حاضر</flux:table.column>
                        <flux:table.column>متأخّر</flux:table.column>
                        <flux:table.column>غائب</flux:table.column>
                        <flux:table.column>بلا تسجيل</flux:table.column>
                        <flux:table.column>دقائق التأخّر</flux:table.column>
                        <flux:table.column>النسبة</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($this->rows as $row)
                            <flux:table.row :key="'teacher-'.$row['teacher']->id" data-test="teacher-row-{{ $row['teacher']->id }}">
                                <flux:table.cell class="font-medium">{{ $row['teacher']->display_name }}</flux:table.cell>
                                <flux:table.cell>{{ $row['circles']->join('، ') }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row['sessions'] }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row['present'] }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row['late'] }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row['absent'] + $row['excused'] }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row['unrecorded'] }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row['late_minutes'] }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">
                                    @if ($row['rate'] === null)
                                        —
                                    @else
                                        <x-attendance-rate :rate="$row['rate']" />
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell>
                                    <flux:button wire:click="showLog({{ $row['teacher']->id }})" size="sm" variant="subtle" icon="list-bullet" data-test="teacher-log-{{ $row['teacher']->id }}">السجل</flux:button>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </div>
    @endif

    <flux:modal name="teacher-log" class="w-full max-w-2xl">
        <div class="space-y-4">
            <flux:heading size="lg">سجل {{ $this->logTeacher?->display_name }}</flux:heading>
            <flux:text class="latin-numerals">{{ $this->dateRange->from }} → {{ $this->dateRange->to }}</flux:text>

            @if ($this->log->isEmpty())
                <flux:text class="py-6 text-center">لا جلسات لحلقاته في هذا المدى.</flux:text>
            @else
                <div class="divide-y divide-line rounded-lg border border-line">
                    @foreach ($this->log as $entry)
                        <div class="flex flex-wrap items-center gap-3 p-3 text-sm" wire:key="log-{{ $loop->index }}">
                            <span class="latin-numerals w-24 text-muted">{{ $entry['date'] }}</span>
                            <span class="flex-1">{{ $entry['circle'] }}</span>
                            @if ($entry['status'] === null)
                                <flux:badge size="sm" color="zinc">بلا تسجيل</flux:badge>
                            @else
                                <flux:badge size="sm" :color="match ($entry['status']) {
                                    AttendanceStatus::Present => 'green',
                                    AttendanceStatus::Late => 'amber',
                                    default => 'red',
                                }">
                                    {{ $entry['status']->label() }}{{ $entry['late_minutes'] ? ' · '.$entry['late_minutes'].' دقيقة' : '' }}
                                </flux:badge>
                            @endif
                            @if ($entry['note'])
                                <span class="w-full text-muted">{{ $entry['note'] }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </flux:modal>
</div>
