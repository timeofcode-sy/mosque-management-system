<?php

use App\Actions\EnrollStudent;
use App\Concerns\InteractsWithInstitute;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\CourseCircle;
use App\Models\Student;
use App\Support\ArabicSearch;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * الطلابُ بلا حلقةٍ في الدورة الجارية وتسجيلُهم — نظيرُ «التسجيل والنقل» في التطبيق.
 */
new #[Title('طلاب بلا حلقة')] class extends Component {
    use InteractsWithInstitute;

    public string $search = '';

    /** @var array<int, int|string> الحلقةُ المختارة لكل طالب */
    public array $target = [];

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function students(): Collection
    {
        if ($this->currentCourse === null) {
            return collect();
        }

        $students = Student::query()
            ->where('institute_id', $this->institute?->id)
            ->where('status', StudentStatus::Active)
            ->whereDoesntHave('enrollments', fn ($query) => $query
                ->where('status', EnrollmentStatus::Active)
                ->whereHas('courseCircle', fn ($inner) => $inner->where('course_id', $this->currentCourse->id)))
            ->orderBy('first_name')
            ->get();

        return trim($this->search) === '' ? $students : $students
            ->filter(fn (Student $student) => ArabicSearch::match($this->search, [
                $student->first_name, $student->father_name, $student->family_name, (string) $student->registration_no,
            ])['complete'])
            ->values();
    }

    /**
     * @return Collection<int, CourseCircle>
     */
    #[Computed]
    public function circles(): Collection
    {
        return $this->currentCourse?->courseCircles()
            ->with('circle', 'shift')
            ->withCount('activeEnrollments')
            ->get()
            ->sortBy(fn (CourseCircle $courseCircle) => $courseCircle->circle->sort_order)
            ->values() ?? collect();
    }

    public function enroll(int $studentId, EnrollStudent $enroll): void
    {
        $this->resetErrorBag();

        $courseCircle = $this->circles->firstWhere('id', (int) ($this->target[$studentId] ?? 0));

        if ($courseCircle === null) {
            $this->addError("target.$studentId", 'اختر الحلقة أولاً.');

            return;
        }

        $student = $this->findOwned(Student::class, $studentId);

        try {
            $enroll->handle($student, $courseCircle);
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->students, $this->circles, $this->target[$studentId]);
        Flux::toast(variant: 'success', text: "سُجّل {$student->full_name} في {$courseCircle->circle->name}.");
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="طلاب بلا حلقة" :subheading="$this->currentCourse?->name">
        <x-slot name="actions">
            <flux:button :href="route('students.index')" wire:navigate variant="ghost" icon="arrow-right">الطلاب</flux:button>
        </x-slot>
    </x-page-header>

    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="ابحث بالاسم أو رقم المعرف" class="sm:max-w-sm" />

    <div class="rounded-xl border border-line bg-raised">
        @forelse ($this->students->take(100) as $student)
            <div class="flex flex-wrap items-center gap-3 border-b border-line p-4 last:border-0" wire:key="student-{{ $student->id }}">
                <flux:link :href="route('students.show', $student)" wire:navigate class="min-w-48">{{ $student->full_name }}</flux:link>
                <div class="ms-auto flex flex-wrap items-center gap-2">
                    <flux:select wire:model="target.{{ $student->id }}" size="sm" class="w-64" aria-label="الحلقة">
                        <flux:select.option value="">اختر الحلقة</flux:select.option>
                        @foreach ($this->circles as $courseCircle)
                            <flux:select.option value="{{ $courseCircle->id }}">{{ $courseCircle->circle->name }} · {{ $courseCircle->shift->name }} ({{ $courseCircle->active_enrollments_count }}{{ $courseCircle->capacity ? '/'.$courseCircle->capacity : '' }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button size="sm" variant="primary" wire:click="enroll({{ $student->id }})">تسجيل</flux:button>
                </div>
                <flux:error name="target.{{ $student->id }}" class="basis-full" />
            </div>
        @empty
            <flux:text class="p-6 text-center">{{ $search === '' ? 'كل الطلاب مسجَّلون في حلقات.' : 'لا طالب مطابق.' }}</flux:text>
        @endforelse
    </div>

    @if ($this->students->count() > 100)
        <flux:text size="sm" class="latin-numerals">أول 100 من {{ $this->students->count() }}. ابحث لتجد غيرهم.</flux:text>
    @endif
</div>
