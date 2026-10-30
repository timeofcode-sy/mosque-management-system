<?php

use App\Actions\AssignCircleTeacher;
use App\Actions\EnrollStudent;
use App\Actions\TransferStudent;
use App\Actions\UpdateCourseCircle;
use App\Concerns\InteractsWithInstitute;
use App\Enums\EnrollmentStatus;
use App\Enums\TeacherRole;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Enrollment;
use App\Models\Shift;
use App\Models\Student;
use App\Models\Teacher;
use App\Queries\CircleQuery;
use App\Queries\JuzProgressQuery;
use App\Support\ArabicSearch;
use App\Support\PanelScope;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('الحلقة')] class extends Component {
    use InteractsWithInstitute;

    public CourseCircle $courseCircle;

    public ?int $enrollStudentId = null;

    /** البحثُ في نافذة التسجيل: بالاسم أو اسم الأب أو الكنية أو رقم التسجيل — بدل قائمةٍ منسدلة بالمئات. */
    public string $enrollSearch = '';

    public ?int $transferringStudentId = null;

    public ?int $transferTargetId = null;

    public string $transferReason = '';

    public ?int $teacherId = null;

    public string $teacherRole = 'main';

    public ?int $runShiftId = null;

    public string $runRoom = '';

    public string $runCapacity = '';

    public function mount(CourseCircle $courseCircle): void
    {
        PanelScope::ensureOwns($courseCircle);

        $this->courseCircle = $courseCircle->load('circle', 'shift.days', 'course');
    }

    private function query(): CircleQuery
    {
        return app(CircleQuery::class);
    }

    /**
     * @return Collection<int, Enrollment>
     */
    #[Computed]
    public function enrollments(): Collection
    {
        return $this->query()->activeEnrollments($this->courseCircle);
    }

    /**
     * أجزاءُ طلاب الحلقة كلِّهم باستعلامٍ واحد — شريطٌ مضغوط في صفّ كل طالب.
     *
     * @return array<int, array{memorized: array<int, int>, current: ?int}>
     */
    #[Computed]
    public function juzByStudent(): array
    {
        return app(JuzProgressQuery::class)->forStudents($this->enrollments->pluck('student_id'));
    }

    /**
     * طلاب المعهد غير المسجَّلين في أي حلقة ضمن هذه الدورة.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function enrollableStudents(): Collection
    {
        return $this->query()->enrollableStudents($this->courseCircle);
    }

    /**
     * من يطابق البحثَ بقواعد البحث العربي (أحمد = احمد، والتشكيلُ والتطويلُ لا يفرّقان)، الأقربُ أولاً — وأوّلُ
     * ثلاثين بلا بحث، فالنافذةُ لا تُغرق بالمئات.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function enrollCandidates(): Collection
    {
        $search = trim($this->enrollSearch);

        if ($search === '') {
            return $this->enrollableStudents->take(30)->values();
        }

        return $this->enrollableStudents
            ->map(fn (Student $student) => [$student, ArabicSearch::match($search, [
                $student->first_name, $student->father_name, $student->family_name, (string) $student->registration_no,
            ])])
            ->filter(fn (array $pair) => $pair[1]['complete'])
            ->sortByDesc(fn (array $pair) => $pair[1]['score'])
            ->take(30)
            ->map(fn (array $pair) => $pair[0])
            ->values();
    }

    public function openEnroll(): void
    {
        $this->reset('enrollStudentId', 'enrollSearch');
        $this->resetValidation();

        Flux::modal('enroll-student')->show();
    }

    public function chooseEnrollStudent(int $studentId): void
    {
        $this->enrollStudentId = $studentId;
    }

    /**
     * @return Collection<int, CourseCircle>
     */
    #[Computed]
    public function siblingCircles(): Collection
    {
        return $this->query()->transferTargets($this->courseCircle);
    }

    /**
     * @return Collection<int, \App\Models\Teacher>
     */
    #[Computed]
    public function assignableTeachers(): Collection
    {
        return $this->query()->assignableTeachers($this->courseCircle);
    }

    /**
     * @return Collection<int, CourseCircleTeacher>
     */
    #[Computed]
    public function assignments(): Collection
    {
        return $this->query()->assignments($this->courseCircle);
    }

    public function enroll(EnrollStudent $enrollStudent): void
    {
        $this->validate(
            ['enrollStudentId' => ['required', 'integer']],
            attributes: ['enrollStudentId' => 'الطالب'],
        );

        $student = $this->findOwned(Student::class, $this->enrollStudentId);

        try {
            $enrollStudent->handle($student, $this->courseCircle);
        } catch (\RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->reset('enrollStudentId', 'enrollSearch');
        unset($this->enrollments, $this->enrollableStudents, $this->enrollCandidates);
        Flux::modal('enroll-student')->close();
        $this->toastWithCapacity($this->courseCircle, 'سُجِّل الطالب في الحلقة.');
    }

    public function startTransfer(Student $student): void
    {
        PanelScope::ensureOwns($student);

        $this->transferringStudentId = $student->id;
        $this->transferTargetId = null;
        $this->transferReason = '';
        $this->resetValidation();

        Flux::modal('transfer-student')->show();
    }

    public function transfer(TransferStudent $transferStudent): void
    {
        $this->validate(
            ['transferTargetId' => ['required', 'integer']],
            attributes: ['transferTargetId' => 'الحلقة الجديدة'],
        );

        $student = $this->findOwned(Student::class, $this->transferringStudentId);
        $target = $this->findOwned(CourseCircle::class, $this->transferTargetId);

        try {
            $transferStudent->handle($student, $target, $this->transferReason ?: null, auth()->user());
        } catch (\RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->enrollments);
        Flux::modal('transfer-student')->close();
        $this->toastWithCapacity($target, 'نُقل الطالب — وسجل حضوره السابق محفوظ في الحلقة القديمة.');
    }

    /**
     * الطاقةُ تنبيهٌ لا قيد (1.1.0): ينجح الفعلُ، ويُقال لصاحبه إن تجاوزت الحلقةُ طاقتها.
     */
    private function toastWithCapacity(CourseCircle $courseCircle, string $success): void
    {
        $notice = $courseCircle->capacityNotice();

        Flux::toast(variant: $notice === null ? 'success' : 'warning', text: $notice === null ? $success : "{$success} {$notice}");
    }

    public function withdraw(Enrollment $enrollment): void
    {
        PanelScope::ensureOwns($enrollment);

        $enrollment->update([
            'status' => EnrollmentStatus::Left,
            'left_on' => Carbon::today()->toDateString(),
        ]);

        unset($this->enrollments, $this->enrollableStudents);
        Flux::toast(variant: 'success', text: 'سُجِّل انسحاب الطالب.');
    }

    public function assignTeacher(): void
    {
        $validated = $this->validate([
            'teacherId' => ['required', 'integer'],
            'teacherRole' => ['required', Rule::enum(TeacherRole::class)],
        ], attributes: ['teacherId' => 'الأستاذ']);

        // الفعلُ نفسُه الذي يكتب به برنامجُ الإدارة (1.1.0).
        app(AssignCircleTeacher::class)->handle(
            $this->courseCircle,
            $this->findOwned(Teacher::class, $validated['teacherId']),
            TeacherRole::from($validated['teacherRole']),
        );

        $this->reset('teacherId');
        unset($this->assignments, $this->assignableTeachers);
        Flux::modal('assign-teacher')->close();
        Flux::toast(variant: 'success', text: 'أُسند الأستاذ إلى الحلقة.');
    }

    /**
     * @return Collection<int, Shift>
     */
    #[Computed]
    public function shifts(): Collection
    {
        return $this->courseCircle->course->shifts()->orderBy('sort_order')->get();
    }

    public function editRun(): void
    {
        $this->runShiftId = $this->courseCircle->shift_id;
        $this->runRoom = (string) $this->courseCircle->room;
        $this->runCapacity = (string) $this->courseCircle->capacity;
        $this->resetValidation();

        Flux::modal('edit-run')->show();
    }

    public function saveRun(UpdateCourseCircle $updateCourseCircle): void
    {
        $validated = $this->validate([
            'runShiftId' => ['required', 'integer'],
            'runRoom' => ['nullable', 'string', 'max:255'],
            'runCapacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ], attributes: ['runShiftId' => 'الدوام', 'runRoom' => 'القاعة', 'runCapacity' => 'الطاقة الاستيعابية']);

        try {
            $updateCourseCircle->handle(
                $this->courseCircle,
                $this->findOwned(Shift::class, $validated['runShiftId']),
                $validated['runRoom'] ?: null,
                $validated['runCapacity'] === '' || $validated['runCapacity'] === null ? null : (int) $validated['runCapacity'],
            );
        } catch (\RuntimeException $exception) {
            $this->addError('runShiftId', $exception->getMessage());

            return;
        }

        $this->courseCircle->load('shift.days');
        Flux::modal('edit-run')->close();
        $this->toastWithCapacity($this->courseCircle, 'حُفظ تشغيل الحلقة.');
    }

    /**
     * 🔄 1.1.0 — تبديلُ دور الأستاذ في الحلقة (رئيسيّ ↔ مساعد) دون إنهاء إسناده.
     */
    public function switchTeacherRole(CourseCircleTeacher $assignment): void
    {
        abort_unless($assignment->course_circle_id === $this->courseCircle->id, 404);

        $role = $assignment->role === TeacherRole::Main ? TeacherRole::Assistant : TeacherRole::Main;
        app(AssignCircleTeacher::class)->handle($this->courseCircle, $assignment->teacher, $role);

        unset($this->assignments);
        Flux::toast(variant: 'success', text: 'صار '.$assignment->teacher->display_name.' '.$role->label().'.');
    }

    public function unassignTeacher(CourseCircleTeacher $assignment): void
    {
        abort_unless($assignment->course_circle_id === $this->courseCircle->id, 404);

        app(AssignCircleTeacher::class)->end($assignment);

        unset($this->assignments, $this->assignableTeachers);
        Flux::toast(variant: 'success', text: 'أُنهي إسناد الأستاذ.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header
        :heading="$courseCircle->circle->name"
        :subheading="$courseCircle->course->name.' · '.$courseCircle->shift->name.' · '.implode(' · ', $courseCircle->shift->weekdayLabels())"
    >
        <x-slot name="actions">
            <flux:button :href="route('circles.index')" wire:navigate variant="ghost" icon="arrow-right">الحلقات</flux:button>
            <flux:button wire:click="editRun" icon="pencil-square" data-test="edit-run">الدوام والقاعة والطاقة</flux:button>
            <flux:modal.trigger name="enroll-student">
                <flux:button wire:click="openEnroll" variant="primary" icon="user-plus" data-test="open-enroll">تسجيل طالب</flux:button>
            </flux:modal.trigger>
        </x-slot>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card label="المسجَّلون" :value="$this->enrollments->count()" />
        <x-stat-card label="الطاقة الاستيعابية" :value="$courseCircle->capacity ?? '—'" tone="ink" />
        <x-stat-card label="القاعة" :value="$courseCircle->room ?: '—'" tone="gold" />
    </div>

    {{-- 🔄 1.1.0 — واصفاتُ الحلقة المخصّصة، وتُحرَّر من نموذج الحلقة. --}}
    @if ($courseCircle->circle->customFieldValues()->exists())
        <div class="rounded-xl border border-line bg-raised p-4">
            <flux:heading size="lg">الواصفات المخصّصة</flux:heading>
            <x-custom-field-values :owner="$courseCircle->circle" class="mt-4" />
        </div>
    @endif

    <div class="rounded-xl border border-line bg-raised">
        <div class="flex items-center justify-between border-b border-line p-4">
            <flux:heading size="lg">الأساتذة</flux:heading>
            <flux:modal.trigger name="assign-teacher">
                <flux:button size="sm" icon="plus" data-test="open-assign-teacher">إسناد أستاذ</flux:button>
            </flux:modal.trigger>
        </div>

        <div class="flex flex-wrap gap-2 p-4">
            @forelse ($this->assignments as $assignment)
                <flux:badge wire:key="assignment-{{ $assignment->id }}" color="zinc">
                    {{ $assignment->teacher?->display_name ?? '—' }} ·
                    <button type="button" class="underline decoration-dotted underline-offset-4" wire:click="switchTeacherRole('{{ $assignment->uuid }}')" title="تبديل الدور" data-test="switch-teacher-role">{{ $assignment->role->label() }}</button>
                    <flux:badge.close wire:click="unassignTeacher('{{ $assignment->uuid }}')" />
                </flux:badge>
            @empty
                <flux:text>لا يوجد أستاذ مسنَد بعد.</flux:text>
            @endforelse
        </div>
    </div>

    <div class="rounded-xl border border-line bg-raised">
        <div class="border-b border-line p-4">
            <flux:heading size="lg">الطلاب المسجَّلون</flux:heading>
        </div>

        @if ($this->enrollments->isEmpty())
            <flux:text class="p-6 text-center">لا يوجد طلاب مسجَّلون في هذه الحلقة.</flux:text>
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>الطالب</flux:table.column>
                    <flux:table.column>الأجزاء</flux:table.column>
                    <flux:table.column>رقم المعرف</flux:table.column>
                    <flux:table.column>الهاتف</flux:table.column>
                    <flux:table.column>تاريخ التسجيل</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->enrollments as $enrollment)
                        <flux:table.row :key="$enrollment->id">
                            <flux:table.cell>
                                <flux:link :href="route('students.show', $enrollment->student)" wire:navigate>
                                    {{ $enrollment->student->full_name }}
                                </flux:link>
                            </flux:table.cell>
                            <flux:table.cell class="min-w-72">
                                @php($juz = $this->juzByStudent[$enrollment->student_id] ?? ['memorized' => [], 'current' => null])
                                {{-- 240px وفاصلٌ أضيق: ثلاثون خطّاً يُقرأ كلٌّ منها في صفّ جدول. --}}
                                <div class="flex items-center gap-2">
                                    <x-juz-progress size="sm" :label="false" class="w-60 [&_.nz-juz\_\_bar]:gap-[2px]" :memorized="$juz['memorized']" :current="$juz['current']" />
                                    <span class="latin-numerals text-xs text-muted">{{ count($juz['memorized']) }}/30</span>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $enrollment->student->registration_no ?: '—' }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $enrollment->student->phone ?: '—' }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $enrollment->enrolled_on?->toDateString() ?? '—' }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-horizontal" size="sm" variant="subtle" />
                                    <flux:menu>
                                        <flux:menu.item wire:click="startTransfer('{{ $enrollment->student->uuid }}')" icon="arrows-right-left">نقل إلى حلقة أخرى</flux:menu.item>
                                        <flux:menu.item wire:click="withdraw('{{ $enrollment->uuid }}')" icon="user-minus" variant="danger">تسجيل انسحاب</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    <flux:modal name="edit-run" class="w-full max-w-lg">
        <form wire:submit="saveRun" class="space-y-6">
            <flux:heading size="lg">تشغيل الحلقة في الدورة</flux:heading>

            <flux:select wire:model="runShiftId" label="الدوام" placeholder="اختر الدوام" data-test="run-shift">
                @foreach ($this->shifts as $shift)
                    <flux:select.option value="{{ $shift->id }}">{{ $shift->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="runRoom" label="القاعة" data-test="run-room" />
                <flux:input wire:model="runCapacity" type="number" label="الطاقة الاستيعابية" min="1" class="latin-numerals" data-test="run-capacity" />
            </div>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="save-run">حفظ</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="enroll-student" class="w-full max-w-lg">
        <form wire:submit="enroll" class="space-y-6">
            <flux:heading size="lg">تسجيل طالب في الحلقة</flux:heading>

            {{-- بحثٌ لا قائمةٌ منسدلة: المعهدُ مئاتُ الطلاب، والمطلوبُ واحدٌ يُعرف باسمه --}}
            <flux:input
                wire:model.live.debounce.250ms="enrollSearch"
                icon="magnifying-glass"
                placeholder="ابحث بالاسم أو اسم الأب أو الكنية أو رقم التسجيل"
                autofocus
                data-test="enroll-search"
            />

            <flux:field>
                <div class="max-h-72 divide-y divide-line overflow-y-auto rounded-lg border border-line" role="listbox" aria-label="الطلاب غير المسجَّلين">
                    @forelse ($this->enrollCandidates as $student)
                        <button
                            type="button"
                            role="option"
                            aria-selected="{{ $enrollStudentId === $student->id ? 'true' : 'false' }}"
                            wire:key="candidate-{{ $student->id }}"
                            wire:click="chooseEnrollStudent({{ $student->id }})"
                            data-test="enroll-candidate-{{ $student->id }}"
                            @class([
                                'flex w-full items-center justify-between gap-3 px-3 py-2 text-start text-sm transition',
                                'bg-primary text-white' => $enrollStudentId === $student->id,
                                'hover:bg-sunken' => $enrollStudentId !== $student->id,
                            ])
                        >
                            <span>{{ $student->full_name }}</span>
                            @if ($student->registration_no)
                                <span class="latin-numerals text-xs opacity-70">{{ $student->registration_no }}</span>
                            @endif
                        </button>
                    @empty
                        <p class="px-3 py-4 text-center text-sm text-muted">
                            {{ $enrollSearch === '' ? 'لا طلاب غير مسجَّلين في هذه الدورة.' : 'لا طالب يطابق «'.$enrollSearch.'».' }}
                        </p>
                    @endforelse
                </div>

                @if ($enrollSearch === '' && $this->enrollableStudents->count() > 30)
                    <flux:description class="latin-numerals">
                        أول 30 من {{ $this->enrollableStudents->count() }} طالباً غير مسجَّل — ابحث لتجد غيرهم.
                    </flux:description>
                @endif

                <flux:error name="enrollStudentId" />
            </flux:field>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" :disabled="$enrollStudentId === null" data-test="save-enrollment">تسجيل</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="transfer-student" class="w-full max-w-lg">
        <form wire:submit="transfer" class="space-y-6">
            <flux:heading size="lg">نقل الطالب</flux:heading>
            <flux:text>التسجيل الحالي يُغلق بحالة «منقول»، وسجل الحضور القديم يبقى مربوطاً به.</flux:text>

            <flux:select wire:model="transferTargetId" label="الحلقة الجديدة" placeholder="اختر الحلقة">
                @foreach ($this->siblingCircles as $sibling)
                    <flux:select.option value="{{ $sibling->id }}">{{ $sibling->circle->name }} · {{ $sibling->shift->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:textarea wire:model="transferReason" label="سبب النقل" rows="2" />

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="save-transfer">نقل</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="assign-teacher" class="w-full max-w-lg">
        <form wire:submit="assignTeacher" class="space-y-6">
            <flux:heading size="lg">إسناد أستاذ</flux:heading>

            <flux:select wire:model="teacherId" label="الأستاذ" placeholder="اختر الأستاذ">
                @foreach ($this->assignableTeachers as $teacher)
                    <flux:select.option value="{{ $teacher->id }}">{{ $teacher->display_name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="teacherRole" label="الدور">
                @foreach (App\Enums\TeacherRole::options() as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="save-assignment">إسناد</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>
</div>
