<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Queries\CircleQuery;
use App\Queries\JuzProgressQuery;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * الحلقاتُ للاطّلاع: المشرفُ يرى حلقاتِ المعهد وطلابَها، والأستاذُ حلقاتِه — بلا إضافةٍ ولا تعديل،
 * فذاك في «الحلقات» لمن يملك circles.manage.
 */
new #[Title('الحلقات')] class extends Component {
    use InteractsWithInstitute;

    #[Url(as: 'circle', except: '')]
    public string $openUuid = '';

    /**
     * @return Collection<int, CourseCircle>
     */
    #[Computed]
    public function circles(): Collection
    {
        return $this->currentCourse?->courseCircles()
            ->when($this->ownCircleIds !== null, fn ($query) => $query->whereKey($this->ownCircleIds))
            ->with(['circle', 'shift.days', 'currentTeachers'])
            ->withCount('activeEnrollments')
            ->get()
            ->sortBy(fn (CourseCircle $courseCircle) => $courseCircle->circle->sort_order)
            ->values() ?? collect();
    }

    #[Computed]
    public function opened(): ?CourseCircle
    {
        return $this->circles->firstWhere('uuid', $this->openUuid);
    }

    /**
     * @return Collection<int, Enrollment>
     */
    #[Computed]
    public function enrollments(): Collection
    {
        return $this->opened === null ? collect() : app(CircleQuery::class)->activeEnrollments($this->opened);
    }

    /**
     * @return array<int, array{memorized: array<int, int>, current: ?int}>
     */
    #[Computed]
    public function juz(): array
    {
        return app(JuzProgressQuery::class)->forStudents($this->enrollments->pluck('student_id'));
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header :heading="$this->ownCircleIds === null ? 'الحلقات' : 'حلقاتي'" :subheading="$this->currentCourse?->name" />

    @if ($this->circles->isEmpty())
        <flux:text class="rounded-xl border border-line bg-raised p-6 text-center">لا حلقات في الدورة الجارية.</flux:text>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($this->circles as $courseCircle)
            <button
                type="button"
                wire:key="circle-{{ $courseCircle->id }}"
                wire:click="$set('openUuid', '{{ $courseCircle->uuid }}')"
                @class(['flex flex-col gap-2 rounded-xl border bg-raised p-4 text-start transition hover:border-bronze', 'border-bronze' => $openUuid === $courseCircle->uuid, 'border-line' => $openUuid !== $courseCircle->uuid])
            >
                <span class="font-display text-lg">{{ $courseCircle->circle->name }}</span>
                <flux:text size="sm">{{ $courseCircle->shift->name }} · {{ implode('، ', $courseCircle->shift->weekdayLabels()) }}</flux:text>
                <flux:text size="sm">{{ $courseCircle->currentTeachers->pluck('display_name')->join('، ') ?: 'بلا أستاذ' }}{{ $courseCircle->room ? ' · '.$courseCircle->room : '' }}</flux:text>
                <span class="latin-numerals text-sm">{{ $courseCircle->active_enrollments_count }} طالباً</span>
            </button>
        @endforeach
    </div>

    @if ($this->opened)
        <section class="rounded-xl border border-line bg-raised" data-test="circle-roster">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line p-4">
                <flux:heading size="lg">طلاب {{ $this->opened->circle->name }}</flux:heading>
                <flux:button size="sm" :href="route('attendance.take', $this->opened)" wire:navigate icon="clipboard-document-check">التفقّد</flux:button>
            </div>
            @forelse ($this->enrollments as $enrollment)
                <div class="flex flex-wrap items-center gap-3 border-b border-line p-4 last:border-0" wire:key="enrollment-{{ $enrollment->id }}">
                    <flux:link :href="route('students.show', $enrollment->student)" wire:navigate class="min-w-48">{{ $enrollment->student->full_name }}</flux:link>
                    @php($progress = $this->juz[$enrollment->student_id] ?? ['memorized' => [], 'current' => null])
                    <x-juz-progress size="sm" :label="false" class="w-60" :memorized="$progress['memorized']" :current="$progress['current']" />
                    <span class="latin-numerals text-xs text-muted">{{ count($progress['memorized']) }}/30</span>
                </div>
            @empty
                <flux:text class="p-6 text-center">لا طلاب مسجَّلون في هذه الحلقة.</flux:text>
            @endforelse
        </section>
    @endif
</div>
