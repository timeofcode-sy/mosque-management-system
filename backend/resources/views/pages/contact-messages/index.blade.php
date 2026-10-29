<?php

use App\Enums\ContactMessageStatus;
use App\Enums\ContactSubject;
use App\Models\ContactMessage;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * رسائل التواصل — ما وصل من «تواصل معنا» في الموقع العام (institutes.manage: المشرف الأعلى والمبرمج).
 *
 * لكلِّ رسالةٍ رابطُ واتساب أو بريدٌ لصاحبها، وحالةٌ: جديدة ← مقروءة ← تمّ الرد. وفتحُ الرسالة الجديدة
 * يجعلها مقروءة.
 */
new #[Title('رسائل التواصل')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $subject = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $viewing = null;

    public ?int $deleting = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'subject', 'search'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, ContactMessage>
     */
    #[Computed]
    public function messages(): LengthAwarePaginator
    {
        return ContactMessage::query()
            ->with('handler:id,first_name,last_name')
            ->when(ContactMessageStatus::tryFrom($this->status), fn ($query, ContactMessageStatus $status) => $query->where('status', $status->value))
            ->when(ContactSubject::tryFrom($this->subject), fn ($query, ContactSubject $subject) => $query->where('subject', $subject->value))
            ->when($this->search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('phone', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%")
                ->orWhere('message', 'like', "%{$this->search}%")))
            ->latest()
            ->latest('id')
            ->paginate(20);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        return ContactMessage::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    #[Computed]
    public function viewed(): ?ContactMessage
    {
        return $this->viewing === null ? null : ContactMessage::with('handler:id,first_name,last_name')->find($this->viewing);
    }

    public function inspect(int $id): void
    {
        $message = ContactMessage::findOrFail($id);

        if ($message->status === ContactMessageStatus::New) {
            $this->mark($message, ContactMessageStatus::Read);
        }

        $this->viewing = $id;
        unset($this->messages, $this->counts, $this->viewed);

        Flux::modal('contact-message-details')->show();
    }

    public function setStatus(int $id, string $status): void
    {
        $status = ContactMessageStatus::from($status);

        $this->mark(ContactMessage::findOrFail($id), $status);

        unset($this->messages, $this->counts, $this->viewed);

        Flux::toast(variant: 'success', text: "صارت الرسالة: {$status->label()}.");
    }

    public function confirmDelete(int $id): void
    {
        $this->deleting = $id;

        Flux::modal('contact-message-details')->close();
        Flux::modal('contact-message-delete')->show();
    }

    public function delete(): void
    {
        ContactMessage::query()->whereKey($this->deleting)->delete();

        $this->deleting = null;
        unset($this->messages, $this->counts);

        Flux::modal('contact-message-delete')->close();
        Flux::toast(variant: 'warning', text: 'حُذفت الرسالة.');
    }

    /** العودةُ إلى «جديدة» تمحو من تعامل معها ووقتَه، كما في طلبات التسجيل. */
    private function mark(ContactMessage $message, ContactMessageStatus $status): void
    {
        $isNew = $status === ContactMessageStatus::New;

        $message->update([
            'status' => $status,
            'handled_by' => $isNew ? null : auth()->id(),
            'handled_at' => $isNew ? null : now(),
        ]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="رسائل التواصل" subheading="ما وصل من صفحة «تواصل معنا» في الموقع — ردّ على أصحابها وقيّد أين وصلت كل رسالة">
        <x-slot:actions>
            <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="route('contact')" target="_blank">
                الصفحة العامة
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap gap-2" role="group" aria-label="تصفية حسب الحالة">
        <flux:button size="sm" :variant="$status === '' ? 'primary' : 'ghost'" wire:click="$set('status', '')">
            الكل <span class="latin-numerals ms-1 opacity-70">{{ array_sum($this->counts) }}</span>
        </flux:button>
        @foreach (ContactMessageStatus::cases() as $case)
            <flux:button size="sm" :variant="$status === $case->value ? 'primary' : 'ghost'" wire:click="$set('status', '{{ $case->value }}')" data-test="filter-{{ $case->value }}">
                {{ $case->label() }} <span class="latin-numerals ms-1 opacity-70">{{ $this->counts[$case->value] ?? 0 }}</span>
            </flux:button>
        @endforeach
    </div>

    <div class="flex flex-wrap items-end gap-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="ابحث بالاسم أو الرقم أو نص الرسالة" class="sm:max-w-xs" />

        <flux:select wire:model.live="subject" class="sm:max-w-56">
            <flux:select.option value="">كل المواضيع</flux:select.option>
            @foreach (ContactSubject::options() as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->messages->isEmpty())
            <flux:text class="p-6 text-center">لا توجد رسائل مطابقة.</flux:text>
        @else
            <flux:table :paginate="$this->messages">
                <flux:table.columns>
                    <flux:table.column>المرسل</flux:table.column>
                    <flux:table.column>الموضوع</flux:table.column>
                    <flux:table.column>الرسالة</flux:table.column>
                    <flux:table.column>وصلت</flux:table.column>
                    <flux:table.column>الحالة</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->messages as $message)
                        <flux:table.row :key="$message->id" data-test="contact-message-row">
                            <flux:table.cell>
                                <span @class(['font-semibold' => $message->status === ContactMessageStatus::New])>{{ $message->name }}</span>
                                <span class="latin-numerals block text-xs text-muted" dir="ltr" style="text-align: right">{{ $message->phone ?? $message->email }}</span>
                            </flux:table.cell>
                            <flux:table.cell>{{ $message->subject->label() }}</flux:table.cell>
                            <flux:table.cell class="max-w-72">
                                <button type="button" class="block w-full truncate text-start hover:underline" wire:click="inspect({{ $message->id }})" dir="auto">{{ $message->message }}</button>
                            </flux:table.cell>
                            <flux:table.cell class="latin-numerals whitespace-nowrap">{{ $message->created_at?->format('Y-m-d') }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$message->status->color()">{{ $message->status->label() }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="text-end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="إجراءات الرسالة" />
                                    <flux:menu>
                                        <flux:menu.item icon="eye" wire:click="inspect({{ $message->id }})">قراءة الرسالة</flux:menu.item>
                                        <flux:menu.separator />
                                        @foreach (ContactMessageStatus::cases() as $case)
                                            @continue($case === $message->status)
                                            <flux:menu.item wire:click="setStatus({{ $message->id }}, '{{ $case->value }}')">{{ $case->label() }}</flux:menu.item>
                                        @endforeach
                                        <flux:menu.separator />
                                        <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $message->id }})">حذف</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    <flux:modal name="contact-message-details" class="w-full max-w-lg">
        @if ($message = $this->viewed)
            <div class="flex flex-col gap-5">
                <div>
                    <flux:heading size="lg">{{ $message->name }}</flux:heading>
                    <flux:text class="mt-1">
                        <flux:badge size="sm" :color="$message->status->color()">{{ $message->status->label() }}</flux:badge>
                        <span class="ms-2">{{ $message->subject->label() }}</span>
                        <span class="latin-numerals ms-2">{{ $message->created_at?->format('Y-m-d H:i') }}</span>
                    </flux:text>
                </div>

                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-3 text-sm">
                    @if ($message->phone)
                        <dt class="text-muted">الهاتف</dt>
                        <dd><a href="{{ $message->whatsappUrl() }}" target="_blank" rel="noopener" class="latin-numerals text-primary hover:underline" dir="ltr">{{ $message->phone }}</a></dd>
                    @endif
                    @if ($message->email)
                        <dt class="text-muted">البريد</dt>
                        <dd><a href="mailto:{{ $message->email }}" class="text-primary hover:underline" dir="ltr">{{ $message->email }}</a></dd>
                    @endif
                    @if ($message->handler)
                        <dt class="text-muted">آخر من تعامل معها</dt>
                        <dd>{{ $message->handler->name }} <span class="latin-numerals text-muted">· {{ $message->handled_at?->format('Y-m-d') }}</span></dd>
                    @endif
                </dl>

                <flux:text class="whitespace-pre-line rounded-lg bg-surface p-4 text-ink" dir="auto">{{ $message->message }}</flux:text>

                <div class="flex flex-wrap justify-between gap-2">
                    <div class="flex flex-wrap gap-2">
                        @if ($message->phone)
                            <flux:button variant="primary" icon="chat-bubble-left-right" :href="$message->whatsappUrl()" target="_blank">واتساب</flux:button>
                        @endif
                        @if ($message->email)
                            <flux:button icon="envelope" :href="'mailto:'.$message->email.'?subject='.rawurlencode('ردّ نزلاً: '.$message->subject->label())">بريد</flux:button>
                        @endif
                        @if ($message->status !== ContactMessageStatus::Replied)
                            <flux:button variant="ghost" icon="check" wire:click="setStatus({{ $message->id }}, 'replied')">تمّ الرد</flux:button>
                        @endif
                    </div>
                    <flux:button variant="ghost" icon="trash" wire:click="confirmDelete({{ $message->id }})">حذف</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal name="contact-message-delete" class="w-full max-w-md">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">حذف الرسالة؟</flux:heading>
            <flux:text>تُحذف الرسالة نهائيًا من القائمة.</flux:text>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                <flux:button wire:click="delete" variant="danger" data-test="confirm-delete-contact-message">حذف</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
