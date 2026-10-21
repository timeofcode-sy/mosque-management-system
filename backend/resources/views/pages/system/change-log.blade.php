<?php

use App\Enums\SyncOperation;
use App\Models\ChangeLog;
use App\Support\ChangeLogArchive;
use App\Support\ChangeLogPresenter;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * سجل التغييرات — أداة مبرمج (system.debug).
 *
 * change_log هو مصدر sync/pull نفسه: معرّفه التسلسلي هو server_seq الذي يتقدّم به
 * كل جهاز. قراءته من الواجهة تجيب سؤالين لا ثالث لهما وقت العطل: مَن غيّر ماذا،
 * وأين وقف تسلسل جهازٍ بعينه.
 */
new #[Title('سجل التغييرات')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $table = '';

    #[Url(except: '')]
    public string $operation = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $inspecting = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, ChangeLog>
     */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        return ChangeLog::query()
            ->with('actor:id,first_name,last_name')
            ->when($this->table !== '', fn ($query) => $query->where('table_name', $this->table))
            ->when($this->operation !== '', fn ($query) => $query->where('operation', $this->operation))
            ->when($this->search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('row_uuid', 'like', "%{$this->search}%")
                ->orWhere('scope_key', 'like', "%{$this->search}%")))
            ->latest('id')
            ->paginate(30);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function tables(): array
    {
        return ChangeLog::query()->distinct()->orderBy('table_name')->pluck('table_name')->all();
    }

    /**
     * كلُّ قيدٍ في الصفحة بلغة القارئ: ما الذي تغيّر، ولمن، وفي أيّ معهد، ومن أين.
     *
     * @return array<int, array{what: string, subject: string, institute: ?string, origin: string}>
     */
    #[Computed]
    public function described(): array
    {
        return app(ChangeLogPresenter::class)->describe($this->entries->getCollection());
    }

    /**
     * @return Collection<int, array{date: string, bytes: int}>
     */
    #[Computed]
    public function archived(): Collection
    {
        return ChangeLogArchive::make()->files();
    }

    #[Computed]
    public function inspected(): ?ChangeLog
    {
        return $this->inspecting === null ? null : ChangeLog::find($this->inspecting);
    }

    public function inspect(int $id): void
    {
        $this->inspecting = $id;

        \Flux\Flux::modal('entry-payload')->show();
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="سجل التغييرات" subheading="كل ما أُنشئ أو عُدِّل أو حُذف في المعهد — من غيّره ومتى ومن أين، وهو ما تتزامن به الأجهزة" />

    <div class="flex flex-wrap items-end gap-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="ابحث بمعرّف السجل" class="sm:max-w-xs" />

        <flux:select wire:model.live="table" class="sm:max-w-56">
            <flux:select.option value="">كل الأنواع</flux:select.option>
            @foreach ($this->tables as $name)
                <flux:select.option value="{{ $name }}">{{ ChangeLogPresenter::TABLES[$name] ?? $name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="operation" class="sm:max-w-40">
            <flux:select.option value="">كل العمليات</flux:select.option>
            @foreach (SyncOperation::options() as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->entries->isEmpty())
            <flux:text class="p-6 text-center">لا توجد قيود مطابقة.</flux:text>
        @else
            <flux:table :paginate="$this->entries">
                <flux:table.columns>
                    <flux:table.column>الوقت</flux:table.column>
                    <flux:table.column>العملية</flux:table.column>
                    <flux:table.column>ما تغيّر</flux:table.column>
                    <flux:table.column>التفاصيل</flux:table.column>
                    <flux:table.column>بواسطة</flux:table.column>
                    <flux:table.column>المعهد</flux:table.column>
                    <flux:table.column>التسلسل</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->entries as $entry)
                        @php($described = $this->described[$entry->id])
                        <flux:table.row :key="$entry->id">
                            <flux:table.cell class="latin-numerals whitespace-nowrap">
                                {{ $entry->created_at?->format('Y-m-d') }}
                                <span class="block text-xs text-muted">{{ $entry->created_at?->format('H:i:s') }}</span>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="match ($entry->operation) {
                                    SyncOperation::Create => 'green',
                                    SyncOperation::Update => 'blue',
                                    SyncOperation::Delete => 'red',
                                }">{{ $entry->operation->label() }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="font-medium">{{ $described['what'] }}</flux:table.cell>
                            <flux:table.cell class="max-w-80 whitespace-normal">{{ $described['subject'] }}</flux:table.cell>
                            <flux:table.cell>
                                {{ $entry->actor?->name ?? 'النظام' }}
                                <span class="block text-xs text-muted">من {{ $described['origin'] }}</span>
                            </flux:table.cell>
                            <flux:table.cell>{{ $described['institute'] ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals text-xs text-muted">{{ $entry->id }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:button wire:click="inspect({{ $entry->id }})" size="sm" variant="subtle" icon="eye" />
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    <section class="flex flex-col gap-3" data-test="change-log-archive">
        <div>
            <flux:heading size="lg">الأرشيف اليومي</flux:heading>
            <flux:text>
                كلُّ يومٍ في ملفٍّ مضغوط يُكتب كلَّ ليلة، وفيه كلُّ قيدٍ كما كان. القاعدةُ تُبقي آخرَ حالٍ لكل سجلّ وما جدّ في آخر
                <span class="latin-numerals">{{ config('nuzuln.change_log.keep_days') }}</span> يوماً، والأرشيفُ يحفظ التاريخَ كلَّه.
            </flux:text>
        </div>

        @if ($this->archived->isEmpty())
            <flux:text class="rounded-xl border border-line bg-raised p-6 text-center">لم يُؤرشف يومٌ بعد — يُكتب أوّلُ ملفٍّ الليلة.</flux:text>
        @else
            <div class="flex flex-wrap gap-2">
                @foreach ($this->archived as $file)
                    <flux:button size="sm" variant="outline" icon="arrow-down-tray" :href="route('system.change-log.archive', $file['date'])" class="latin-numerals">
                        {{ $file['date'] }} · {{ Number::fileSize($file['bytes'], precision: 1) }}
                    </flux:button>
                @endforeach
            </div>
        @endif
    </section>

    <flux:modal name="entry-payload" class="w-full max-w-2xl">
        <div class="space-y-4">
            <flux:heading size="lg">تفاصيل التغيير</flux:heading>

            @if ($this->inspected)
                <dl class="max-h-96 divide-y divide-line overflow-auto rounded-lg border border-line text-sm">
                    @foreach ((array) $this->inspected->payload as $key => $value)
                        <div class="grid grid-cols-3 gap-3 px-3 py-2">
                            <dt class="text-muted">{{ ChangeLogPresenter::field((string) $key) }}</dt>
                            <dd class="latin-numerals col-span-2 break-words" dir="auto">
                                @if (is_bool($value))
                                    {{ $value ? 'نعم' : 'لا' }}
                                @elseif (is_array($value))
                                    <code dir="ltr" class="text-xs">{{ json_encode($value, JSON_UNESCAPED_UNICODE) }}</code>
                                @else
                                    {{ $value ?? '—' }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            <flux:modal.close><flux:button variant="ghost">إغلاق</flux:button></flux:modal.close>
        </div>
    </flux:modal>
</div>
