<?php

use App\Concerns\InteractsWithInstitute;
use App\Queries\DashboardOverviewQuery;
use App\Queries\OnboardingChecklist;
use App\Queries\PersonalDashboardQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('الصفحة الرئيسية')] class extends Component {
    use InteractsWithInstitute;

    /**
     * طبقة القراءة تُحلّ من الحاوية لا بالحقن في المُنشئ — فمكوّن Livewire يُعاد
     * بناؤه مع كل طلب، والمُنشئ ليس موضع اعتماد.
     */
    private function overview(): DashboardOverviewQuery
    {
        return app(DashboardOverviewQuery::class);
    }

    /**
     * @return array{students: int, enrolled: int, circles: int, teachers: int}
     */
    #[Computed]
    public function counters(): array
    {
        return $this->overview()->counters($this->institute, $this->currentCourse);
    }

    /**
     * @return Collection<int, \App\Models\CourseCircle>
     */
    #[Computed]
    public function courseCircles(): Collection
    {
        return $this->overview()->circles($this->currentCourse);
    }

    /**
     * @return Collection<int, array{date: string, rate: float, sessions: int}>
     */
    #[Computed]
    public function trend(): Collection
    {
        return $this->overview()->trend($this->currentCourse);
    }

    #[Computed]
    public function todayRate(): ?float
    {
        return $this->overview()->rateOn($this->currentCourse, Carbon::today()->toDateString());
    }

    /**
     * من يقرأ الصفحة: إدارةُ المعهد ترى المعهدَ كلَّه، وغيرُها نفسَه وحده.
     *
     * الحدُّ `attendance.amend`: يملكها المشرفُ فما فوق ولا يملكها الأستاذُ ولا الطالبُ ولا وليُّ الأمر —
     * فلا يرى أستاذٌ أرقامَ زملائه، ولا وليُّ أمرٍ أرقامَ المعهد.
     */
    #[Computed]
    public function audience(): string
    {
        $user = auth()->user();

        return match (true) {
            $user->can('attendance.amend') => 'staff',
            $user->teacher !== null => 'teacher',
            $user->guardian !== null => 'guardian',
            $user->student !== null => 'student',
            default => 'none',
        };
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function myCircles(): Collection
    {
        return app(PersonalDashboardQuery::class)->teacherCircles(auth()->user()->teacher, $this->currentCourse);
    }

    /**
     * نسبةُ حضور طلاب الأستاذ: نسبُ حلقاته موزونةً بعدد طلابها، و`null` إن لم تُقَس حلقةٌ منها.
     */
    #[Computed]
    public function myRate(): ?float
    {
        $measured = $this->myCircles->filter(fn (array $row): bool => $row['rate'] !== null && $row['students'] > 0);

        return $measured->isEmpty()
            ? null
            : round($measured->sum(fn (array $row): float => $row['rate'] * $row['students']) / $measured->sum('students'), 1);
    }

    /**
     * بطاقةٌ لكل طالب: الطالبُ نفسُه، أو أبناءُ وليّ الأمر.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function studentCards(): Collection
    {
        $user = auth()->user();
        $students = $this->audience === 'guardian'
            ? $user->guardian->students()->get()
            : collect([$user->student]);

        return $students->map(fn ($student) => app(PersonalDashboardQuery::class)->student($student))->values();
    }

    /**
     * @return array{present: int, absent: int, late: int, excused: int}
     */
    #[Computed]
    public function statusBreakdown(): array
    {
        return $this->overview()->statusBreakdown($this->currentCourse);
    }

    /**
     * ✅ م.11.8a — «ابدأ هنا» لمن يدير إعدادات المعهد (المدير)، حتى تكتمل خطواتُه.
     *
     * @return list<array{key: string, title: string, hint: string, done: bool, route: string}>
     */
    #[Computed]
    public function onboarding(): array
    {
        if ($this->institute === null || ! auth()->user()->can('settings.manage')) {
            return [];
        }

        $steps = app(OnboardingChecklist::class)->steps($this->institute);

        return collect($steps)->every(fn (array $step): bool => $step['done']) ? [] : $steps;
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الصفحة الرئيسية" :subheading="$this->institute?->name">
        @can('attendance.take')
            <x-slot name="actions">
                <flux:button :href="route('attendance.index')" wire:navigate variant="primary" icon="clipboard-document-check">تفقّد اليوم</flux:button>
            </x-slot>
        @endcan
    </x-page-header>

    {{-- الحديثُ الذي سُمّي منه النظام، كما في الموقع وفي رئيسيّة كل تطبيق. --}}
    <x-hadith aria-label="حديث" data-test="home-hadith" />

    {{-- ✅ م.11.8a — «ابدأ هنا»: ما بقي على المعهد الجديد حتى أوّل تفقّد، ويختفي حين يكتمل. --}}
    @if ($this->onboarding !== [])
        @php($done = collect($this->onboarding)->where('done', true)->count())
        <section class="rounded-xl border border-line bg-raised p-6" data-test="onboarding" aria-labelledby="onboarding-title">
            @if (session('signed_up'))
                <flux:callout variant="success" icon="sparkles" heading="أهلاً بك في نزلاً، أُنشئ معهدُك." class="mb-4" />
            @endif

            <div class="mb-4 flex items-center justify-between gap-4">
                <flux:heading size="lg" id="onboarding-title">ابدأ هنا</flux:heading>
                <span class="latin-numerals text-sm text-ink-muted">{{ $done }} من {{ count($this->onboarding) }}</span>
            </div>

            <ol class="grid gap-2 sm:grid-cols-2">
                @foreach ($this->onboarding as $step)
                    <li>
                        <a href="{{ route($step['route']) }}" wire:navigate @class([
                            'flex items-start gap-3 rounded-lg border p-3 transition-colors',
                            'border-line opacity-70' => $step['done'],
                            'border-line hover:border-primary' => ! $step['done'],
                        ]) data-test="onboarding-{{ $step['key'] }}">
                            <flux:icon :icon="$step['done'] ? 'check-circle' : 'arrow-left-circle'" variant="mini" @class(['mt-0.5 size-5 shrink-0', 'text-primary' => ! $step['done'], 'text-lime-600' => $step['done']]) />
                            <span>
                                <span @class(['block font-medium', 'line-through' => $step['done']])>{{ $step['title'] }}</span>
                                <span class="block text-sm text-ink-muted">{{ $step['hint'] }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($this->audience === 'teacher')
        {{-- رئيسيّةُ الأستاذ: حلقاتُه وحدها — طلابُها وجلسةُ اليوم ونسبةُ حضورها. --}}
        <div class="grid gap-4 sm:grid-cols-3" data-test="teacher-dashboard">
            {{-- حضورُ طلابه أهمُّ أرقامه تربوياً: متوسّطُ حلقاته بعدد طلاب كلٍّ منها. --}}
            <x-stat-card featured icon="clipboard-document-check" class="sm:col-span-3" label="نسبة حضور طلابي" :value="$this->myRate === null ? '—' : $this->myRate.'%'" :hint="$this->myRate === null ? 'لم يُسجَّل تفقّدٌ في حلقاتك بعد' : 'في الدورة الجارية'" />
            <x-stat-card label="حلقاتي" :value="$this->myCircles->count()" />
            <x-stat-card label="طلابي" :value="$this->myCircles->sum('students')" tone="gold" />
            <x-stat-card label="جلسات اليوم المفتوحة" :value="$this->myCircles->whereNotNull('today')->count().' من '.$this->myCircles->count()" tone="ink" />
        </div>

        <div class="rounded-xl border border-line bg-raised">
            <div class="border-b border-line p-4">
                <flux:heading size="lg">حلقاتي في {{ $this->currentCourse?->name ?? 'الدورة الجارية' }}</flux:heading>
            </div>

            @if ($this->myCircles->isEmpty())
                <flux:text class="p-6 text-center">لم تُسنَد إليك حلقةٌ في الدورة الجارية بعد.</flux:text>
            @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>الحلقة</flux:table.column>
                        <flux:table.column>الدوام</flux:table.column>
                        <flux:table.column>الطلاب</flux:table.column>
                        <flux:table.column>جلسة اليوم</flux:table.column>
                        <flux:table.column>نسبة الحضور</flux:table.column>
                        <flux:table.column></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->myCircles as $row)
                            <flux:table.row :key="$row['courseCircle']->id">
                                <flux:table.cell class="font-medium">{{ $row['courseCircle']->circle->name }}</flux:table.cell>
                                <flux:table.cell>{{ $row['courseCircle']->shift->name }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row['students'] }}</flux:table.cell>
                                <flux:table.cell>
                                    @if ($row['today'] === null)
                                        <flux:badge size="sm" color="zinc">لم تُفتح</flux:badge>
                                    @else
                                        <flux:badge size="sm" :color="$row['today'] === 'draft' ? 'amber' : 'green'">{{ App\Enums\SessionStatus::from($row['today'])->label() }}</flux:badge>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell class="latin-numerals"><x-attendance-rate :rate="$row['rate']" /></flux:table.cell>
                                <flux:table.cell>
                                    <flux:button :href="route('attendance.take', $row['courseCircle'])" wire:navigate size="sm" icon="clipboard-document-check">التفقّد</flux:button>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </div>
    @elseif (in_array($this->audience, ['guardian', 'student'], true))
        {{-- رئيسيّةُ الطالب ووليّ الأمر: بطاقةٌ لكل طالب بحضوره ورتبته ونقاطه ومحفوظاته — لا أرقامَ المعهد. --}}
        <div class="grid gap-4 lg:grid-cols-2" data-test="students-dashboard">
            @forelse ($this->studentCards as $card)
                <div class="flex flex-col gap-4 rounded-xl border border-line bg-raised p-5" wire:key="card-{{ $card['student']->id }}">
                    <div class="flex items-center gap-3">
                        <flux:avatar icon="user" />
                        <div>
                            <flux:heading size="lg">{{ $card['student']->full_name }}</flux:heading>
                            <flux:text size="sm">{{ $card['circle'] ?? 'غير مسجَّل في حلقة' }}</flux:text>
                        </div>
                    </div>

                    {{-- ما حفظه أهمُّ أرقام الطالب تربوياً. --}}
                    <x-stat-card featured icon="book-open" label="الأجزاء المحفوظة" :value="count($card['memorized'])" :hint="$card['current'] === null ? 'من 30 جزءاً' : 'يحفظ الآن الجزء '.$card['current']" />

                    <div class="grid grid-cols-3 gap-3 *:p-3 [&_.font-display]:text-xl 2xl:[&_.font-display]:text-3xl">
                        <x-stat-card label="نسبة الحضور" :value="$card['rate'] === null ? '—' : $card['rate'].'%'" />
                        <x-stat-card label="الترتيب في الحلقة" :value="$card['rank'] === null ? '—' : $card['rank'].' من '.$card['peers']" tone="gold" />
                        <x-stat-card label="النقاط" :value="rtrim(rtrim(number_format((float) $card['points'], 2, '.', ''), '0'), '.')" tone="ink" />
                    </div>

                    <x-attendance-breakdown :breakdown="$card['attendance']" heading="توزيع الحضور" />

                    <div>
                        <flux:text size="sm" class="mb-2">المحفوظات</flux:text>
                        <x-juz-progress :memorized="$card['memorized']" :current="$card['current']" />
                    </div>
                </div>
            @empty
                <flux:text>لا طلابَ مرتبطون بهذا الحساب.</flux:text>
            @endforelse
        </div>
    {{-- حسابٌ بلا معهد يُخبَر بذلك قبل «لا بيانات»: الربطُ بالمعهد هو ما ينقصه، وهو ما يطلبه من مشرفه --}}
    @elseif ($this->institute === null)
        <x-no-institute />
    @elseif ($this->audience === 'none')
        <flux:text>لا بياناتٍ تُعرض لهذا الحساب.</flux:text>
    @else
        @if ($this->currentCourse === null)
            <flux:callout icon="calendar-days" variant="warning">
                <flux:callout.heading>لا توجد دورة جارية</flux:callout.heading>
                <flux:callout.text>أنشئ دورة وفعّلها ليبدأ التسجيل والتفقّد.</flux:callout.text>
                <x-slot name="actions">
                    <flux:button :href="route('courses.index')" wire:navigate variant="primary" size="sm">إدارة الدورات</flux:button>
                </x-slot>
            </flux:callout>
        @endif

        <div class="grid gap-4 sm:grid-cols-3 xl:grid-cols-5">
            {{-- حضورُ اليوم أهمُّ أرقام الإدارة تربوياً، وما عداه أعدادٌ لا تتبدّل كلَّ يوم. --}}
            <x-stat-card
                featured
                icon="clipboard-document-check"
                class="sm:col-span-3 xl:col-span-2"
                label="نسبة حضور اليوم"
                :value="$this->todayRate !== null ? $this->todayRate.'%' : '—'"
                :hint="$this->todayRate === null ? 'لم تُغلق جلسات اليوم بعد' : null"
                :href="auth()->user()->can('attendance.view') ? route('attendance.index') : null"
            />
            <x-stat-card label="الطلاب في المعهد" :value="$this->counters['students']" :href="auth()->user()->can('students.manage') ? route('students.index') : null" />
            {{-- يفتح الطلابَ الذين لم يُسجَّلوا في حلقةٍ بعد: هم ما ينتظر المشرفَ من هذا الرقم. --}}
            <x-stat-card label="المسجَّلون في الدورة الجارية" :value="$this->counters['enrolled']" tone="gold" :href="auth()->user()->can('students.manage') ? route('students.index', ['circle' => 'none']) : null" />
            <x-stat-card label="الحلقات المفعلة" :value="$this->counters['circles']" :href="auth()->user()->can('circles.manage') ? route('circles.index') : null" />
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <x-attendance-trend :points="$this->trend" class="lg:col-span-2" />
            <x-attendance-breakdown :breakdown="$this->statusBreakdown" />
        </div>

        <div class="rounded-xl border border-line bg-raised">
            <div class="border-b border-line p-4">
                <flux:heading size="lg">حلقات {{ $this->currentCourse?->name ?? 'الدورة' }}</flux:heading>
            </div>

            @if ($this->courseCircles->isEmpty())
                <flux:text class="p-6 text-center">لا توجد حلقات مفعّلة في هذه الدورة بعد.</flux:text>
            @else
                {{-- 🔄 1.1.0 — كلُّ دوامٍ بعنوانه وجدولِه، والحلقاتُ فيه برتبتها: الترتيبُ داخلَ الدوام، فلا يختلط دوامان في جدول. --}}
                @foreach ($this->courseCircles->groupBy('shift_id') as $shiftCircles)
                    @php($shift = $shiftCircles->first()->shift)

                    <div @class(['border-line', 'border-t' => ! $loop->first]) data-test="dashboard-shift">
                        <div class="flex flex-wrap items-center gap-2 px-4 pt-4">
                            <span class="nz-tag nz-tag--bronze">{{ $shift->name }}</span>
                            <flux:text size="sm">{{ implode(' · ', $shift->weekdayLabels()) }}</flux:text>
                            <flux:text size="sm" class="latin-numerals ms-auto">{{ $shiftCircles->count() }} حلقة</flux:text>
                        </div>

                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column>الترتيب</flux:table.column>
                                <flux:table.column>الحلقة</flux:table.column>
                                <flux:table.column>الأستاذ</flux:table.column>
                                <flux:table.column>الطلاب</flux:table.column>
                                <flux:table.column>النسبة التراكمية</flux:table.column>
                            </flux:table.columns>

                            <flux:table.rows>
                                @foreach ($shiftCircles->sortBy(fn ($courseCircle) => $courseCircle->standing?->overall_rank_in_shift ?? PHP_INT_MAX) as $courseCircle)
                                    <flux:table.row :key="$courseCircle->id">
                                        <flux:table.cell class="latin-numerals">
                                            @if ($courseCircle->standing?->overall_rank_in_shift)
                                                <flux:badge size="sm" :color="$courseCircle->standing->overall_rank_in_shift === 1 ? 'amber' : 'zinc'">
                                                    {{ $courseCircle->standing->overall_rank_in_shift }}
                                                </flux:badge>
                                            @else
                                                —
                                            @endif
                                        </flux:table.cell>
                                        <flux:table.cell>
                                            <flux:link :href="route('circles.show', $courseCircle)" wire:navigate>
                                                {{ $courseCircle->circle->name }}
                                            </flux:link>
                                        </flux:table.cell>
                                        <flux:table.cell>{{ $courseCircle->currentTeachers->pluck('display_name')->join('، ') ?: '—' }}</flux:table.cell>
                                        <flux:table.cell class="latin-numerals">{{ $courseCircle->active_enrollments_count }}</flux:table.cell>
                                        <flux:table.cell class="latin-numerals">
                                            <x-attendance-rate :rate="$courseCircle->standing?->attendance_rate" />
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    </div>
                @endforeach
            @endif
        </div>
    @endif
</div>
