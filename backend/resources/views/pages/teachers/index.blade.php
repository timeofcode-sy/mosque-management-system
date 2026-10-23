<?php

use App\Actions\GenerateAccount;
use App\Actions\SaveTeacher;
use App\Concerns\InteractsWithInstitute;
use App\Enums\TeacherStatus;
use App\Models\Teacher;
use App\Queries\InstituteCatalogQuery;
use App\Support\PanelScope;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('الأساتذة')] class extends Component {
    use InteractsWithInstitute, WithPagination;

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

    /**
     * بيانات دخول الأستاذ بعد توليدها — تُعرض مرّةً هنا، وتبقى بعدها في شاشة
     * «بيانات الدخول» لمن يملك رؤيتها.
     *
     * @var array{username: ?string, password: string}|null
     */
    public ?array $issuedCredentials = null;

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

    public function create(): void
    {
        $this->reset('editingId', 'display_name', 'phone', 'national_id', 'birth_date', 'specialization', 'qualification', 'address', 'hired_on', 'notes');
        $this->status = TeacherStatus::Active->value;
        $this->can_conduct_exams = true;
        $this->can_recite_hadith = false;
        $this->can_recite_mutun = false;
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
        $this->resetValidation();

        Flux::modal('teacher-form')->show();
    }

    public function save(): void
    {
        // القواعدُ والكتابةُ نفسُها في برنامج الإدارة (`/admin/teachers`).
        $validated = $this->validate(SaveTeacher::rules(), attributes: ['display_name' => 'اسم الأستاذ']);

        app(SaveTeacher::class)->handle(
            $this->institute,
            $validated,
            $this->editingId === null ? null : $this->findOwned(Teacher::class, $this->editingId),
        );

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

    /**
     * توليد حساب لأستاذٍ لا حساب له.
     *
     * الحسابُ يولَّد تلقائياً مع السجلّ في TeacherObserver، فهذا الزرّ لسجلّات سبقت
     * التوليد الآلي أو فُصل حسابُها — ولذلك لا يظهر إلا عند غياب الحساب.
     */
    public function generateAccount(Teacher $teacher): void
    {
        PanelScope::ensureOwns($teacher);

        $result = app(GenerateAccount::class)->handle($teacher);

        if ($result === null) {
            Flux::toast(variant: 'danger', text: 'لهذا الأستاذ حسابٌ أصلاً.');

            return;
        }

        $this->issuedCredentials = [
            'username' => $result['user']->username,
            'password' => $result['password'],
        ];

        unset($this->teachers);

        Flux::modal('teacher-account')->show();
        Flux::toast(variant: 'success', text: 'وُلّد حساب الأستاذ.');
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

                                        @can('credentials.manage')
                                            @if ($teacher->user_id === null)
                                                <flux:menu.item wire:click="generateAccount('{{ $teacher->uuid }}')" icon="key">توليد حساب دخول</flux:menu.item>
                                            @endif
                                        @endcan

                                        <flux:menu.separator />
                                        <flux:menu.item wire:click="delete('{{ $teacher->uuid }}')" icon="trash" variant="danger">حذف</flux:menu.item>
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

    <flux:modal name="teacher-account" class="w-full max-w-lg">
        <div class="space-y-6">
            <flux:heading size="lg">حساب الأستاذ</flux:heading>

            @if ($issuedCredentials)
                <flux:callout icon="key" variant="success">
                    <flux:callout.heading>وُلّد الحساب ورُبط بسجلّ الأستاذ</flux:callout.heading>
                    <flux:callout.text>سلّمه هذه البيانات — وتبقى متاحةً في شاشة «بيانات الدخول».</flux:callout.text>

                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <flux:input readonly label="اسم المستخدم" :value="$issuedCredentials['username']" class="latin-numerals" data-test="teacher-username" />
                        <flux:input readonly label="كلمة المرور" :value="$issuedCredentials['password']" class="latin-numerals" data-test="teacher-password" />
                    </div>
                </flux:callout>

                <flux:modal.close><flux:button variant="primary">تمّ</flux:button></flux:modal.close>
            @endif
        </div>
    </flux:modal>
</div>
