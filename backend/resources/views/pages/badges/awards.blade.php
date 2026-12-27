<?php

use App\Actions\AwardStudentBadge;
use App\Actions\RevokeStudentBadge;
use App\Concerns\InteractsWithInstitute;
use App\Enums\BadgeKind;
use App\Models\Badge;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Queries\HonourWallQuery;
use App\Support\TeacherCircles;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\UnauthorizedException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * سجلُّ الأوسمة — م.10.3: من نال ماذا ومتى، والمنحُ اليدوي، والسحب، وجدارُ شرف آخر أسبوعٍ أُغلق.
 *
 * يراه حاملُ `badges.award` (المشرف) ويمنح منه؛ ويسحب ما منحه هو، وحاملُ `badges.manage` يسحب أيَّ وسام.
 */
new #[Title('سجلّ الأوسمة')] class extends Component {
    use InteractsWithInstitute, WithPagination;

    #[Url]
    public string $badgeFilter = '';

    public string $studentSearch = '';

    public ?int $studentId = null;

    public ?int $badgeId = null;

    public string $note = '';

    public function mount(): void
    {
        $this->requireInstitute();
    }

    public function updatedBadgeFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function awards(): LengthAwarePaginator
    {
        return StudentBadge::query()
            ->whereHas('student', fn ($query) => TeacherCircles::constrain($query->where('institute_id', $this->institute?->id), $this->ownCircleIds))
            ->when($this->badgeFilter !== '', fn ($query) => $query->where('badge_id', (int) $this->badgeFilter))
            ->with(['badge', 'student', 'awardedBy'])
            ->orderByDesc('awarded_on')
            ->orderByDesc('id')
            ->paginate(25);
    }

    /**
     * @return Collection<int, Badge>
     */
    #[Computed]
    public function badges(): Collection
    {
        return Badge::query()->where('institute_id', $this->institute?->id)->orderBy('sort_order')->get();
    }

    /**
     * @return Collection<int, Badge>
     */
    #[Computed]
    public function manualBadges(): Collection
    {
        return $this->badges->filter(fn (Badge $badge): bool => $badge->kind === BadgeKind::Manual && $badge->is_active)->values();
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function matches(): Collection
    {
        $q = trim($this->studentSearch);

        if (mb_strlen($q) < 2) {
            return new Collection;
        }

        return TeacherCircles::constrain(Student::query()->where('institute_id', $this->institute?->id), $this->ownCircleIds)
            ->where(fn ($query) => $query->where('first_name', 'like', "%{$q}%")
                ->orWhere('family_name', 'like', "%{$q}%")
                ->orWhere('registration_no', 'like', "%{$q}%"))
            ->limit(8)
            ->get();
    }

    #[Computed]
    public function chosen(): ?Student
    {
        return $this->studentId === null ? null : Student::query()->where('institute_id', $this->institute?->id)->find($this->studentId);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function wall(): array
    {
        return app(HonourWallQuery::class)->build($this->institute);
    }

    public function openAward(): void
    {
        $this->reset('studentSearch', 'studentId', 'badgeId', 'note');
        $this->badgeId = $this->manualBadges->first()?->id;
        $this->resetValidation();

        Flux::modal('award-form')->show();
    }

    public function choose(int $id): void
    {
        $this->studentId = $id;
        $this->studentSearch = '';
        unset($this->chosen, $this->matches);
    }

    public function award(): void
    {
        $this->validate([
            'studentId' => ['required', 'integer'],
            'badgeId' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ], attributes: ['studentId' => 'الطالب', 'badgeId' => 'الشارة']);

        $student = Student::query()->where('institute_id', $this->institute->id)->findOrFail($this->studentId);
        $badge = Badge::query()->where('institute_id', $this->institute->id)->findOrFail($this->badgeId);

        try {
            app(AwardStudentBadge::class)->handle($student, $badge, auth()->user(), ['note' => $this->note]);
        } catch (UnauthorizedException|RuntimeException $exception) {
            $this->addError('badgeId', $exception->getMessage());

            return;
        }

        unset($this->awards);
        Flux::modal('award-form')->close();
        Flux::toast(variant: 'success', text: "نال {$student->first_name} وسامَ «{$badge->name}».");
    }

    public function revoke(int $id): void
    {
        $award = StudentBadge::query()
            ->whereHas('student', fn ($query) => TeacherCircles::constrain($query->where('institute_id', $this->institute?->id), $this->ownCircleIds))
            ->findOrFail($id);

        try {
            app(RevokeStudentBadge::class)->handle($award, auth()->user());
        } catch (UnauthorizedException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->awards);
        Flux::toast(variant: 'warning', text: 'سُحب الوسام.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="سجلّ الأوسمة" :subheading="$this->institute?->name">
        <x-slot name="actions">
            @can('badges.manage')
                <flux:button :href="route('badges.index')" icon="cog-6-tooth" wire:navigate>الكتالوج</flux:button>
            @endcan
            <flux:button :href="route('badges.honour-wall')" icon="printer" target="_blank">طباعة جدار الشرف</flux:button>
            <flux:button wire:click="openAward" variant="primary" icon="plus" data-test="award-badge">منح وسام</flux:button>
        </x-slot>
    </x-page-header>

    @if ($this->wall['entries'] !== [])
        <section class="nz-pattern-night flex flex-col gap-4 rounded-xl p-6" data-test="honour-wall">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-display text-2xl text-bronze">جدار الشرف</h2>
                <span class="latin-numerals text-sm text-mist/80"><bdi>{{ $this->wall['from'] }}</bdi> — <bdi>{{ $this->wall['to'] }}</bdi></span>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->wall['entries'] as $entry)
                    <div class="flex items-center gap-3 rounded-lg border border-night-line bg-night-raised p-3">
                        <x-badge-medal :badge="(object) ['name' => $entry['badge'], 'icon' => $entry['icon'], 'tier' => \App\Enums\BadgeTier::tryFrom((string) $entry['tier'])]" size="sm" />
                        <div class="min-w-0">
                            <div class="truncate font-semibold text-mist">{{ $entry['student'] }}</div>
                            <div class="truncate text-sm text-bronze">{{ $entry['badge'] }} · {{ $entry['scope'] }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <div class="flex flex-wrap items-end gap-3">
        <flux:select wire:model.live="badgeFilter" label="الشارة" class="max-w-xs">
            <flux:select.option value="">كلّ الشارات</flux:select.option>
            @foreach ($this->badges as $badge)
                <flux:select.option value="{{ $badge->id }}">{{ $badge->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->awards">
        <flux:table.columns>
            <flux:table.column>الوسام</flux:table.column>
            <flux:table.column>الطالب</flux:table.column>
            <flux:table.column>النطاق والقيمة</flux:table.column>
            <flux:table.column>التاريخ</flux:table.column>
            <flux:table.column>المانح</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->awards as $award)
                <flux:table.row :key="'award-'.$award->id">
                    <flux:table.cell>
                        <div class="flex items-center gap-3">
                            <x-badge-medal :badge="$award->badge" size="sm" />
                            <span class="font-semibold">{{ $award->badge?->name }}</span>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $award->student?->full_name }}</flux:table.cell>
                    <flux:table.cell class="latin-numerals">
                        {{ $award->scope_label }}
                        @if ($award->rank) · المرتبة {{ $award->rank }} @endif
                        @if ($award->value !== null && $award->badge?->metric) · {{ $award->badge->metric->rounded((float) $award->value) }} {{ $award->badge->metric->unit() }} @endif
                        @if ($award->note) <div class="text-sm text-muted">{{ $award->note }}</div> @endif
                    </flux:table.cell>
                    <flux:table.cell class="latin-numerals">{{ $award->awarded_on?->toDateString() }}</flux:table.cell>
                    <flux:table.cell>{{ $award->awardedBy?->name ?? 'آلياً' }}</flux:table.cell>
                    <flux:table.cell>
                        @if (auth()->user()->can('badges.manage') || $award->awarded_by === auth()->id())
                            <flux:button wire:click="revoke({{ $award->id }})" wire:confirm="سحبُ الوسام نهائي ولا يُعاد آلياً. متابعة؟" size="sm" variant="ghost" icon="trash">سحب</flux:button>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center text-muted">لا أوسمةَ ممنوحةً بعد.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="award-form" class="w-full max-w-lg">
        <form wire:submit="award" class="flex flex-col gap-4">
            <flux:heading size="lg">منح وسام</flux:heading>

            @if ($this->chosen)
                <div class="flex items-center justify-between rounded-lg border border-line bg-sunken p-3">
                    <span class="font-semibold">{{ $this->chosen->full_name }}</span>
                    <flux:button wire:click="$set('studentId', null)" size="sm" variant="ghost">تغيير</flux:button>
                </div>
            @else
                <flux:input wire:model.live.debounce.300ms="studentSearch" label="الطالب" placeholder="اكتب اسمه أو رقمه" icon="magnifying-glass" data-test="award-student-search" />
                <div class="flex flex-col gap-1">
                    @foreach ($this->matches as $match)
                        <button type="button" wire:click="choose({{ $match->id }})" class="rounded-md px-3 py-2 text-start hover:bg-sunken" data-test="award-student-option">
                            {{ $match->full_name }} <span class="latin-numerals text-sm text-muted">{{ $match->registration_no }}</span>
                        </button>
                    @endforeach
                </div>
                <flux:error name="studentId" />
            @endif

            <flux:select wire:model="badgeId" label="الوسام" data-test="award-badge-select">
                @foreach ($this->manualBadges as $badge)
                    <flux:select.option value="{{ $badge->id }}">{{ $badge->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:textarea wire:model="note" label="ملاحظة (اختيارية)" rows="2" placeholder="مثال: نظّف المصلّى بعد الدرس" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="confirm-award">منح</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
