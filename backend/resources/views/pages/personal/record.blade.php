<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\Student;
use App\Queries\BadgeCohortQuery;
use App\Queries\GuardianChildrenQuery;
use App\Queries\JuzExamQuery;
use App\Queries\JuzProgressQuery;
use App\Queries\LibraryCatalogQuery;
use App\Queries\LibraryLeaderboardQuery;
use App\Queries\ReaderProfileQuery;
use App\Queries\RecitationLogQuery;
use App\Queries\StudentBadgesQuery;
use App\Queries\StudentBehaviorQuery;
use App\Queries\StudentLessonsQuery;
use App\Queries\StudentPointsQuery;
use App\Queries\StudentProfileQuery;
use App\Support\InstituteFeatures;
use App\Support\LibrarySettings;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * سجلُّ الطالب كما يقرؤه هو ووليُّ أمره — نظيرُ أبواب «حضوري» و«حفظي» و«سلوكي» و«إنجازاتي» و«مكتبتي»
 * و«دروسي» في التطبيق، من الاستعلامات نفسِها التي تقرؤها نقاطُ `/student/me` و`/guardian/children`.
 *
 * والحصرُ في [student]: الطالبُ نفسُه، أو ابنٌ يخرج من علاقة وليّ الأمر — وابنُ غيرِه 404.
 */
new class extends Component {
    use InteractsWithInstitute, WithPagination;

    public const SECTIONS = [
        'attendance' => 'الحضور',
        'memorization' => 'الحفظ',
        'behavior' => 'السلوك',
        'achievements' => 'الإنجازات',
        'library' => 'المكتبة',
        'lessons' => 'الدروس الجماعية',
    ];

    #[Locked]
    public string $section = 'attendance';

    #[Locked]
    public ?string $child = null;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'month')]
    public string $period = 'month';

    public function mount(string $section, ?string $child = null): void
    {
        $this->section = $section;
        $this->child = $child;

        abort_unless(array_key_exists($section, $this->tabs), 404);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function student(): Student
    {
        $user = auth()->user();

        if ($this->child !== null) {
            abort_if($user->guardian === null, 404);

            return app(GuardianChildrenQuery::class)->child($user->guardian, $this->child);
        }

        return $user->student ?? abort(404);
    }

    /**
     * ما أوقفه المعهد (المكتبة، الدروس الجماعية) لا يظهر بابُه ولا تُفتح صفحتُه.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function tabs(): array
    {
        $institute = $this->student->institute;

        return collect(self::SECTIONS)
            ->reject(fn (string $label, string $key): bool => ($key === 'library' && ! LibrarySettings::for($institute)->enabled())
                || ($key === 'lessons' && ! InstituteFeatures::enabled($institute, 'lessons')))
            ->all();
    }

    public function url(string $section): string
    {
        return $this->child === null
            ? route('personal.record', $section)
            : route('personal.child', [$this->child, $section]);
    }

    /**
     * بياناتُ الباب المفتوح وحده: لا يُقرأ سجلُّ المكتبة لمن فتح الحضور.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function data(): array
    {
        $student = $this->student;

        return match ($this->section) {
            'attendance' => [
                'summary' => app(StudentProfileQuery::class)->attendanceSummary($student),
                'trend' => app(StudentProfileQuery::class)->attendanceTrend($student),
                'recent' => app(StudentProfileQuery::class)->recentAttendances($student, 30),
            ],
            'memorization' => [
                'juz' => app(JuzProgressQuery::class)->forStudent($student->id),
                'progress' => app(StudentProfileQuery::class)->progressByCurriculum($student),
                'points' => $this->points(),
                'recitations' => app(RecitationLogQuery::class)->forStudent($student),
                'exams' => app(JuzExamQuery::class)->forStudent($student)['data'],
            ],
            'behavior' => app(StudentBehaviorQuery::class)->for($student),
            'achievements' => app(StudentBadgesQuery::class)->for($student),
            'library' => [
                'profile' => app(ReaderProfileQuery::class)->for($student, withLeaderboard: false),
                'board' => app(LibraryLeaderboardQuery::class)->build(
                    $student->institute,
                    $this->period,
                    $student,
                    app(BadgeCohortQuery::class)->members($student->institute)[$student->id]['level'] ?? null,
                ),
            ],
            'lessons' => app(StudentLessonsQuery::class)->for($student),
        };
    }

    #[Computed]
    public function books(): LengthAwarePaginator
    {
        return app(LibraryCatalogQuery::class)->search($this->student->institute, ['q' => $this->search], 12);
    }

    /**
     * @return array<string, float>
     */
    private function points(): array
    {
        $course = $this->student->institute?->currentCourse();

        return $course === null
            ? StudentPointsQuery::EMPTY
            : app(StudentPointsQuery::class)->forStudent($this->student, $course->starts_on->toDateString(), $course->ends_on->toDateString());
    }

    public function render()
    {
        return $this->view()->title(self::SECTIONS[$this->section].' — '.$this->student->full_name);
    }
}; ?>

@php
    $number = fn ($value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $statusColor = fn (string $status): string => match ($status) {
        'present' => 'green', 'absent' => 'red', 'late' => 'amber', default => 'zinc',
    };
    $data = $this->data;
@endphp

<div class="flex w-full flex-col gap-6">
    <x-page-header :heading="self::SECTIONS[$section]" :subheading="$this->student->full_name.' · '.$this->student->institute?->name" />

    <nav class="flex gap-2 overflow-x-auto pb-1" aria-label="أقسام السجل" data-test="record-tabs">
        @foreach ($this->tabs as $key => $label)
            <flux:button :href="$this->url($key)" wire:navigate size="sm" :variant="$key === $section ? 'primary' : 'ghost'" class="shrink-0">{{ $label }}</flux:button>
        @endforeach
    </nav>

    @if ($section === 'attendance')
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-stat-card label="حاضر" :value="$data['summary']['present']" />
            <x-stat-card label="غائب" :value="$data['summary']['absent']" tone="danger" />
            <x-stat-card label="متأخّر" :value="$data['summary']['late']" tone="gold" />
            <x-stat-card label="غائب بعذر" :value="$data['summary']['excused']" tone="ink" />
        </div>

        <x-attendance-trend :points="$data['trend']" heading="منحنى الحضور — آخر شهر" />

        <section class="rounded-xl border border-line bg-raised">
            <flux:heading size="lg" class="border-b border-line p-4">آخر التفقّدات</flux:heading>
            @if ($data['recent']->isEmpty())
                <flux:text class="p-6 text-center">لا توجد سجلات حضور بعد.</flux:text>
            @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>التاريخ</flux:table.column>
                        <flux:table.column>الحالة</flux:table.column>
                        <flux:table.column>دقائق التأخر</flux:table.column>
                        <flux:table.column>ملاحظة</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($data['recent'] as $row)
                            <flux:table.row :key="$row->id">
                                <flux:table.cell class="latin-numerals">{{ $row->attendanceSession?->session_date?->toDateString() }}</flux:table.cell>
                                <flux:table.cell><flux:badge size="sm" :color="$statusColor($row->status->value)">{{ $row->status->label() }}</flux:badge></flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row->late_minutes ?: '—' }}</flux:table.cell>
                                <flux:table.cell class="whitespace-normal">{{ $row->note ?: '—' }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </section>
    @elseif ($section === 'memorization')
        <section class="rounded-xl border border-line bg-raised p-5">
            <x-juz-progress :memorized="$data['juz']['memorized']" :current="$data['juz']['current']" />
        </section>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-stat-card label="مجموع النقاط في الدورة" :value="$number($data['points']['total'])" tone="gold" />
            <x-stat-card label="من القرآن" :value="$number($data['points']['quran'])" />
            <x-stat-card label="من الحديث والمتون" :value="$number($data['points']['hadith'] + $data['points']['mutun'])" tone="ink" />
            <x-stat-card label="من الحضور" :value="$number($data['points']['attendance'])" tone="ink" />
        </div>

        <section class="rounded-xl border border-line bg-raised">
            <flux:heading size="lg" class="border-b border-line p-4">سجل التسميع</flux:heading>
            @if ($data['recitations'] === [])
                <flux:text class="p-6 text-center">لا يوجد تسميع مسجَّل بعد.</flux:text>
            @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>التاريخ</flux:table.column>
                        <flux:table.column>النوع</flux:table.column>
                        <flux:table.column>من — إلى</flux:table.column>
                        <flux:table.column>التقدير</flux:table.column>
                        <flux:table.column>النقاط</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($data['recitations'] as $row)
                            <flux:table.row :key="$row['uuid']">
                                <flux:table.cell class="latin-numerals">{{ $row['date'] }}</flux:table.cell>
                                <flux:table.cell>{{ $row['type_label'] }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $row['from_surah_name'] }} {{ $row['from_ayah'] }} — {{ $row['to_surah_name'] === $row['from_surah_name'] ? '' : $row['to_surah_name'] }} {{ $row['to_ayah'] }}</flux:table.cell>
                                <flux:table.cell>{{ $row['grade_label'] ?? '—' }}</flux:table.cell>
                                <flux:table.cell class="latin-numerals">{{ $number($row['points']) }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </section>

        <section class="rounded-xl border border-line bg-raised">
            <flux:heading size="lg" class="border-b border-line p-4">الاختبارات</flux:heading>
            @forelse ($data['exams'] as $exam)
                <div class="flex flex-wrap items-center gap-3 border-b border-line p-4 last:border-0">
                    <span class="font-medium latin-numerals">الجزء {{ $exam['juz'] }}</span>
                    <flux:badge size="sm" :color="$exam['passed'] ? 'green' : 'red'">{{ $exam['passed'] ? 'ناجح' : 'لم ينجح' }}</flux:badge>
                    <span class="latin-numerals">{{ $number($exam['score']) }}</span>
                    <flux:text size="sm" class="latin-numerals ms-auto">{{ $exam['examined_on'] }}</flux:text>
                </div>
            @empty
                <flux:text class="p-6 text-center">لا اختبارات بعد.</flux:text>
            @endforelse
        </section>

        @foreach ($data['progress']->reject(fn ($entries) => $entries->every(fn ($entry) => $entry->curriculumItem?->juz() !== null)) as $curriculum => $entries)
            <section class="rounded-xl border border-line bg-raised p-4">
                <flux:heading size="lg" class="mb-3">{{ $curriculum }}</flux:heading>
                <div class="flex flex-wrap gap-2">
                    @foreach ($entries as $entry)
                        <flux:badge size="sm" :color="in_array($entry->status->value, ['memorized', 'mastered'], true) ? 'green' : 'zinc'">{{ $entry->curriculumItem?->name }} · {{ $entry->status->label() }}</flux:badge>
                    @endforeach
                </div>
            </section>
        @endforeach
    @elseif ($section === 'behavior')
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-stat-card label="ثناء" :value="$data['summary']['positive']" />
            <x-stat-card label="تنبيه" :value="$data['summary']['negative']" tone="danger" />
            <x-stat-card label="ملاحظات" :value="$data['summary']['neutral']" tone="ink" />
            <x-stat-card label="نقاط السلوك" :value="$number($data['summary']['behavior_points'])" tone="gold" />
        </div>

        @if ($data['traits'] !== [])
            <section class="rounded-xl border border-line bg-raised p-4">
                <flux:heading size="lg" class="mb-3">الصفات</flux:heading>
                <div class="flex flex-wrap gap-2">
                    @foreach ($data['traits'] as $trait)
                        <flux:badge :color="$trait['polarity'] === 'positive' ? 'green' : ($trait['polarity'] === 'negative' ? 'red' : 'zinc')">{{ $trait['name'] }}{{ $trait['note'] ? ' · '.$trait['note'] : '' }}</flux:badge>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="rounded-xl border border-line bg-raised">
            <flux:heading size="lg" class="border-b border-line p-4">ملاحظات الأساتذة</flux:heading>
            @forelse ($data['notes'] as $note)
                <div class="flex flex-col gap-1 border-b border-line p-4 last:border-0">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($note['polarity'])
                            <flux:badge size="sm" :color="$note['polarity'] === 'positive' ? 'green' : 'red'">{{ \App\Enums\NotePolarity::tryFrom($note['polarity'])?->label() }}</flux:badge>
                        @endif
                        <flux:text size="sm" class="latin-numerals">{{ $note['date'] }} · {{ $note['circle'] }}</flux:text>
                    </div>
                    <p>{{ $note['note'] }}</p>
                </div>
            @empty
                <flux:text class="p-6 text-center">لا ملاحظات بعد.</flux:text>
            @endforelse
        </section>

        @if ($data['points'] !== [])
            <section class="rounded-xl border border-line bg-raised">
                <flux:heading size="lg" class="border-b border-line p-4">نقاط السلوك</flux:heading>
                @foreach ($data['points'] as $point)
                    <div class="flex flex-wrap items-center gap-3 border-b border-line p-4 last:border-0">
                        <span class="latin-numerals font-medium">{{ $number($point['points']) }}</span>
                        <span>{{ $point['note'] ?: '—' }}</span>
                        <flux:text size="sm" class="latin-numerals ms-auto">{{ $point['date'] }}</flux:text>
                    </div>
                @endforeach
            </section>
        @endif
    @elseif ($section === 'achievements')
        <section class="rounded-xl border border-line bg-raised p-5">
            <flux:heading size="lg" class="mb-4">الأوسمة <span class="latin-numerals">({{ $data['earned']->count() }})</span></flux:heading>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($data['earned'] as $award)
                    @continue($award->badge === null)
                    <div class="flex items-center gap-3 rounded-lg border border-line p-3">
                        <x-badge-medal :badge="$award->badge" size="sm" />
                        <div class="min-w-0">
                            <div class="font-semibold">{{ $award->badge->name }}</div>
                            <flux:text size="sm" class="latin-numerals">{{ $award->awarded_on?->toDateString() }}{{ $award->note ? ' · '.$award->note : '' }}</flux:text>
                        </div>
                    </div>
                @empty
                    <flux:text>لا أوسمة بعد.</flux:text>
                @endforelse
            </div>
        </section>

        @if ($data['next'] !== [])
            <section class="rounded-xl border border-line bg-raised p-5">
                <flux:heading size="lg" class="mb-4">الأقرب نيلاً</flux:heading>
                <div class="flex flex-col gap-4">
                    @foreach ($data['next'] as $next)
                        <div class="flex items-center gap-3">
                            <x-badge-medal :badge="$next['badge']" size="sm" locked />
                            <div class="flex-1">
                                <div class="flex justify-between gap-2"><span>{{ $next['badge']->name }}</span><span class="latin-numerals" dir="ltr">{{ $number($next['current']) }} / {{ $number($next['threshold']) }}</span></div>
                                <div class="mt-1 h-2 overflow-hidden rounded-full bg-sunken"><div class="h-full bg-primary" style="width: {{ $next['percent'] }}%"></div></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @if (($data['honour_wall']['entries'] ?? []) !== [])
            <section class="nz-pattern-night flex flex-col gap-4 rounded-xl p-6">
                <h2 class="font-display text-2xl text-bronze">جدار الشرف</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($data['honour_wall']['entries'] as $entry)
                        <div class="flex items-center gap-3 rounded-lg border border-night-line bg-night-raised p-3">
                            <x-badge-medal :badge="(object) ['name' => $entry['badge'], 'icon' => $entry['icon'], 'tier' => \App\Enums\BadgeTier::tryFrom((string) $entry['tier'])]" size="sm" />
                            <div class="min-w-0">
                                <div class="truncate font-semibold text-mist">{{ $entry['student'] }}</div>
                                <div class="truncate text-sm text-bronze">{{ $entry['badge'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    @elseif ($section === 'library')
        @php($profile = $data['profile'])
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-stat-card label="كتب مقروءة" :value="$profile['books_read']" />
            <x-stat-card label="صفحات مقروءة" :value="$profile['pages_read']" tone="ink" />
            <x-stat-card label="نقاط القراءة" :value="$number($profile['points'])" tone="gold" />
            <x-stat-card label="الترتيب في المستوى" :value="($data['board']['me']['rank'] ?? null) === null ? '—' : $data['board']['me']['rank'].' من '.$data['board']['me']['of']" tone="ink" />
        </div>

        <section class="rounded-xl border border-line bg-raised p-5">
            <flux:heading size="lg" class="mb-4">يقرأ الآن</flux:heading>
            <div class="flex flex-wrap gap-4">
                @forelse ($profile['current'] as $loan)
                    <div class="flex gap-3">
                        <x-book-cover :book="$loan->book" size="sm" />
                        <div>
                            <div class="font-semibold">{{ $loan->book->title }}</div>
                            <flux:text size="sm" class="latin-numerals">يُعاد في {{ $loan->due_on?->toDateString() }}</flux:text>
                            @if ($loan->isOverdue())
                                <flux:badge size="sm" color="red">تأخّر إرجاعه</flux:badge>
                            @endif
                        </div>
                    </div>
                @empty
                    <flux:text>لا كتاب مستعار الآن.</flux:text>
                @endforelse
            </div>
        </section>

        @if ($profile['shelf']->isNotEmpty())
            <section class="rounded-xl border border-line bg-raised p-5">
                <flux:heading size="lg" class="mb-4">كتب أنجزها</flux:heading>
                <div class="flex flex-wrap gap-4">
                    @foreach ($profile['shelf'] as $loan)
                        @continue($loan->book === null)
                        <div class="w-24"><x-book-cover :book="$loan->book" /><flux:text size="sm" class="mt-1 line-clamp-2">{{ $loan->book->title }}</flux:text></div>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($profile['challenges'] !== [])
            <section class="rounded-xl border border-line bg-raised p-5">
                <flux:heading size="lg" class="mb-4">التحديات الجارية</flux:heading>
                @foreach ($profile['challenges'] as $challenge)
                    <div class="flex flex-wrap items-center gap-2 border-b border-line py-3 last:border-0">
                        <span class="font-medium">{{ $challenge['title'] }}</span>
                        <flux:badge size="sm" :color="$challenge['completed'] ? 'green' : 'amber'">{{ $challenge['completed'] ? 'اكتمل' : 'بقي '.$challenge['days_left'].' يوماً' }}</flux:badge>
                        <flux:text size="sm" class="latin-numerals ms-auto">
                            @if ($challenge['target_books']) {{ $challenge['books_done'] }} / {{ $challenge['target_books'] }} كتاباً @endif
                            @if ($challenge['target_pages']) {{ $challenge['pages_done'] }} / {{ $challenge['target_pages'] }} صفحة @endif
                        </flux:text>
                    </div>
                @endforeach
            </section>
        @endif

        <section class="rounded-xl border border-line bg-raised p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg">المتصدّرون</flux:heading>
                <flux:select wire:model.live="period" size="sm" class="max-w-40" aria-label="المدة">
                    <flux:select.option value="month">هذا الشهر</flux:select.option>
                    <flux:select.option value="course">الدورة</flux:select.option>
                    <flux:select.option value="all">كل المدة</flux:select.option>
                </flux:select>
            </div>
            @forelse (collect($data['board']['levels'])->flatMap(fn ($level) => $level['entries']) as $entry)
                <div @class(['flex items-center gap-3 border-b border-line py-2 last:border-0', 'font-semibold text-primary' => $entry['is_me']])>
                    <span class="latin-numerals w-6">{{ $entry['rank'] }}</span>
                    <span>{{ $entry['name'] ?? 'قارئ' }}</span>
                    <span class="latin-numerals ms-auto">{{ $number($entry['points']) }} نقطة</span>
                </div>
            @empty
                <flux:text>لا قرّاء في هذه المدة.</flux:text>
            @endforelse
        </section>

        @if ($child === null)
            <section class="rounded-xl border border-line bg-raised p-5" data-test="library-catalogue">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <flux:heading size="lg">كتب المكتبة</flux:heading>
                    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="العنوان أو المؤلف" class="max-w-xs" />
                </div>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-6">
                    @forelse ($this->books as $book)
                        <div wire:key="book-{{ $book->id }}">
                            <x-book-cover :book="$book" />
                            <div class="mt-1 line-clamp-2 text-sm font-medium">{{ $book->title }}</div>
                            <flux:text size="sm">{{ ! $book->loanable ? 'للقراءة في المكتبة' : ($book->open_loans_count < $book->copies ? 'متاح' : 'مُعار') }}</flux:text>
                        </div>
                    @empty
                        <flux:text>لا كتب مطابقة.</flux:text>
                    @endforelse
                </div>
                <flux:pagination :paginator="$this->books" class="mt-4" />
            </section>
        @endif
    @elseif ($section === 'lessons')
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-stat-card label="حضر" :value="$data['summary']['present'] + $data['summary']['late']" />
            <x-stat-card label="غاب" :value="$data['summary']['absent']" tone="danger" />
            <x-stat-card label="غاب بعذر" :value="$data['summary']['excused']" tone="ink" />
            <x-stat-card label="النقاط" :value="$number($data['points'])" tone="gold" />
        </div>

        <section class="rounded-xl border border-line bg-raised">
            @forelse ($data['records'] as $row)
                <div class="flex flex-wrap items-center gap-3 border-b border-line p-4 last:border-0">
                    <div>
                        <div class="font-medium">{{ $row['lesson'] }}</div>
                        <flux:text size="sm">{{ collect([$row['category'], $row['presenter']])->filter()->join(' · ') }}</flux:text>
                    </div>
                    <flux:badge size="sm" :color="$statusColor($row['status'])">{{ \App\Enums\AttendanceStatus::from($row['status'])->label() }}</flux:badge>
                    <flux:text size="sm" class="latin-numerals ms-auto">{{ $row['date'] }}</flux:text>
                </div>
            @empty
                <flux:text class="p-6 text-center">لا دروس مسجَّلة بعد.</flux:text>
            @endforelse
        </section>
    @endif
</div>
