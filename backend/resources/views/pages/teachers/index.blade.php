<?php

use App\Actions\ReplaceStoredImage;
use App\Actions\SaveTeacher;
use App\Concerns\InteractsWithInstitute;
use App\Exceptions\InstituteLimitReached;
use App\Enums\TeacherStatus;
use App\Models\CustomField;
use App\Models\Teacher;
use App\Queries\InstituteCatalogQuery;
use App\Queries\StudentFormQuery;
use App\Support\InstituteLimits;
use App\Support\PanelScope;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('الأساتذة')] class extends Component {
    use InteractsWithInstitute, WithFileUploads, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $editingId = null;

    public string $display_name = '';

    public string $phone = '';

    public string $national_id = '';

    public string $birth_date = '';

    public string $specialization = '';

    public string $qualification = '';

    public string $address = '';

    public string $hired_on = '';

    public string $status = 'active';

    public string $notes = '';

    /** صلاحياتُ الأستاذ الفردية (Teacher::PERMISSIONS) — إذنُ المعهد له وحده لا لدوره كلّه. */
    public bool $can_conduct_exams = true;

    public bool $can_recite_hadith = false;

    public bool $can_recite_mutun = false;

    public bool $can_take_lesson_attendance = false;

    /** 🔄 1.1.0 — الصورةُ داخل الاستمارة لا إجراءً منفصلاً. */
    public $photo = null;

    /** صورةُ الأستاذ المحفوظة — لمعاينتها في الاستمارة. */
    public ?string $existingPhotoPath = null;

    /**
     * 🔄 1.1.0 — واصفاتُ الأستاذ المخصّصة، مفتاحُها معرّفُ الواصفة.
     *
     * @var array<int, mixed>
     */
    public array $customFields = [];

    public function mount(): void
    {
        $this->requireInstitute();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Teacher>
     */
    #[Computed]
    public function teachers(): LengthAwarePaginator
    {
        return app(InstituteCatalogQuery::class)->teachers($this->institute, $this->currentCourse, $this->search);
    }

    /**
     * @return Collection<int, CustomField>
     */
    #[Computed]
    public function customFieldDefinitions(): Collection
    {
        return app(StudentFormQuery::class)->customFieldDefinitions($this->institute, 'teacher');
    }

    public function create(): void
    {
        $this->reset('editingId', 'display_name', 'phone', 'national_id', 'birth_date', 'specialization', 'qualification', 'address', 'hired_on', 'notes', 'photo', 'existingPhotoPath', 'customFields');
        $this->status = TeacherStatus::Active->value;
        $this->can_conduct_exams = true;
        $this->can_recite_hadith = false;
        $this->can_recite_mutun = false;
        $this->can_take_lesson_attendance = false;
        $this->resetValidation();

        Flux::modal('teacher-form')->show();
    }

    public function edit(Teacher $teacher): void
    {
        PanelScope::ensureOwns($teacher);

        $this->editingId = $teacher->id;
        $this->display_name = $teacher->display_name;
        $this->phone = (string) $teacher->phone;
        $this->national_id = (string) $teacher->national_id;
        $this->birth_date = $teacher->birth_date?->toDateString() ?? '';
        $this->specialization = (string) $teacher->specialization;
        $this->qualification = (string) $teacher->qualification;
        $this->address = (string) $teacher->address;
        $this->hired_on = $teacher->hired_on?->toDateString() ?? '';
        $this->status = $teacher->status->value;
        $this->notes = (string) $teacher->notes;
        $this->can_conduct_exams = (bool) $teacher->can_conduct_exams;
        $this->can_recite_hadith = (bool) $teacher->can_recite_hadith;
        $this->can_recite_mutun = (bool) $teacher->can_recite_mutun;
        $this->can_take_lesson_attendance = (bool) $teacher->can_take_lesson_attendance;
        $this->photo = null;
        $this->existingPhotoPath = $teacher->photo_path;
        $this->customFields = $teacher->customFieldValues()
            ->get()
            ->mapWithKeys(fn ($value) => [$value->custom_field_id => $value->value])
            ->all();
        $this->resetValidation();

        Flux::modal('teacher-form')->show();
    }

    public function save(): void
    {
        // ✅ م.11.5 — الأستاذُ الجديد في معهدٍ بلغ حدَّه.
        if ($this->editingId === null) {
            try {
                InstituteLimits::assertCanAdd($this->institute, 'teachers');
            } catch (InstituteLimitReached $exception) {
                Flux::toast(variant: 'danger', text: $exception->getMessage());

                return;
            }
        }

        // القواعدُ والكتابةُ نفسُها في برنامج الإدارة (`/admin/teachers`).
        $validated = $this->validate(
            // الواصفاتُ هنا في `customFields` بمعرّفاتها لا في حقل `custom_fields` الذي يرسله البرنامج.
            [...Arr::except(SaveTeacher::rules(), 'custom_fields'), 'photo' => ['nullable', 'image', 'max:2048']],
            attributes: ['display_name' => 'اسم الأستاذ', 'photo' => 'الصورة'],
        );
        unset($validated['photo']);

        $teacher = app(SaveTeacher::class)->handle(
            $this->institute,
            $validated,
            $this->editingId === null ? null : $this->findOwned(Teacher::class, $this->editingId),
            $this->customFields,
        );

        if ($this->photo !== null) {
            app(ReplaceStoredImage::class)->store($teacher, 'photo_path', 'teachers', $this->photo);
            $this->photo = null;
        }

        unset($this->teachers);
        Flux::modal('teacher-form')->close();
        Flux::toast(variant: 'success', text: 'حُفظ الأستاذ.');
    }

    public function delete(Teacher $teacher): void
    {
        PanelScope::ensureOwns($teacher);

        $teacher->delete();

        unset($this->teachers);
        Flux::toast(variant: 'success', text: 'حُذف الأستاذ.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الأساتذة" :subheading="$this->institute?->name">
        <x-slot name="actions">
            <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-teacher">أستاذ جديد</flux:button>
        </x-slot>
    </x-page-header>

    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="ابحث بالاسم أو الهاتف أو التخصّص" class="sm:max-w-md" />

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->teachers->isEmpty())
            <flux:text class="p-6 text-center">لا يوجد أساتذة مطابقون.</flux:text>
        @else
            <flux:table :paginate="$this->teachers">
                <flux:table.columns>
                    <flux:table.column>الأستاذ</flux:table.column>
                    <flux:table.column>الهاتف</flux:table.column>
                    <flux:table.column>التخصّص</flux:table.column>
                    <flux:table.column>حلقات الدورة الجارية</flux:table.column>
                    <flux:table.column>الحالة</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->teachers as $teacher)
                        <flux:table.row :key="$teacher->id">
                            <flux:table.cell>{{ $teacher->display_name }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $teacher->phone ?: '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $teacher->specialization ?: '—' }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $teacher->current_circles_count }}</flux:table.cell>
                            <flux:table.cell>{{ $teacher->status->label() }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-horizontal" size="sm" variant="subtle" />
                                    <flux:menu>
                                        <flux:menu.item wire:click="edit('{{ $teacher->uuid }}')" icon="pencil">تعديل</flux:menu.item>

                                        <flux:menu.separator />
                                        <flux:menu.item wire:click="delete('{{ $teacher->uuid }}')" wire:confirm="حذف الأستاذ «{{ $teacher->display_name }}»؟ تبقى جلساتُه وتفقّداتُه السابقة في السجلّ." icon="trash" variant="danger">حذف</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    <flux:modal name="teacher-form" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'تعديل بيانات الأستاذ' : 'أستاذ جديد' }}</flux:heading>

            <x-image-upload
                model="photo"
                label="الصورة الشخصية"
                shape="circle"
                :existing-url="$existingPhotoPath ? Storage::url($existingPhotoPath) : null"
                hint="PNG أو JPG، حتى 2 ميغابايت"
                wire:key="teacher-photo-{{ $editingId ?? 'new' }}"
            />

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="display_name" label="اسم الأستاذ" required />
                <flux:input wire:model="phone" label="الجوال" />
                <flux:input wire:model="national_id" label="الرقم الوطني" />
                <flux:input wire:model="birth_date" type="date" label="تاريخ الولادة" />
                <flux:input wire:model="specialization" label="التخصّص" />
                <flux:input wire:model="qualification" label="المؤهّل العلمي" />
                <flux:input wire:model="address" label="العنوان" />
                <flux:input wire:model="hired_on" type="date" label="تاريخ بدء العمل" />

                <flux:select wire:model="status" label="الحالة">
                    @foreach (TeacherStatus::options() as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:textarea wire:model="notes" label="ملاحظات" rows="2" />

            @if ($this->customFieldDefinitions->isNotEmpty())
                <div class="space-y-4 rounded-lg border border-line p-4" data-test="teacher-custom-fields">
                    <flux:heading size="sm">الواصفات المخصّصة</flux:heading>

                    <div class="grid gap-6 sm:grid-cols-2">
                        @foreach ($this->customFieldDefinitions as $field)
                            <div wire:key="teacher-field-{{ $field->id }}">
                                <x-custom-field-input :field="$field" model="customFields.{{ $field->id }}" />
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- إذنُ المعهد لهذا الأستاذ وحده، والمشرفُ فما فوق يملكها بدوره --}}
            <div class="space-y-3 rounded-lg border border-line p-4">
                <flux:heading size="sm">الصلاحيات</flux:heading>

                @foreach (Teacher::PERMISSION_LABELS as $column => $label)
                    <flux:switch wire:model="{{ $column }}" :label="$label" data-test="teacher-{{ $column }}" />
                @endforeach
            </div>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="save-teacher">حفظ</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>
</div>
