<?php

use App\Actions\RecordJuzExam;
use App\Concerns\InteractsWithInstitute;
use App\Models\CourseCircle;
use App\Models\JuzExam;
use App\Models\Student;
use App\Queries\JuzExamQuery;
use App\Support\SabrSettings;
use App\Support\TeacherCircles;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * سجلُّ السبر في المعهد كلِّه: ما يكتبه الأساتذةُ من تبويب «الاختبارات» في تطبيقهم، مقروءاً هنا
 * بالطالب والحلقة والجزء والنتيجة. وسجلُّ الطالب الواحد في ملفّه أيضاً.
 *
 * ومن يملك exams.conduct يسبر من هنا كما يسبر الأستاذُ من تطبيقه، بالفعل نفسه (RecordJuzExam).
 */
new #[Title('الاختبارات')] class extends Component
{
    use InteractsWithInstitute, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $circle = '';

    #[Url]
    public string $juz = '';

    #[Url]
    public string $result = '';

    /** نموذج السبر الجديد — و`?student=` يفتحه على طالبٍ بعينه من ملفّه. */
    #[Url(as: 'student')]
    public ?int $studentId = null;

    public ?int $examJuz = null;

    public ?int $examScore = null;

    public string $examinedOn = '';

    public string $examNotes = '';

    public function mount(): void
    {
        $this->requireInstitute();

        if ($this->studentId !== null && $this->canConduct()) {
            $this->create($this->studentId);
        }
    }

    public function canConduct(): bool
    {
        return (bool) auth()->user()?->can('exams.conduct');
    }

    /**
     * طلاب المعهد لقائمة اختيار الطالب في نموذج السبر.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function students(): Collection
    {
        if ($this->institute === null) {
            return new Collection;
        }

        return TeacherCircles::constrain(Student::query()->where('institute_id', $this->institute->id), $this->ownCircleIds)
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'father_name', 'family_name', 'registration_no']);
    }

    public function create(?int $studentId = null): void
    {
        abort_unless($this->canConduct(), 403);

        $this->reset('examJuz', 'examScore', 'examNotes');
        $this->studentId = $studentId;
        $this->examinedOn = now()->toDateString();
        $this->resetValidation();

        Flux::modal('exam-form')->show();
    }

    public function save(): void
    {
        abort_unless($this->canConduct(), 403);

        $validated = $this->validate([
            'studentId' => ['required', Rule::exists('students', 'id')->where('institute_id', $this->institute?->id)],
            'examJuz' => ['required', 'integer', 'between:1,30'],
            'examScore' => ['required', 'integer', 'between:0,100'],
            'examinedOn' => ['required', 'date', 'before_or_equal:today'],
            'examNotes' => ['nullable', 'string', 'max:1000'],
        ], attributes: [
            'studentId' => 'الطالب',
            'examJuz' => 'الجزء',
            'examScore' => 'العلامة',
            'examinedOn' => 'تاريخ السبر',
            'examNotes' => 'الملاحظات',
        ]);

        $student = $this->findOwned(Student::class, $validated['studentId']);
        TeacherCircles::ensureStudent($student);

        try {
            $exam = app(RecordJuzExam::class)->handle(
                $student,
                (int) $validated['examJuz'],
                (int) $validated['examScore'],
                $validated['examinedOn'],
                $validated['examNotes'] ?: null,
                auth()->user(),
            );
        } catch (RuntimeException $exception) {
            $this->addError('examJuz', $exception->getMessage());

            return;
        }

        unset($this->exams, $this->totals);
        $this->studentId = null;

        Flux::modal('exam-form')->close();
        Flux::toast(variant: 'success', text: "سُجّل سبرُ الجزء {$exam->juz} بعلامة {$exam->score}.");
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
            'only' => $this->ownCircleIds,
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
            : app(JuzExamQuery::class)->totals($this->institute, $this->ownCircleIds);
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
            ->when($this->ownCircleIds !== null, fn ($query) => $query->whereKey($this->ownCircleIds))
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
    <x-page-header heading="الاختبارات" :subheading="$this->institute?->name">
        @if ($this->canConduct())
            <x-slot name="actions">
                <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-exam">اختبار جديد</flux:button>
            </x-slot>
        @endif
    </x-page-header>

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
                            <flux:table.cell>{{ $exam->teacher?->display_name ?? $exam->recordedBy?->name ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $exam->notes ?: '—' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            <flux:pagination :paginator="$this->exams" />
        @endif
    </div>

    @if ($this->canConduct())
        <flux:modal name="exam-form" class="w-full max-w-lg">
            <form wire:submit="save" class="space-y-6">
                <flux:heading size="lg">سبرٌ جديد</flux:heading>

                <flux:select wire:model="studentId" label="الطالب" placeholder="اختر الطالب" data-test="exam-student">
                    @foreach ($this->students as $student)
                        <flux:select.option :value="$student->id">
                            {{ $student->full_name }}{{ $student->registration_no ? ' · '.$student->registration_no : '' }}
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="examJuz" label="الجزء" placeholder="اختر الجزء" data-test="exam-juz">
                        @foreach (range(1, 30) as $number)
                            <flux:select.option :value="$number">الجزء {{ $number }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:input wire:model="examScore" type="number" min="0" max="100" label="العلامة من 100" class="latin-numerals" data-test="exam-score" />
                </div>

                <flux:input type="date" wire:model="examinedOn" label="تاريخ السبر" :max="now()->toDateString()" class="latin-numerals" />

                <flux:textarea wire:model="examNotes" label="ملاحظات (اختياري)" rows="2" />

                <flux:text size="sm" class="text-muted">
                    العلامة تعلّم الجزء محفوظاً في ملف الطالب، ونقاطُه بحسب «نقاط سبر الجزء» في بيانات المعهد.
                </flux:text>

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="save-exam">حفظ السبر</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
