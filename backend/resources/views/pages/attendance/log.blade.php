<?php

use App\Concerns\InteractsWithInstitute;
use App\Enums\AttendanceStatus;
use App\Enums\SessionStatus;
use App\Models\AttendanceSession;
use App\Models\CourseCircle;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * سجلُّ الجلسات: كلُّ تفقّدٍ في الدورة الجارية بأعداده، الأحدثُ أولاً — نظيرُ «سجل الجلسات» في التطبيق.
 * والأستاذُ يرى جلساتِ حلقاته وحدها.
 */
new #[Title('سجل الجلسات')] class extends Component {
    use InteractsWithInstitute, WithPagination;

    #[Url(except: '')]
    public string $circle = '';

    #[Url(except: '')]
    public string $status = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    /**
     * @return Collection<int, CourseCircle>
     */
    #[Computed]
    public function circles(): Collection
    {
        return $this->currentCourse?->courseCircles()
            ->when($this->ownCircleIds !== null, fn ($query) => $query->whereKey($this->ownCircleIds))
            ->with('circle')
            ->get()
            ->sortBy(fn (CourseCircle $courseCircle) => $courseCircle->circle->sort_order)
            ->values() ?? collect();
    }

    /**
     * @return LengthAwarePaginator<int, AttendanceSession>
     */
    #[Computed]
    public function sessions(): LengthAwarePaginator
    {
        $count = fn (AttendanceStatus $status) => fn ($query) => $query->where('status', $status);

        return AttendanceSession::query()
            // الحصرُ بالقائمة لا بالقيمة القادمة من المتصفّح: حلقةُ زميلٍ أو معهدٍ آخر لا تطابق شيئاً.
            ->whereIn('course_circle_id', $this->circles->pluck('id'))
            ->when($this->circle !== '', fn ($query) => $query->where('course_circle_id', (int) $this->circle))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->with('courseCircle.circle')
            ->withCount([
                'attendances as present_count' => $count(AttendanceStatus::Present),
                'attendances as late_count' => $count(AttendanceStatus::Late),
                'attendances as absent_count' => $count(AttendanceStatus::Absent),
                'attendances as excused_count' => $count(AttendanceStatus::Excused),
            ])
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->paginate(25);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="سجل الجلسات" :subheading="$this->currentCourse?->name">
        <x-slot name="actions">
            <flux:button :href="route('attendance.index')" wire:navigate variant="ghost" icon="arrow-right">التفقّد</flux:button>
        </x-slot>
    </x-page-header>

    <div class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-raised p-4">
        <flux:select wire:model.live="circle" label="الحلقة" class="max-w-56">
            <flux:select.option value="">كل الحلقات</flux:select.option>
            @foreach ($this->circles as $courseCircle)
                <flux:select.option value="{{ $courseCircle->id }}">{{ $courseCircle->circle->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status" label="الحالة" class="max-w-48">
            <flux:select.option value="">الكل</flux:select.option>
            @foreach (SessionStatus::options() as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->sessions->isEmpty())
            <flux:text class="p-6 text-center">لا جلسات مطابقة.</flux:text>
        @else
            <flux:table :paginate="$this->sessions">
                <flux:table.columns>
                    <flux:table.column>التاريخ</flux:table.column>
                    <flux:table.column>الحلقة</flux:table.column>
                    <flux:table.column>الحالة</flux:table.column>
                    <flux:table.column>حاضر</flux:table.column>
                    <flux:table.column>متأخّر</flux:table.column>
                    <flux:table.column>غائب</flux:table.column>
                    <flux:table.column>بعذر</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->sessions as $session)
                        <flux:table.row :key="$session->id">
                            <flux:table.cell class="latin-numerals">{{ $session->session_date->toDateString() }}</flux:table.cell>
                            <flux:table.cell>{{ $session->courseCircle->circle->name }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm">{{ $session->status->label() }}</flux:badge></flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $session->present_count }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $session->late_count }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $session->absent_count }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $session->excused_count }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:button size="sm" variant="ghost" :href="route('attendance.take', ['courseCircle' => $session->courseCircle, 'date' => $session->session_date->toDateString()])" wire:navigate>فتح</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>
</div>
