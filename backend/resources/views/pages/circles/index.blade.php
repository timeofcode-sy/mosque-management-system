<?php

use App\Actions\DeleteCircle;
use App\Actions\ReorderRecords;
use App\Actions\RunCircleInCourse;
use App\Actions\SaveCircle;
use App\Actions\UpdateCourseCircle;
use App\Concerns\InteractsWithInstitute;
use App\Models\Circle;
use App\Models\CourseCircle;
use App\Models\Shift;
use App\Queries\CircleQuery;
use App\Support\PanelScope;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('الحلقات')] class extends Component {
    use InteractsWithInstitute;

    public ?int $editingId = null;

    public string $name = '';

    public string $level = '';

    /** مستوى الحلقة المحرَّرة كما حُفظ — يبقى مقبولاً وإن كان نصّاً قديماً خارج القائمة. */
    public string $storedLevel = '';

    public bool $is_active = true;

    public ?int $runningCircleId = null;

    /** تشغيلُ الحلقة المحرَّرة في الدورة الجارية — يُظهر في نافذة التعديل الدوامَ والقاعةَ والطاقة. */
    public ?int $editingCourseCircleId = null;

    public ?int $shift_id = null;

    public string $room = '';

    public string $capacity = '';

    public function mount(): void
    {
        $this->requireInstitute();
    }

    private function query(): CircleQuery
    {
        return app(CircleQuery::class);
    }

    /**
     * @return Collection<int, Circle>
     */
    #[Computed]
    public function circles(): Collection
    {
        return $this->query()->circles($this->institute, $this->currentCourse);
    }

    /**
     * @return Collection<int, \App\Models\Shift>
     */
    #[Computed]
    public function shifts(): Collection
    {
        return $this->query()->shifts($this->currentCourse);
    }

    /** هل تُفعَّل الحلقةُ الجديدة في الدورة الجارية من نافذة الإضافة نفسها؟ */
    #[Computed]
    public function runsOnCreate(): bool
    {
        return $this->currentCourse !== null && $this->shifts->isNotEmpty();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function levels(): array
    {
        return Circle::levelOptions($this->storedLevel);
    }

    public function create(): void
    {
        $this->reset('editingId', 'editingCourseCircleId', 'name', 'level', 'storedLevel', 'shift_id', 'room', 'capacity');
        $this->is_active = true;
        $this->resetValidation();

        Flux::modal('circle-form')->show();
    }

    public function edit(Circle $circle): void
    {
        PanelScope::ensureOwns($circle);

        $this->editingId = $circle->id;
        $this->name = $circle->name;
        $this->level = (string) $circle->level;
        $this->storedLevel = $this->level;
        $this->is_active = $circle->is_active;

        $running = $this->runningIn($circle);
        $this->editingCourseCircleId = $running?->id;
        $this->shift_id = $running?->shift_id;
        $this->room = (string) $running?->room;
        $this->capacity = (string) $running?->capacity;

        $this->resetValidation();

        Flux::modal('circle-form')->show();
    }

    private function runningIn(Circle $circle): ?CourseCircle
    {
        if ($this->currentCourse === null) {
            return null;
        }

        return CourseCircle::query()
            ->where('course_id', $this->currentCourse->id)
            ->where('circle_id', $circle->id)
            ->first();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'level' => ['nullable', 'string', Rule::in(Circle::levelOptions($this->storedLevel))],
            'is_active' => ['boolean'],
        ], attributes: ['name' => 'اسم الحلقة', 'level' => 'المستوى']);
        $validated['level'] = $validated['level'] ?: null;

        $creating = $this->editingId === null;
        $runsNow = $creating ? $this->runsOnCreate : $this->editingCourseCircleId !== null;

        $run = ! $runsNow ? null : $this->validate([
            'shift_id' => ['required', 'integer'],
            'room' => ['nullable', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ], attributes: ['shift_id' => 'الدوام', 'capacity' => 'الطاقة الاستيعابية']);

        if ($run !== null && ! $creating) {
            try {
                app(UpdateCourseCircle::class)->handle(
                    $this->findOwned(CourseCircle::class, $this->editingCourseCircleId),
                    $this->findOwned(Shift::class, $run['shift_id']),
                    $run['room'] ?: null,
                    $run['capacity'] === '' || $run['capacity'] === null ? null : (int) $run['capacity'],
                );
            } catch (RuntimeException $exception) {
                $this->addError('shift_id', $exception->getMessage());

                return;
            }
        }

        // الجديدةُ في آخر القائمة؛ ويُعاد ترتيبُها بالسحب.
        $circle = app(SaveCircle::class)->handle(
            $this->institute,
            $creating ? [...$validated, 'sort_order' => $this->circles->count()] : $validated,
            $creating ? null : $this->findOwned(Circle::class, $this->editingId),
        );

        if ($run !== null && $creating) {
            try {
                app(RunCircleInCourse::class)->handle(
                    $this->currentCourse,
                    $circle,
                    $this->findOwned(Shift::class, $run['shift_id']),
                    $run['room'] ?: null,
                    $run['capacity'] === '' || $run['capacity'] === null ? null : (int) $run['capacity'],
                );
            } catch (RuntimeException $exception) {
                Flux::toast(variant: 'danger', text: $exception->getMessage());
            }
        }

        unset($this->circles);
        Flux::modal('circle-form')->close();
        Flux::toast(variant: 'success', text: 'حُفظت الحلقة.');
    }

    /** السحبُ والإفلات: الحلقةُ [$key] إلى الموضع [$position]. */
    public function reorder(string $key, int $position): void
    {
        app(ReorderRecords::class)->handle($this->circles, $key, $position);

        unset($this->circles);
    }

    public function delete(Circle $circle): void
    {
        PanelScope::ensureOwns($circle);

        try {
            app(DeleteCircle::class)->handle($circle);
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->circles);
        Flux::toast(variant: 'success', text: 'حُذفت الحلقة.');
    }

    public function startRunning(Circle $circle): void
    {
        PanelScope::ensureOwns($circle);

        $this->runningCircleId = $circle->id;
        $this->shift_id = null;
        $this->room = '';
        $this->capacity = '';
        $this->resetValidation();

        Flux::modal('run-circle')->show();
    }

    public function run(): void
    {
        $validated = $this->validate([
            'shift_id' => ['required', 'integer'],
            'room' => ['nullable', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ], attributes: ['shift_id' => 'الدوام']);

        try {
            app(RunCircleInCourse::class)->handle(
                $this->currentCourse,
                $this->findOwned(Circle::class, $this->runningCircleId),
                $this->findOwned(Shift::class, $validated['shift_id']),
                $validated['room'] ?: null,
                $validated['capacity'] ?: null,
            );
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->circles);
        Flux::modal('run-circle')->close();
        Flux::toast(variant: 'success', text: 'شُغِّلت الحلقة في الدورة الجارية.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الحلقات" subheading="هوية الحلقة ثابتة عبر الدورات — تفعيلها ضمن دورة ودوام صفٌّ مستقل">
        <x-slot name="actions">
            <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-circle">حلقة جديدة</flux:button>
        </x-slot>
    </x-page-header>

    @if ($this->currentCourse === null)
        <flux:callout icon="calendar-days" variant="warning">
            <flux:callout.heading>لا توجد دورة جارية</flux:callout.heading>
            <flux:callout.text>يمكنك تعريف الحلقات الآن، لكن تفعيلها يحتاج دورة جارية ودواماً.</flux:callout.text>
        </flux:callout>
    @endif

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->circles->isEmpty())
            <flux:text class="p-6 text-center">لا توجد حلقات بعد.</flux:text>
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column class="w-10"></flux:table.column>
                    <flux:table.column>الحلقة</flux:table.column>
                    <flux:table.column>المستوى</flux:table.column>
                    <flux:table.column>في الدورة الجارية</flux:table.column>
                    <flux:table.column>الأستاذ</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows wire:sort="reorder" data-test="circles-sortable">
                    @foreach ($this->circles as $circle)
                        @php $running = $circle->courseCircles->first(); @endphp

                        <flux:table.row :key="$circle->id" wire:sort:item="{{ $circle->uuid }}">
                            <x-sort-handle />
                            <flux:table.cell>
                                <div class="flex items-center gap-2">
                                    @if ($running)
                                        <flux:link :href="route('circles.show', $running)" wire:navigate>{{ $circle->name }}</flux:link>
                                    @else
                                        {{ $circle->name }}
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $circle->level ?: '—' }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($running)
                                    <flux:badge color="green" size="sm">{{ $running->shift->name }}{{ $running->room ? ' · '.$running->room : '' }}</flux:badge>
                                @else
                                    <flux:text size="sm">غير مفعّلة</flux:text>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $running?->teachers->pluck('display_name')->join('، ') ?: '—' }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-horizontal" size="sm" variant="subtle" />
                                    <flux:menu>
                                        <flux:menu.item wire:click="edit('{{ $circle->uuid }}')" icon="pencil">{{ $running ? 'تعديل (الدوام والقاعة والطاقة)' : 'تعديل' }}</flux:menu.item>

                                        @if ($running)
                                            <flux:menu.item :href="route('circles.show', $running)" wire:navigate icon="users">الطلاب والأساتذة</flux:menu.item>
                                        @elseif ($this->currentCourse && $this->shifts->isNotEmpty())
                                            <flux:menu.item wire:click="startRunning('{{ $circle->uuid }}')" icon="play">شغّلها في الدورة الجارية</flux:menu.item>
                                        @endif

                                        <flux:menu.separator />
                                        <flux:menu.item
                                            wire:click="delete('{{ $circle->uuid }}')"
                                            wire:confirm="حذف حلقة «{{ $circle->name }}»؟ يبقى سجلُّ حضورها وتسميعها السابق محفوظاً."
                                            icon="trash"
                                            variant="danger"
                                            data-test="delete-circle"
                                        >حذف</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    <flux:modal name="circle-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'تعديل الحلقة' : 'حلقة جديدة' }}</flux:heading>

            <flux:input wire:model="name" label="اسم الحلقة" required />

            <flux:select wire:model="level" label="المستوى" placeholder="اختر المستوى" data-test="circle-level">
                @foreach ($this->levels as $option)
                    <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:switch wire:model="is_active" label="حلقة فعّالة" />

            @if ($editingCourseCircleId || ($editingId === null && $this->runsOnCreate))
                <div class="space-y-6 border-t border-line pt-6">
                    <flux:heading>في الدورة الجارية</flux:heading>

                    <flux:select wire:model="shift_id" label="الدوام" placeholder="اختر الدوام" data-test="circle-run-shift">
                        @foreach ($this->shifts as $shift)
                            <flux:select.option value="{{ $shift->id }}">{{ $shift->name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="grid gap-6 sm:grid-cols-2">
                        <flux:input wire:model="room" label="القاعة" data-test="circle-run-room" />
                        <flux:input wire:model="capacity" type="number" label="الطاقة الاستيعابية" min="1" class="latin-numerals" data-test="circle-run-capacity" />
                    </div>
                </div>
            @endif

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="save-circle">حفظ</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="run-circle" class="w-full max-w-lg">
        <form wire:submit="run" class="space-y-6">
            <flux:heading size="lg">تفعيل الحلقة في الدورة الجارية</flux:heading>

            <flux:select wire:model="shift_id" label="الدوام" placeholder="اختر الدوام">
                @foreach ($this->shifts as $shift)
                    <flux:select.option value="{{ $shift->id }}">{{ $shift->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="room" label="القاعة" />
                <flux:input wire:model="capacity" type="number" label="الطاقة الاستيعابية" min="1" />
            </div>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary" data-test="run-circle">تفعيل</flux:button>
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
            </div>
        </form>
    </flux:modal>
</div>
