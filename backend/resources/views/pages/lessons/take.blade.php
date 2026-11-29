<?php

use App\Actions\CompleteLessonSession;
use App\Actions\LockLessonSession;
use App\Actions\OpenLessonSession;
use App\Actions\TakeLessonAttendance;
use App\Concerns\InteractsWithInstitute;
use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Models\Lesson;
use App\Models\LessonSession;
use App\Models\Student;
use App\Queries\LessonAudienceQuery;
use App\Support\ArabicSearch;
use App\Support\AttendanceSettings;
use App\Support\LessonLate;
use App\Support\PanelScope;
use App\Support\StudentQr;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * ✅ م.12.2 — تسجيلُ حضور موعدٍ من مواعيد درسٍ جماعي في اللوحة.
 *
 * حقلُ البحث مركّزٌ دائماً: يُكتب فيه اسمُ الطالب أو رقمُ معرّفه، ويكتب فيه قارئُ الباركود (USB) رمزَ البطاقة كأنه
 * لوحةُ مفاتيح ثم Enter — فيُسجَّل الطالبُ حاضراً (أو متأخّراً بعد وقت الدرس وفترة السماح) ويفرغ الحقل للتالي.
 * والقائمةُ جمهورُ الموعد مجمّعاً بالحلقات، يُبدَّل حالُ كلٍّ منهم بنقرة. و«إنهاء الدرس» يكتب الغيابَ لمن بقي.
 */
new #[Title('تسجيل حضور درس')] class extends Component {
    use InteractsWithInstitute;

    public Lesson $lesson;

    #[Url]
    public string $date = '';

    public string $search = '';

    public function mount(Lesson $lesson): void
    {
        $this->requireInstitute();
        PanelScope::ensureOwns($lesson);

        $this->lesson = $lesson;
        $this->date = $this->safeDate();
    }

    #[Computed]
    public function session(): ?LessonSession
    {
        return $this->lesson->sessions()->whereDate('session_date', $this->date)->first();
    }

    /**
     * حالاتُ المسجَّلين، مفهرسةً بمعرّف الطالب.
     *
     * @return Collection<int, AttendanceStatus>
     */
    #[Computed]
    public function statuses(): Collection
    {
        return $this->session?->attendances()->pluck('status', 'student_id') ?? collect();
    }

    /**
     * الجمهورُ ومن حضر ضيفاً، مجمّعين بالحلقة.
     *
     * @return Collection<string, Collection<int, array{student_id: int, name: string, circle: string|null, guest: bool}>>
     */
    #[Computed]
    public function roster(): Collection
    {
        $audience = app(LessonAudienceQuery::class)->on($this->lesson, $this->date)
            ->map(fn (array $row): array => [...$row, 'guest' => false]);

        $guests = Student::withTrashed()
            ->whereKey($this->statuses->keys()->diff($audience->keys())->all())
            ->get()
            ->mapWithKeys(fn (Student $student): array => [$student->id => [
                'student_id' => $student->id, 'name' => $student->full_name, 'circle' => 'ضيوف', 'circle_id' => null, 'guest' => true,
            ]]);

        return $audience->union($guests)->groupBy(fn (array $row) => $row['circle'] ?? 'بلا حلقة');
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        $total = $this->roster->flatten(1)->count();
        $counts = collect(AttendanceStatus::cases())->mapWithKeys(fn (AttendanceStatus $status) => [
            $status->value => $this->statuses->filter(fn ($value) => $value === $status)->count(),
        ])->all();

        return [...$counts, 'total' => $total, 'unrecorded' => max(0, $total - $this->statuses->count())];
    }

    /**
     * نتائجُ البحث بالاسم أو برقم المعرّف: الجمهورُ أوّلاً ثم بقيةُ طلاب المعهد.
     *
     * @return Collection<int, array{id: int, name: string, registration_no: string|null, recorded: bool, guest: bool}>
     */
    #[Computed]
    public function results(): Collection
    {
        $search = trim($this->search);

        if (mb_strlen($search) < 2 || StudentQr::studentUuid($search) !== null) {
            return collect();
        }

        $audience = $this->roster->flatten(1)->pluck('student_id')->flip();

        $query = Student::query()->where('institute_id', $this->institute->id)->where('status', StudentStatus::Active);

        $matches = ctype_digit($search)
            ? $query->where('registration_no', 'like', $search.'%')
            : ArabicSearch::constrain($query, $search, ['first_name', 'father_name', 'family_name', 'registration_no']);

        return $matches->limit(40)->get()
            ->map(fn (Student $student): array => [
                'id' => $student->id,
                'name' => $student->full_name,
                'registration_no' => $student->registration_no,
                'recorded' => $this->statuses->has($student->id),
                'guest' => ! $audience->has($student->id),
            ])
            ->sortBy(fn (array $row) => ($row['guest'] ? '1' : '0').$row['name'])
            ->take(12)
            ->values();
    }

    /**
     * Enter في حقل البحث: رمزُ بطاقة، أو رقمُ معرّفٍ تامّ، أو نتيجةٌ واحدة — يُسجَّل صاحبُها مباشرة.
     */
    public function submitSearch(): void
    {
        $input = trim($this->search);

        if ($input === '') {
            return;
        }

        if (($uuid = StudentQr::studentUuid($input)) !== null) {
            $student = Student::query()->where('institute_id', $this->institute->id)->where('uuid', $uuid)->first();

            if ($student === null) {
                Flux::toast(variant: 'danger', text: 'بطاقةٌ ليست لطالبٍ في هذا المعهد.');
                $this->search = '';

                return;
            }

            $this->record($student->id, AttendanceMethod::Scan->value);

            return;
        }

        $exact = Student::query()->where('institute_id', $this->institute->id)->where('registration_no', $input)->first();

        if ($exact !== null) {
            $this->record($exact->id, AttendanceMethod::Search->value);

            return;
        }

        if ($this->results->count() === 1) {
            $this->record($this->results->first()['id'], AttendanceMethod::Search->value);
        }
    }

    /**
     * حاضرٌ، أو متأخّرٌ إن جاء بعد وقت الدرس وفترة السماح (والتسجيلُ في يومه).
     */
    public function record(int $studentId, string $method = 'search'): void
    {
        $student = Student::query()->where('institute_id', $this->institute->id)->findOrFail($studentId);
        $grace = AttendanceSettings::for($this->institute)->lateGraceMinutes();
        $late = LessonLate::minutes($this->lesson, $this->date, now(), $grace);

        $status = $late !== null && $late > 0 ? AttendanceStatus::Late : AttendanceStatus::Present;

        $this->write($student->id, $status, AttendanceMethod::tryFrom($method) ?? AttendanceMethod::Search, $late);

        $this->search = '';
        Flux::toast(variant: 'success', text: "{$student->full_name}: {$status->label()}".($status === AttendanceStatus::Late ? " ({$late} د)" : ''));
    }

    public function setStatus(int $studentId, string $status): void
    {
        $value = AttendanceStatus::tryFrom($status);

        if ($value === null) {
            return;
        }

        Student::query()->where('institute_id', $this->institute->id)->findOrFail($studentId);

        $this->write($studentId, $value, AttendanceMethod::List, null);
    }

    public function complete(): void
    {
        abort_unless(auth()->user()?->can('lessons.attendance'), 403);

        app(CompleteLessonSession::class)->handle($this->openSession(), auth()->user());

        $this->refreshState();
        Flux::toast(variant: 'success', text: 'أُنهي الدرس — وسُجّل الغيابُ لمن لم يحضر.');
    }

    public function lock(): void
    {
        abort_unless(auth()->user()?->can('lessons.manage'), 403);

        app(LockLessonSession::class)->handle($this->openSession());

        $this->refreshState();
        Flux::toast(variant: 'success', text: 'قُفل الموعد.');
    }

    private function write(int $studentId, AttendanceStatus $status, AttendanceMethod $method, ?int $lateMinutes): void
    {
        abort_unless(auth()->user()?->can('lessons.attendance'), 403);

        $session = $this->openSession();

        if ($session->status === SessionStatus::Locked) {
            Flux::toast(variant: 'danger', text: 'الموعدُ مقفل.');

            return;
        }

        app(TakeLessonAttendance::class)->handle($session, [$studentId => [
            'status' => $status->value,
            'method' => $method->value,
            'late_minutes' => $status === AttendanceStatus::Late ? $lateMinutes : null,
        ]], auth()->user());

        $this->refreshState();
    }

    private function openSession(): LessonSession
    {
        return app(OpenLessonSession::class)->handle($this->lesson, $this->date, auth()->user());
    }

    private function refreshState(): void
    {
        unset($this->session, $this->statuses, $this->roster, $this->counts, $this->results);
    }

    private function safeDate(): string
    {
        try {
            return Carbon::parse($this->date ?: 'today')->toDateString();
        } catch (Throwable) {
            return Carbon::today()->toDateString();
        }
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header :heading="$lesson->title" :subheading="'موعد '.$date.($lesson->start_time ? ' · '.$lesson->start_time : '')">
        <x-slot name="actions">
            <flux:button :href="route('lessons.index', ['date' => $date])" variant="ghost" icon="arrow-uturn-right" wire:navigate>الدروس</flux:button>
            @if ($this->session)
                <flux:button :href="route('lessons.session.print', $this->session)" target="_blank" variant="ghost" icon="printer">كشف الموعد</flux:button>
            @endif
            @if ($this->session?->status !== SessionStatus::Locked)
                <flux:button wire:click="complete" wire:confirm="إنهاءُ الدرس؟ يُسجَّل الغيابُ لمن لم يُسجَّل من الجمهور." variant="primary" icon="check" data-test="complete-lesson">إنهاء الدرس</flux:button>
            @endif
            @if ($this->session?->status === SessionStatus::Completed)
                @can('lessons.manage')
                    <flux:button wire:click="lock" wire:confirm="قفلُ الموعد نهائياً؟ لا تعديلَ بعده." variant="danger" icon="lock-closed">قفل</flux:button>
                @endcan
            @endif
        </x-slot>
    </x-page-header>

    {{-- العدّادات --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        @foreach (['present' => 'حاضر', 'late' => 'متأخر', 'excused' => 'معذور', 'absent' => 'غائب', 'unrecorded' => 'لم يُسجَّل'] as $key => $label)
            <div class="rounded-xl border border-line bg-raised p-3 text-center">
                <p class="latin-numerals font-display text-2xl" data-test="count-{{ $key }}">{{ $this->counts[$key] }}</p>
                <p class="text-xs text-muted">{{ $label }}</p>
            </div>
        @endforeach
    </div>

    {{-- البحثُ والقارئ --}}
    <div class="relative rounded-2xl border border-line bg-raised p-4" x-data x-init="$nextTick(() => $refs.search.focus())">
        <form wire:submit="submitSearch">
            <flux:input
                x-ref="search"
                wire:model.live.debounce.250ms="search"
                icon="magnifying-glass"
                placeholder="اكتب اسم الطالب أو رقم معرّفه، أو امسح بطاقته بقارئ الباركود…"
                autocomplete="off"
                data-test="lesson-search"
            />
        </form>
        <p class="mt-2 text-xs text-muted">
            في تطبيق «نزلاً» على الجوال يُمسح رمزُ البطاقة بالكاميرا. وهنا يقرؤه قارئُ باركود موصول، أو يُكتب الاسم.
        </p>

        @if ($this->results->isNotEmpty())
            <ul class="mt-3 divide-y divide-line overflow-hidden rounded-xl border border-line" data-test="lesson-results">
                @foreach ($this->results as $result)
                    <li wire:key="result-{{ $result['id'] }}">
                        <button type="button" wire:click="record({{ $result['id'] }}, 'search')" class="flex w-full items-center gap-3 px-3 py-2 text-start hover:bg-sunken">
                            <flux:icon icon="user-plus" class="size-4 text-muted" />
                            <span class="flex-1">{{ $result['name'] }}</span>
                            @if ($result['registration_no'])
                                <span class="latin-numerals text-xs text-muted">{{ $result['registration_no'] }}</span>
                            @endif
                            @if ($result['guest'])
                                <span class="nz-tag">ضيف</span>
                            @endif
                            @if ($result['recorded'])
                                <span class="nz-tag">مسجَّل</span>
                            @endif
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- الجمهور --}}
    @forelse ($this->roster as $circle => $rows)
        <section class="flex flex-col gap-2" wire:key="circle-{{ md5($circle) }}">
            <p class="text-sm font-semibold text-muted">{{ $circle }} <span class="latin-numerals">({{ $rows->count() }})</span></p>
            <div class="divide-y divide-line overflow-hidden rounded-xl border border-line bg-raised">
                @foreach ($rows as $row)
                    @php($status = $this->statuses[$row['student_id']] ?? null)
                    <div class="flex flex-wrap items-center gap-2 px-3 py-2" wire:key="row-{{ $row['student_id'] }}" data-test="lesson-row">
                        <span class="min-w-40 flex-1">{{ $row['name'] }}</span>
                        @if ($row['guest'])
                            <span class="nz-tag">ضيف</span>
                        @endif
                        <div class="flex gap-1">
                            @foreach (AttendanceStatus::cases() as $option)
                                <button type="button" wire:click="setStatus({{ $row['student_id'] }}, '{{ $option->value }}')" @class([
                                    'rounded-lg px-2.5 py-1 text-xs transition',
                                    'bg-night text-star' => $status === $option,
                                    'bg-sunken text-muted hover:text-ink' => $status !== $option,
                                ])>{{ $option->label() }}</button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @empty
        <div class="rounded-xl border border-line bg-raised p-8 text-center">
            <flux:text>لا طلاب في جمهور هذا الدرس في هذا اليوم.</flux:text>
        </div>
    @endforelse
</div>
