<?php

use App\Actions\SaveBadge;
use App\Actions\SeedDefaultBadges;
use App\Concerns\InteractsWithInstitute;
use App\Enums\BadgeCategory;
use App\Enums\BadgeKind;
use App\Enums\BadgeMetric;
use App\Enums\BadgePeriod;
use App\Enums\BadgeScope;
use App\Enums\BadgeTier;
use App\Models\Badge;
use App\Support\BadgeForm;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * كتالوجُ الشارات — م.10.3. يبدأ المعهدُ بالكتالوج الافتراضي (DefaultBadges) ثم يوقف ما لا يريد،
 * ويغيّر العتبةَ وعددَ الأوائل والنطاق، ويضيف شاراته اليدوية ويحدّد ما يمنحه الأستاذ منها.
 */
new #[Title('الشارات')] class extends Component {
    use InteractsWithInstitute;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->requireInstitute();

        if ($this->institute !== null) {
            app(SeedDefaultBadges::class)->ensure($this->institute);
        }
    }

    /**
     * @return Collection<string, Collection<int, Badge>>
     */
    #[Computed]
    public function catalog(): Collection
    {
        return Badge::query()
            ->where('institute_id', $this->institute?->id)
            ->withCount('awards')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Badge $badge): string => $badge->category->value);
    }

    public function describe(Badge $badge): string
    {
        $unit = $badge->metric?->unit();
        $threshold = $badge->threshold === null ? null : rtrim(rtrim((string) $badge->threshold, '0'), '.');

        return match ($badge->kind) {
            BadgeKind::Milestone => "عند بلوغ {$threshold} {$unit} من «{$badge->metric?->label()}» — مرّةً واحدة",
            BadgeKind::PeriodLeader => sprintf(
                '%s في %s %s بمقياس «%s»%s',
                $badge->top_n > 1 ? "الأوائل الـ{$badge->top_n}" : 'الأوّل',
                $badge->scope?->label(),
                match ($badge->period) {
                    BadgePeriod::Week => 'كلَّ أسبوع',
                    BadgePeriod::Month => 'كلَّ شهر',
                    default => 'في نهاية الدورة',
                },
                $badge->metric?->label(),
                $badge->min_value ? ' (بحدٍّ أدنى '.rtrim(rtrim((string) $badge->min_value, '0'), '.').')' : '',
            ),
            BadgeKind::Streak => "«{$badge->metric?->label()}» {$threshold}{$unit} طوالَ {$badge->period?->label()}، بحدٍّ أدنى {$badge->min_sessions} جلسات",
            BadgeKind::Manual => $badge->teacher_can_award ? 'يدوية — يمنحها الأستاذ لطلاب حلقته والمشرف' : 'يدوية — يمنحها المشرف والمدير',
        };
    }

    public function create(): void
    {
        abort_unless((bool) auth()->user()?->can('badges.manage'), 403);

        $this->editingId = null;
        $this->form = [
            'name' => '', 'description' => '', 'icon' => 'medal', 'tier' => 'bronze', 'category' => 'service',
            'kind' => 'manual', 'metric' => null, 'threshold' => null, 'period' => 'week', 'scope' => 'circle',
            'top_n' => 1, 'min_value' => null, 'min_sessions' => 4, 'teacher_can_award' => true, 'is_active' => true,
        ];
        $this->resetValidation();

        Flux::modal('badge-form')->show();
    }

    public function edit(int $id): void
    {
        abort_unless((bool) auth()->user()?->can('badges.manage'), 403);

        $badge = $this->owned($id);

        $this->editingId = $badge->id;
        $this->form = [
            'name' => $badge->name,
            'description' => $badge->description,
            'icon' => $badge->icon,
            'tier' => $badge->tier->value,
            'category' => $badge->category->value,
            'kind' => $badge->kind->value,
            'metric' => $badge->metric?->value,
            'threshold' => $badge->threshold === null ? null : (float) $badge->threshold,
            'period' => $badge->period?->value ?? 'week',
            'scope' => $badge->scope?->value ?? 'circle',
            'top_n' => $badge->top_n,
            'min_value' => $badge->min_value === null ? null : (float) $badge->min_value,
            'min_sessions' => $badge->min_sessions ?? 4,
            'teacher_can_award' => $badge->teacher_can_award,
            'is_active' => $badge->is_active,
        ];
        $this->resetValidation();

        Flux::modal('badge-form')->show();
    }

    public function save(): void
    {
        abort_unless((bool) auth()->user()?->can('badges.manage'), 403);

        $rules = collect(BadgeForm::rules($this->form['kind'] ?? null))
            ->mapWithKeys(fn (array $rule, string $key): array => ["form.$key" => $rule])
            ->all();

        $validated = $this->validate($rules, attributes: [
            'form.name' => 'الاسم', 'form.threshold' => 'العتبة', 'form.metric' => 'المقياس',
            'form.period' => 'الفترة', 'form.scope' => 'النطاق',
        ])['form'];

        app(SaveBadge::class)->handle($this->institute, $validated, $this->editingId ? $this->owned($this->editingId) : null);

        unset($this->catalog);
        Flux::modal('badge-form')->close();
        Flux::toast(variant: 'success', text: 'حُفظت الشارة.');
    }

    public function toggle(int $id): void
    {
        abort_unless((bool) auth()->user()?->can('badges.manage'), 403);

        $badge = $this->owned($id);
        $badge->update(['is_active' => ! $badge->is_active]);

        unset($this->catalog);
    }

    public function delete(int $id): void
    {
        abort_unless((bool) auth()->user()?->can('badges.manage'), 403);

        $this->owned($id)->delete();

        unset($this->catalog);
        Flux::modal('badge-form')->close();
        Flux::toast(variant: 'warning', text: 'حُذفت الشارة — وتبقى أوسمتُها الممنوحة في سجلّ أصحابها.');
    }

    private function owned(int $id): Badge
    {
        return Badge::query()->where('institute_id', $this->institute?->id)->findOrFail($id);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الشارات" :subheading="$this->institute?->name">
        <x-slot name="actions">
            @canany(['badges.manage', 'badges.award'])
                <flux:button :href="route('badges.awards')" icon="medal" wire:navigate>سجلّ المنح</flux:button>
            @endcanany
            @can('badges.manage')
                <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-badge">شارة جديدة</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <flux:text>
        تُمنح الشارات الآلية وحدها: العتباتُ فور بلوغها، وأوائلُ الأسبوع والشهر والدورة ليلةَ انتهاء الفترة.
        واليدويةُ يمنحها الأستاذ لطلاب حلقته (ما أذنتَ له به) والمشرفُ لأي طالب. الشارةُ تكريمٌ بلا نقاط.
    </flux:text>

    @foreach (BadgeCategory::cases() as $category)
        @continue(! $this->catalog->has($category->value))

        <section class="flex flex-col gap-3" data-test="badge-category-{{ $category->value }}">
            <flux:heading size="lg">{{ $category->label() }}</flux:heading>

            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->catalog[$category->value] as $badge)
                    <div wire:key="badge-{{ $badge->id }}" @class([
                        'flex items-start gap-4 rounded-xl border border-line bg-raised p-4',
                        'opacity-60' => ! $badge->is_active,
                    ])>
                        <x-badge-medal :badge="$badge" :locked="! $badge->is_active" />

                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-ink">{{ $badge->name }}</span>
                                <span class="nz-tag">{{ $badge->kind->label() }}</span>
                            </div>
                            <flux:text size="sm">{{ $this->describe($badge) }}</flux:text>
                            <flux:text size="sm" class="latin-numerals">مُنحت {{ $badge->awards_count }} مرّة</flux:text>

                            @can('badges.manage')
                                <div class="mt-1 flex items-center gap-2">
                                    <flux:switch :checked="$badge->is_active" wire:click="toggle({{ $badge->id }})" label="فعّالة" align="left" />
                                    <flux:button wire:click="edit({{ $badge->id }})" size="sm" variant="ghost" icon="pencil" class="ms-auto">تعديل</flux:button>
                                </div>
                            @endcan
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    @can('badges.manage')
    <flux:modal name="badge-form" class="w-full max-w-xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'تعديل شارة' : 'شارة جديدة' }}</flux:heading>

            <flux:input wire:model="form.name" label="الاسم" data-test="badge-name" />
            <flux:textarea wire:model="form.description" label="الوصف (اختياري)" rows="2" />

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:select wire:model="form.icon" label="الأيقونة">
                    @foreach (Badge::ICONS as $icon)
                        <flux:select.option value="{{ $icon }}">{{ Badge::ICON_LABELS[$icon] ?? $icon }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.tier" label="الرتبة">
                    @foreach (BadgeTier::options() as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="form.category" label="المجال">
                    @foreach (BadgeCategory::options() as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:select wire:model.live="form.kind" label="كيف تُنال" data-test="badge-kind">
                @foreach (BadgeKind::options() as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            @if (($form['kind'] ?? 'manual') !== 'manual')
                <flux:select wire:model="form.metric" label="المقياس" placeholder="اختر المقياس" data-test="badge-metric">
                    @foreach (BadgeMetric::options() as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if (in_array($form['kind'] ?? null, ['milestone', 'streak'], true))
                <flux:input wire:model="form.threshold" type="number" step="0.01" label="العتبة" data-test="badge-threshold" />
            @endif

            @if (in_array($form['kind'] ?? null, ['period_leader', 'streak'], true))
                <flux:select wire:model="form.period" label="الفترة">
                    @foreach (BadgePeriod::options() as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if (($form['kind'] ?? null) === 'period_leader')
                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:select wire:model="form.scope" label="النطاق">
                        @foreach (BadgeScope::options() as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="form.top_n" type="number" min="1" label="عدد الأوائل" />
                    <flux:input wire:model="form.min_value" type="number" step="0.01" label="الحدّ الأدنى" />
                </div>
            @endif

            @if (($form['kind'] ?? null) === 'streak')
                <flux:input wire:model="form.min_sessions" type="number" min="1" label="أدنى عدد للجلسات" />
            @endif

            @if (($form['kind'] ?? null) === 'manual')
                <flux:checkbox wire:model="form.teacher_can_award" label="يمنحها الأستاذ لطلاب حلقته" description="وإلا فالمشرف والمدير وحدهما." />
            @endif

            <flux:checkbox wire:model="form.is_active" label="فعّالة" />

            <div class="flex justify-between gap-2">
                @if ($editingId)
                    <flux:button wire:click="delete({{ $editingId }})" wire:confirm="تُحذف الشارة من الكتالوج وتبقى أوسمتُها الممنوحة. متابعة؟" variant="danger" icon="trash">حذف</flux:button>
                @endif
                <div class="ms-auto flex gap-2">
                    <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="save-badge">حفظ</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
    @endcan
</div>
