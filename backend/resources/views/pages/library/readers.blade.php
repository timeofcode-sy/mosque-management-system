<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\Student;
use App\Queries\LibraryLeaderboardQuery;
use App\Queries\ReaderProfileQuery;
use App\Support\LibrarySettings;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * القرّاءُ ولوحةُ التميّز — م.10.3. للطاقم اللوحةُ كاملة: كلُّ قارئٍ في كلّ مستوى باسمه، ومعها خطٌّ
 * يفصل الأوائلَ الذين يراهم الطلاب (أوّل N من كل مستوى) عمّن بعدهم. والنقرُ على قارئٍ يفتح ملفّه.
 */
new #[Title('القرّاء ولوحة التميّز')] class extends Component {
    use InteractsWithInstitute;

    #[Url]
    public string $period = 'month';

    public ?string $readerUuid = null;

    public function mount(): void
    {
        $this->requireInstitute();
    }

    #[Computed]
    public function enabled(): bool
    {
        return LibrarySettings::for($this->institute)->enabled();
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function board(): array
    {
        return app(LibraryLeaderboardQuery::class)->build($this->institute, $this->period, forStaff: true);
    }

    #[Computed]
    public function topFor(): array
    {
        $settings = LibrarySettings::for($this->institute);

        return collect($this->board['levels'])->mapWithKeys(fn (array $level): array => [$level['level'] => $settings->topFor($level['level'])])->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function reader(): ?array
    {
        $student = $this->readerUuid === null ? null : Student::query()->where('institute_id', $this->institute->id)->where('uuid', $this->readerUuid)->first();

        return $student === null ? null : ['student' => $student, ...app(ReaderProfileQuery::class)->for($student, withLeaderboard: false)];
    }

    public function open(string $uuid): void
    {
        $this->readerUuid = $uuid;
        unset($this->reader);

        Flux::modal('reader-profile')->show();
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-library-nav :enabled="$this->enabled" />

    <x-page-header heading="القرّاء ولوحة التميّز" :subheading="$this->institute?->name" />


    @if ($this->enabled)
        <div class="flex items-center gap-2">
            @foreach (['month' => 'هذا الشهر', 'course' => 'هذه الدورة', 'all' => 'كلّ الوقت'] as $value => $label)
                <flux:button wire:click="$set('period', '{{ $value }}')" size="sm" :variant="$period === $value ? 'primary' : 'ghost'">{{ $label }}</flux:button>
            @endforeach
        </div>

        @if ($this->board['levels'] === [])
            <div class="rounded-xl border border-line bg-raised p-10 text-center"><flux:text>لم يُنجز أحدٌ كتاباً في هذه الفترة بعد.</flux:text></div>
        @endif

        <div class="grid gap-6 xl:grid-cols-2">
            @foreach ($this->board['levels'] as $level)
                <section class="flex flex-col gap-3 rounded-xl border border-line bg-raised p-5" data-test="level-board">
                    <div class="flex items-baseline justify-between">
                        <flux:heading size="lg">المستوى {{ $level['level'] }}</flux:heading>
                        <flux:text size="sm" class="latin-numerals">{{ $level['readers'] }} قارئاً · يرى الطلابُ أوّل {{ $this->topFor[$level['level']] }}</flux:text>
                    </div>

                    {{-- المنصّة: الثلاثة الأوائل كما في ملف المكتبة القديم — ذهبيٌّ ثم فضّيٌّ ثم نحاسيّ. --}}
                    <div class="grid grid-cols-3 items-end gap-2">
                        @foreach ([1, 0, 2] as $slot)
                            @php($entry = $level['entries'][$slot] ?? null)
                            <div @class([
                                'flex flex-col items-center gap-1 rounded-t-lg p-3 text-center',
                                'nz-pattern-night pt-6 text-mist' => $slot === 0,
                                'bg-sunken pt-4' => $slot === 1,
                                'bg-bronze-soft' => $slot === 2,
                            ])>
                                @if ($entry)
                                    <span class="latin-numerals font-display text-2xl {{ $slot === 0 ? 'text-bronze' : 'text-bronze-ink' }}">{{ $entry['rank'] }}</span>
                                    <button type="button" wire:click="open('{{ $entry['student_uuid'] }}')" class="line-clamp-2 font-semibold hover:underline">{{ $entry['name'] }}</button>
                                    <span class="latin-numerals text-sm">{{ $entry['points'] }} نقطة · {{ $entry['books'] }} كتب</span>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <div class="flex flex-col">
                        @foreach (array_slice($level['entries'], 3) as $index => $entry)
                            @if ($index + 3 === $this->topFor[$level['level']])
                                <div class="my-1 border-t border-dashed border-bronze-ink/40 text-center text-xs text-muted">لا يرى الطلابُ ما تحت هذا الخطّ</div>
                            @endif
                            <button type="button" wire:click="open('{{ $entry['student_uuid'] }}')" class="flex items-center gap-3 border-b border-line px-1 py-2 text-start hover:bg-sunken">
                                <span class="latin-numerals w-6 text-center font-semibold text-muted">{{ $entry['rank'] }}</span>
                                <span class="flex-1 truncate">{{ $entry['name'] }}</span>
                                <span class="latin-numerals text-sm text-muted">{{ $entry['books'] }} كتب</span>
                                <span class="latin-numerals nz-tag nz-tag--bronze">{{ $entry['points'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <flux:modal name="reader-profile" class="w-full max-w-2xl">
            @if ($reader = $this->reader)
                <div class="flex flex-col gap-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <flux:heading size="lg">{{ $reader['student']->full_name }}</flux:heading>
                            <span class="nz-tag nz-tag--bronze mt-1">{{ $reader['reader_level']['name'] }}</span>
                        </div>
                        <div class="me-8 text-end">
                            <div class="latin-numerals font-display text-3xl text-bronze-ink">{{ $reader['points'] }}</div>
                            <flux:text size="sm" class="latin-numerals">{{ $reader['books_read'] }} كتباً · {{ $reader['pages_read'] }} صفحة</flux:text>
                        </div>
                    </div>

                    @if ($reader['current']->isNotEmpty())
                        <flux:heading>يقرأ الآن</flux:heading>
                        @foreach ($reader['current'] as $loan)
                            <div class="flex items-center gap-3">
                                <x-book-cover :book="$loan->book" size="sm" />
                                <span class="flex-1">{{ $loan->book?->title }}</span>
                                <span class="latin-numerals text-sm {{ $loan->isOverdue() ? 'text-danger' : 'text-muted' }}">حتى <bdi>{{ $loan->due_on->toDateString() }}</bdi></span>
                            </div>
                        @endforeach
                    @endif

                    <flux:heading>رفُّه</flux:heading>
                    @if ($reader['shelf']->isEmpty())
                        <flux:text>لم يُنجز كتاباً بعد.</flux:text>
                    @else
                        <div class="flex flex-wrap gap-3 border-b-4 border-bronze-ink/50 pb-2">
                            @foreach ($reader['shelf'] as $loan)
                                <div class="flex w-20 flex-col gap-1" title="{{ $loan->book?->title }}">
                                    <x-book-cover :book="$loan->book" size="md" class="w-20!" />
                                    <span class="text-center text-xs text-muted">{{ $loan->level?->label() }}</span>
                                    <span class="latin-numerals text-center text-xs font-semibold text-bronze-ink">+{{ (float) $loan->points }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </flux:modal>
    @endif
</div>
