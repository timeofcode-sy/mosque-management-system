<?php

use App\Actions\SaveLesson;
use App\Actions\SaveLessonCategory;
use App\Concerns\InteractsWithInstitute;
use App\Enums\LessonAudience;
use App\Enums\LessonSchedule;
use App\Enums\Weekday;
use App\Models\Circle;
use App\Models\Lesson;
use App\Models\LessonCategory;
use App\Models\LessonSession;
use App\Models\Teacher;
use App\Queries\LessonAudienceQuery;
use App\Support\LessonForm;
use App\Support\LessonSettings;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * ✅ م.12.2 — الدروسُ الجماعية في اللوحة: دروسُ اليوم (أو يومٍ يختاره) بأبواب تسجيل حضورها، وكلُّ الدروس بتصنيفاتها،
 * واستمارةُ الدرس (لمرة واحدة أو أسبوعي، لحلقاتٍ أو للمعهد كلّه)، والتصنيفات، ونقاطُ الحضور.
 *
 * يفتحها من يدير الدروس (`lessons.manage`) ومن يسجّل حضورها (`lessons.attendance`)، والثاني لا يرى إلا دروسَ اليوم.
 */
new #[Title('الدروس الجماعية')] class extends Component {
    use InteractsWithInstitute;

    #[Url]
    public string $date = '';

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public ?int $editingCategoryId = null;

    /** @var array<string, mixed> */
    public array $categoryForm = ['name' => '', 'color' => '#1F5F5B'];

    /** @var array<string, mixed> */
    public array $points = [];

    public function mount(): void
    {
        $this->requireInstitute();
        $this->date = $this->date ?: Carbon::today()->toDateString();
        $this->points = LessonSettings::for($this->institute)->points();
    }

    #[Computed]
    public function canManage(): bool
    {
        return (bool) auth()->user()?->can('lessons.manage');
    }

    /**
     * @return Collection<int, Lesson>
     */
    #[Computed]
    public function lessons(): Collection
    {
        return Lesson::query()
            ->where('institute_id', $this->institute->id)
            ->with(['category', 'circles'])
            ->orderByDesc('is_active')
            ->orderByDesc('starts_on')
            ->get();
    }

    /**
     * دروسُ اليوم المختار بأرقام جلساتها: كم في الجمهور، وكم سُجّل، وحالةُ الموعد.
     *
     * @return Collection<int, array{lesson: Lesson, session: LessonSession|null, audience: int, recorded: int}>
     */
    #[Computed]
    public function today(): Collection
    {
        $date = $this->safeDate();
        $audience = app(LessonAudienceQuery::class);

        return $this->lessons
            ->filter(fn (Lesson $lesson) => $lesson->is_active && $lesson->occursOn($date))
            ->sortBy('start_time')
            ->map(function (Lesson $lesson) use ($date, $audience): array {
                $session = $lesson->sessions()->whereDate('session_date', $date)->first();
                $recorded = $session?->attendances()->pluck('student_id')->all() ?? [];

                // من حضر ضيفاً يُعدّ في الجمهور كما في صفحة الموعد، فلا يزيد «سُجّل» على العدد.
                return [
                    'lesson' => $lesson,
                    'session' => $session,
                    'audience' => count(array_unique([...$audience->studentIds($lesson, $date), ...$recorded])),
                    'recorded' => count($recorded),
                ];
            })
            ->values();
    }

    /**
     * @return Collection<int, LessonCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return LessonCategory::query()->where('institute_id', $this->institute->id)->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Circle>
     */
    #[Computed]
    public function circles(): Collection
    {
        return Circle::query()->where('institute_id', $this->institute->id)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Teacher>
     */
    #[Computed]
    public function teachers(): Collection
    {
        return Teacher::query()->where('institute_id', $this->institute->id)->orderBy('display_name')->get();
    }

    public function create(): void
    {
        $this->authorizeManage();
        $this->editingId = null;
        $this->form = [
            'title' => '', 'lesson_category_id' => '', 'presenter_name' => '', 'presenter_teacher_id' => '',
            'location' => '', 'description' => '', 'audience' => LessonAudience::Institute->value, 'include_unassigned' => true, 'circle_ids' => [],
            'schedule' => LessonSchedule::Once->value, 'starts_on' => $this->safeDate(), 'ends_on' => '', 'weekdays' => [],
            'start_time' => '', 'end_time' => '', 'points' => ['present' => '', 'late' => '', 'excused' => '', 'absent' => ''],
            'is_active' => true,
        ];
        $this->resetValidation();

        Flux::modal('lesson-form')->show();
    }

    public function edit(int $id): void
    {
        $this->authorizeManage();
        $lesson = $this->owned($id);

        $this->editingId = $lesson->id;
        $this->form = [
            'title' => $lesson->title,
            'lesson_category_id' => (string) ($lesson->lesson_category_id ?? ''),
            'presenter_name' => $lesson->presenter_name ?? '',
            'presenter_teacher_id' => (string) ($lesson->presenter_teacher_id ?? ''),
            'location' => $lesson->location ?? '',
            'description' => $lesson->description ?? '',
            'audience' => $lesson->audience->value,
            'include_unassigned' => $lesson->include_unassigned,
            'circle_ids' => $lesson->lessonCircles()->pluck('circle_id')->map(fn ($id) => (string) $id)->all(),
            'schedule' => $lesson->schedule->value,
            'starts_on' => $lesson->starts_on->toDateString(),
            'ends_on' => $lesson->ends_on?->toDateString() ?? '',
            'weekdays' => array_map('strval', (array) $lesson->weekdays),
            'start_time' => $lesson->start_time ?? '',
            'end_time' => $lesson->end_time ?? '',
            'points' => [
                'present' => $lesson->points['present'] ?? '', 'late' => $lesson->points['late'] ?? '',
                'excused' => $lesson->points['excused'] ?? '', 'absent' => $lesson->points['absent'] ?? '',
            ],
            'is_active' => $lesson->is_active,
        ];
        $this->resetValidation();

        Flux::modal('lesson-form')->show();
    }

    public function save(): void
    {
        $this->authorizeManage();

        $data = $this->form;
        $data['lesson_category_id'] = filled($data['lesson_category_id'] ?? null) ? (int) $data['lesson_category_id'] : null;
        $data['presenter_teacher_id'] = filled($data['presenter_teacher_id'] ?? null) ? (int) $data['presenter_teacher_id'] : null;
        $data['circle_ids'] = array_map('intval', (array) ($data['circle_ids'] ?? []));
        $data['weekdays'] = array_map('intval', (array) ($data['weekdays'] ?? []));
        $data['ends_on'] = filled($data['ends_on'] ?? null) ? $data['ends_on'] : null;
        $data['start_time'] = filled($data['start_time'] ?? null) ? substr((string) $data['start_time'], 0, 5) : null;
        $data['end_time'] = filled($data['end_time'] ?? null) ? substr((string) $data['end_time'], 0, 5) : null;
        $this->form = $data;

        $rules = collect(LessonForm::lessonRules())
            ->mapWithKeys(fn (array $rule, string $key): array => ["form.$key" => array_map(
                fn ($item) => is_string($item) ? str_replace([':starts_on', ':audience', ':schedule'], [':form.starts_on', ':form.audience', ':form.schedule'], $item) : $item,
                $rule,
            )])
            ->all();

        $validated = $this->validate($rules, attributes: [
            'form.title' => 'عنوان الدرس', 'form.circle_ids' => 'الحلقات', 'form.weekdays' => 'أيام الدرس',
            'form.starts_on' => 'التاريخ', 'form.ends_on' => 'تاريخ النهاية',
        ])['form'];

        if (($error = LessonForm::ownershipError($this->institute, $validated)) !== null) {
            $this->addError('form.title', $error);

            return;
        }

        app(SaveLesson::class)->handle($this->institute, $validated, $this->editingId ? $this->owned($this->editingId) : null, auth()->user());

        unset($this->lessons, $this->today);
        Flux::modal('lesson-form')->close();
        Flux::toast(variant: 'success', text: 'حُفظ الدرس.');
    }

    public function delete(int $id): void
    {
        $this->authorizeManage();
        $this->owned($id)->delete();

        unset($this->lessons, $this->today);
        Flux::modal('lesson-form')->close();
        Flux::toast(variant: 'success', text: 'حُذف الدرس — ويبقى حضورُ مواعيده في سجلّ الطلاب.');
    }

    public function openCategories(): void
    {
        $this->authorizeManage();
        $this->editingCategoryId = null;
        $this->categoryForm = ['name' => '', 'color' => '#1F5F5B'];
        $this->resetValidation();

        Flux::modal('lesson-categories')->show();
    }

    public function editCategory(int $id): void
    {
        $this->authorizeManage();
        $category = $this->ownedCategory($id);

        $this->editingCategoryId = $category->id;
        $this->categoryForm = ['name' => $category->name, 'color' => $category->color ?? '#1F5F5B'];
    }

    public function saveCategory(): void
    {
        $this->authorizeManage();

        $validated = $this->validate(
            collect(LessonForm::categoryRules())->only(['name', 'color'])->mapWithKeys(fn ($rule, $key) => ["categoryForm.$key" => $rule])->all(),
            attributes: ['categoryForm.name' => 'اسم التصنيف'],
        )['categoryForm'];

        app(SaveLessonCategory::class)->handle(
            $this->institute,
            [...$validated, 'sort_order' => $this->editingCategoryId ? null : $this->categories->count()],
            $this->editingCategoryId ? $this->ownedCategory($this->editingCategoryId) : null,
        );

        $this->editingCategoryId = null;
        $this->categoryForm = ['name' => '', 'color' => '#1F5F5B'];
        unset($this->categories, $this->lessons);
        Flux::toast(variant: 'success', text: 'حُفظ التصنيف.');
    }

    public function deleteCategory(int $id): void
    {
        $this->authorizeManage();
        $category = $this->ownedCategory($id);

        $category->lessons()->get()->each(fn (Lesson $lesson) => $lesson->update(['lesson_category_id' => null]));
        $category->delete();

        unset($this->categories, $this->lessons);
    }

    public function savePoints(): void
    {
        $this->authorizeManage();

        $validated = $this->validate(
            LessonForm::settingsRules(),
            attributes: ['points.present' => 'حاضر', 'points.late' => 'متأخر', 'points.excused' => 'معذور', 'points.absent' => 'غائب'],
        );

        $this->institute->forceFill(['settings' => [
            ...(array) $this->institute->settings,
            'lessons' => ['points' => LessonSettings::pointsFrom($validated['points'])],
        ]])->save();

        Flux::modal('lesson-points')->close();
        Flux::toast(variant: 'success', text: 'حُفظت نقاط الحضور.');
    }

    private function safeDate(): string
    {
        try {
            return Carbon::parse($this->date ?: 'today')->toDateString();
        } catch (Throwable) {
            return Carbon::today()->toDateString();
        }
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage, 403);
    }

    private function owned(int $id): Lesson
    {
        return Lesson::query()->where('institute_id', $this->institute->id)->findOrFail($id);
    }

    private function ownedCategory(int $id): LessonCategory
    {
        return LessonCategory::query()->where('institute_id', $this->institute->id)->findOrFail($id);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الدروس الجماعية" :subheading="$this->institute?->name">
        <x-slot name="actions">
            @can('student_cards.print')
                <flux:button :href="route('student-cards.index')" icon="qr-code" variant="ghost" wire:navigate>بطاقات الطلاب</flux:button>
            @endcan
            <flux:button :href="route('lessons.reports')" icon="chart-bar" variant="ghost" wire:navigate>التقارير</flux:button>
            @if ($this->canManage)
                <flux:button wire:click="openCategories" icon="tag" variant="ghost" data-test="lesson-categories">التصنيفات</flux:button>
                <flux:modal.trigger name="lesson-points">
                    <flux:button icon="star" variant="ghost">النقاط</flux:button>
                </flux:modal.trigger>
                <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-lesson">درس جديد</flux:button>
            @endif
        </x-slot>
    </x-page-header>

    {{-- دروسُ اليوم: أبوابُ التسجيل. --}}
    <section class="flex flex-col gap-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <flux:heading size="lg" class="font-display">دروس {{ $date === now()->toDateString() ? 'اليوم' : 'يوم' }}</flux:heading>
            <flux:input wire:model.live="date" type="date" class="max-w-48" data-test="lessons-date" />
        </div>

        @if ($this->today->isEmpty())
            <div class="rounded-xl border border-line bg-raised p-8 text-center">
                <flux:text>لا دروسَ جماعيةً في هذا اليوم.</flux:text>
            </div>
        @else
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->today as $item)
                    @php($lesson = $item['lesson'])
                    <article wire:key="today-{{ $lesson->id }}" class="nz-pattern-night flex flex-col gap-3 rounded-xl border border-night-line p-5 text-mist" data-test="today-lesson">
                        <div class="flex items-start gap-2">
                            <flux:icon icon="presentation-chart-bar" class="mt-1 size-5 text-bronze" />
                            <div class="min-w-0 flex-1">
                                <p class="font-display text-lg leading-snug">{{ $lesson->title }}</p>
                                <p class="text-sm opacity-80">
                                    {{ $lesson->category?->name ?? 'بلا تصنيف' }}
                                    @if ($lesson->presenter_name) · {{ $lesson->presenter_name }} @endif
                                </p>
                            </div>
                            @if ($item['session'])
                                <span class="nz-tag">{{ $item['session']->status->label() }}</span>
                            @endif
                        </div>
                        <p class="latin-numerals text-sm opacity-80">
                            @if ($lesson->start_time) <bdi dir="ltr">{{ $lesson->start_time }}{{ $lesson->end_time ? ' – '.$lesson->end_time : '' }}</bdi> · @endif
                            {{ $lesson->audience === LessonAudience::Institute ? 'كل المعهد' : $lesson->circles->pluck('name')->join('، ') }}
                        </p>
                        <div class="flex items-center justify-between gap-2">
                            <span class="latin-numerals text-sm font-semibold">سُجّل {{ $item['recorded'] }} من {{ $item['audience'] }}</span>
                            <flux:button size="sm" variant="primary" icon="qr-code" :href="route('lessons.take', ['lesson' => $lesson, 'date' => $date])" wire:navigate data-test="take-lesson">
                                تسجيل الحضور
                            </flux:button>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    @if ($this->canManage)
        {{-- كلُّ الدروس بتصنيفاتها. --}}
        <section class="flex flex-col gap-3">
            <flux:heading size="lg" class="font-display">كل الدروس</flux:heading>

            @if ($this->lessons->isEmpty())
                <div class="rounded-xl border border-line bg-raised p-8 text-center">
                    <flux:text>لا دروسَ بعد — أضف أوّلها: «مجلس التفسير كل جمعة» أو «محاضرة في السيرة».</flux:text>
                </div>
            @endif

            @foreach ($this->lessons->groupBy(fn ($lesson) => $lesson->category?->name ?? 'بلا تصنيف') as $categoryName => $group)
                <div class="flex flex-col gap-2" wire:key="group-{{ md5($categoryName) }}">
                    <p class="text-sm font-semibold text-muted">{{ $categoryName }} <span class="latin-numerals">({{ $group->count() }})</span></p>
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($group as $lesson)
                            <button type="button" wire:key="lesson-{{ $lesson->id }}" wire:click="edit({{ $lesson->id }})" @class([
                                'flex flex-col gap-1 rounded-xl border border-line bg-raised p-4 text-start transition hover:border-bronze',
                                'opacity-60' => ! $lesson->is_active,
                            ]) data-test="lesson-card">
                                <span class="flex items-center gap-2">
                                    @if ($lesson->category?->color)
                                        <span class="size-2.5 rounded-full" style="background: {{ $lesson->category->color }}"></span>
                                    @endif
                                    <span class="font-display text-base">{{ $lesson->title }}</span>
                                    <span class="nz-tag ms-auto">{{ $lesson->schedule->label() }}</span>
                                </span>
                                <span class="latin-numerals text-sm text-muted">
                                    @if ($lesson->schedule === LessonSchedule::Once)
                                        <bdi>{{ $lesson->starts_on->toDateString() }}</bdi>
                                    @else
                                        {{ collect($lesson->weekdays)->map(fn ($day) => Weekday::from((int) $day)->label())->join('، ') }}
                                        · من <bdi>{{ $lesson->starts_on->toDateString() }}</bdi>{{ $lesson->ends_on ? ' إلى ' : '' }}<bdi>{{ $lesson->ends_on?->toDateString() }}</bdi>
                                    @endif
                                    @if ($lesson->start_time) · <bdi dir="ltr">{{ $lesson->start_time }}</bdi> @endif
                                </span>
                                <span class="text-sm text-muted">
                                    {{ $lesson->audience === LessonAudience::Institute ? 'كل المعهد' : $lesson->circles->pluck('name')->join('، ') }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>

        <flux:modal name="lesson-form" class="w-full max-w-2xl">
            <form wire:submit="save" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ $editingId ? 'تعديل درس' : 'درس جديد' }}</flux:heading>

                <flux:input wire:model="form.title" label="عنوان الدرس" placeholder="مجلس التفسير" data-test="lesson-title" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="form.lesson_category_id" label="التصنيف">
                        <flux:select.option value="">بلا تصنيف</flux:select.option>
                        @foreach ($this->categories as $category)
                            <flux:select.option value="{{ $category->id }}">{{ $category->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="form.location" label="المكان (اختياري)" placeholder="المصلّى الكبير" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.presenter_name" label="المُلقي (اختياري)" placeholder="الشيخ محمد" />
                    <flux:select wire:model="form.presenter_teacher_id" label="أو أستاذٌ من المعهد">
                        <flux:select.option value="">—</flux:select.option>
                        @foreach ($this->teachers as $teacher)
                            <flux:select.option value="{{ $teacher->id }}">{{ $teacher->display_name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:radio.group wire:model.live="form.audience" label="الجمهور" variant="segmented">
                    @foreach (LessonAudience::cases() as $audience)
                        <flux:radio value="{{ $audience->value }}" label="{{ $audience->label() }}" />
                    @endforeach
                </flux:radio.group>

                @if (($form['audience'] ?? '') === LessonAudience::Institute->value)
                    <flux:checkbox wire:model="form.include_unassigned" label="تضمين الطلاب بلا حلقات"
                        description="يُعدّون في جمهور الدرس ويُكتبون غائبين عند «إنهاء الدرس» إن لم يحضروا. وبدونه يُسجَّلون إن حضروا ضيوفاً."
                        data-test="lesson-include-unassigned" />
                @endif

                @if (($form['audience'] ?? '') === LessonAudience::Circles->value)
                    <flux:checkbox.group wire:model="form.circle_ids" label="الحلقات" data-test="lesson-circles">
                        <div class="grid gap-2 sm:grid-cols-3">
                            @foreach ($this->circles as $circle)
                                <flux:checkbox value="{{ $circle->id }}" label="{{ $circle->name }}" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                @endif

                <flux:radio.group wire:model.live="form.schedule" label="الموعد" variant="segmented">
                    @foreach (LessonSchedule::cases() as $schedule)
                        <flux:radio value="{{ $schedule->value }}" label="{{ $schedule->label() }}" />
                    @endforeach
                </flux:radio.group>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.starts_on" type="date" :label="($form['schedule'] ?? '') === 'weekly' ? 'من تاريخ' : 'التاريخ'" />
                    @if (($form['schedule'] ?? '') === LessonSchedule::Weekly->value)
                        <flux:input wire:model="form.ends_on" type="date" label="إلى تاريخ (اختياري)" />
                    @endif
                </div>

                @if (($form['schedule'] ?? '') === LessonSchedule::Weekly->value)
                    <flux:checkbox.group wire:model="form.weekdays" label="أيام الدرس">
                        <div class="flex flex-wrap gap-3">
                            @foreach (Weekday::cases() as $day)
                                <flux:checkbox value="{{ $day->value }}" label="{{ $day->label() }}" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.start_time" type="time" label="يبدأ (منه يُحسب التأخّر)" />
                    <flux:input wire:model="form.end_time" type="time" label="ينتهي (اختياري)" />
                </div>

                <details class="rounded-lg border border-line p-3">
                    <summary class="cursor-pointer text-sm font-medium">نقاطٌ خاصة بهذا الدرس (اختياري)</summary>
                    <p class="mt-2 text-xs text-muted">الفارغُ يأخذ نقاط المعهد.</p>
                    <div class="mt-3 grid gap-3 sm:grid-cols-4">
                        <flux:input wire:model="form.points.present" type="number" step="0.5" label="حاضر" />
                        <flux:input wire:model="form.points.late" type="number" step="0.5" label="متأخر" />
                        <flux:input wire:model="form.points.excused" type="number" step="0.5" label="معذور" />
                        <flux:input wire:model="form.points.absent" type="number" step="0.5" label="غائب" />
                    </div>
                </details>

                <flux:textarea wire:model="form.description" label="وصف (اختياري)" rows="2" />
                <flux:switch wire:model="form.is_active" label="الدرس فعّال" />

                <div class="flex justify-between gap-2">
                    @if ($editingId)
                        <flux:button wire:click="delete({{ $editingId }})" wire:confirm="حذفُ الدرس؟ يبقى حضورُ مواعيده في سجلّ الطلاب ونقاطهم." variant="danger" icon="trash">حذف</flux:button>
                    @endif
                    <div class="ms-auto flex gap-2">
                        <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" data-test="save-lesson">حفظ</flux:button>
                    </div>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="lesson-categories" class="w-full max-w-lg">
            <div class="flex flex-col gap-4">
                <flux:heading size="lg">تصنيفات الدروس</flux:heading>

                <ul class="divide-y divide-line rounded-lg border border-line">
                    @forelse ($this->categories as $category)
                        <li class="flex items-center gap-2 px-3 py-2" wire:key="category-{{ $category->id }}">
                            <span class="size-3 rounded-full" style="background: {{ $category->color ?? '#1F5F5B' }}"></span>
                            <span class="flex-1">{{ $category->name }}</span>
                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editCategory({{ $category->id }})" />
                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="deleteCategory({{ $category->id }})" wire:confirm="حذفُ التصنيف؟ تبقى دروسُه بلا تصنيف." />
                        </li>
                    @empty
                        <li class="px-3 py-4 text-center text-sm text-muted">لا تصنيفات بعد.</li>
                    @endforelse
                </ul>

                <form wire:submit="saveCategory" class="flex items-end gap-2">
                    <flux:input wire:model="categoryForm.name" :label="$editingCategoryId ? 'تعديل التصنيف' : 'تصنيف جديد'" placeholder="سلسلة السيرة النبوية" class="flex-1" data-test="category-name" />
                    <input type="color" wire:model="categoryForm.color" class="h-10 w-12 rounded border border-line" aria-label="اللون">
                    <flux:button type="submit" variant="primary" data-test="save-category">{{ $editingCategoryId ? 'حفظ' : 'إضافة' }}</flux:button>
                </form>
            </div>
        </flux:modal>

        <flux:modal name="lesson-points" class="w-full max-w-md">
            <form wire:submit="savePoints" class="flex flex-col gap-4">
                <flux:heading size="lg">نقاط حضور الدروس</flux:heading>
                <flux:text>تُضاف إلى مجموع الطالب مصدراً مستقلاً، ولكل درسٍ أن يخالفها.</flux:text>
                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model="points.present" type="number" step="0.5" label="حاضر" />
                    <flux:input wire:model="points.late" type="number" step="0.5" label="متأخر" />
                    <flux:input wire:model="points.excused" type="number" step="0.5" label="معذور" />
                    <flux:input wire:model="points.absent" type="number" step="0.5" label="غائب" />
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">حفظ</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
