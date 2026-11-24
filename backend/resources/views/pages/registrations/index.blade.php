<?php

use App\Actions\SetRegistrationStatus;
use App\Enums\RegistrationStatus;
use App\Enums\SyrianGovernorate;
use App\Models\MosqueRegistration;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * طلبات التسجيل — ما وصل من «سجّل مسجدك» في الموقع العام (institutes.manage: المشرف الأعلى والمبرمج).
 *
 * لكلِّ طلبٍ رابطُ واتساب لصاحبه، وحالةٌ يقيّد بها القارئ أين وصل: جديد ← تمّ التواصل ← مقبول
 * أو معتذَر عنه. والطلبُ المقبول يصير معهداً من شاشة «المعاهد» كالعادة.
 */
new #[Title('طلبات التسجيل')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $governorate = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $viewing = null;

    public ?int $deleting = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'governorate', 'search'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, MosqueRegistration>
     */
    #[Computed]
    public function registrations(): LengthAwarePaginator
    {
        return MosqueRegistration::query()
            ->with('reviewer:id,first_name,last_name')
            ->when(RegistrationStatus::tryFrom($this->status), fn ($query, RegistrationStatus $status) => $query->where('status', $status->value))
            ->when(SyrianGovernorate::tryFrom($this->governorate), fn ($query, SyrianGovernorate $governorate) => $query->where('governorate', $governorate->value))
            ->when($this->search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('mosque_name', 'like', "%{$this->search}%")
                ->orWhere('manager_name', 'like', "%{$this->search}%")
                ->orWhere('whatsapp', 'like', "%{$this->search}%")
                ->orWhere('area', 'like', "%{$this->search}%")))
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
        return MosqueRegistration::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    #[Computed]
    public function viewed(): ?MosqueRegistration
    {
        return $this->viewing === null ? null : MosqueRegistration::with('reviewer:id,first_name,last_name')->find($this->viewing);
    }

    public function inspect(int $id): void
    {
        $this->viewing = $id;

        Flux::modal('registration-details')->show();
    }

    public function setStatus(int $id, string $status): void
    {
        $status = RegistrationStatus::from($status);

        app(SetRegistrationStatus::class)->handle(MosqueRegistration::findOrFail($id), $status, auth()->user());

        unset($this->registrations, $this->counts, $this->viewed);

        Flux::toast(variant: 'success', text: "صار الطلب: {$status->label()}.");
    }

    public function confirmDelete(int $id): void
    {
        $this->deleting = $id;

        Flux::modal('registration-details')->close();
        Flux::modal('registration-delete')->show();
    }

    public function delete(): void
    {
        MosqueRegistration::query()->whereKey($this->deleting)->delete();

        $this->deleting = null;
        unset($this->registrations, $this->counts);

        Flux::modal('registration-delete')->close();
        Flux::toast(variant: 'warning', text: 'حُذف الطلب.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="طلبات التسجيل والمعاهد الجديدة" subheading="من «أنشئ معهدك» (أنشأه صاحبُه بنفسه) ومن «سجّل مسجدك» (ينتظر تواصلنا) — رحّب بالجدد، وتواصل مع أصحاب الطلبات">
        <x-slot:actions>
            <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="route('mosque-registration.create')" target="_blank">
                الاستمارة العامة
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap gap-2" role="group" aria-label="تصفية حسب الحالة">
        <flux:button size="sm" :variant="$status === '' ? 'primary' : 'ghost'" wire:click="$set('status', '')">
            الكل <span class="latin-numerals ms-1 opacity-70">{{ array_sum($this->counts) }}</span>
        </flux:button>
        @foreach (RegistrationStatus::cases() as $case)
            <flux:button size="sm" :variant="$status === $case->value ? 'primary' : 'ghost'" wire:click="$set('status', '{{ $case->value }}')" data-test="filter-{{ $case->value }}">
                {{ $case->label() }} <span class="latin-numerals ms-1 opacity-70">{{ $this->counts[$case->value] ?? 0 }}</span>
            </flux:button>
        @endforeach
    </div>

    <div class="flex flex-wrap items-end gap-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="ابحث باسم المسجد أو المدير أو الرقم" class="sm:max-w-xs" />

        <flux:select wire:model.live="governorate" class="sm:max-w-48">
            <flux:select.option value="">كل المحافظات</flux:select.option>
            @foreach (SyrianGovernorate::options() as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->registrations->isEmpty())
            <flux:text class="p-6 text-center">لا توجد طلبات مطابقة.</flux:text>
        @else
            <flux:table :paginate="$this->registrations">
                <flux:table.columns>
                    <flux:table.column>المسجد</flux:table.column>
                    <flux:table.column>المدير</flux:table.column>
                    <flux:table.column>واتساب</flux:table.column>
                    <flux:table.column>المكان</flux:table.column>
                    <flux:table.column>الطلاب</flux:table.column>
                    <flux:table.column>وصل</flux:table.column>
                    <flux:table.column>الحالة</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->registrations as $registration)
                        <flux:table.row :key="$registration->id" data-test="registration-row">
                            <flux:table.cell class="font-medium">
                                {{-- ✅ م.11.6b — المعهدُ الذي أنشأه صاحبُه بنفسه: رابطٌ إليه، وعلامةُ تكرارٍ إن سبقه رقمُه أو اسمُه. --}}
                                @if ($registration->institute_id && $registration->institute)
                                    <a href="{{ route('institutes.edit', $registration->institute) }}" wire:navigate class="hover:underline" data-test="self-signup-institute">{{ $registration->mosque_name }}</a>
                                    <flux:badge size="sm" color="sky" inset="top bottom">أنشأه بنفسه</flux:badge>
                                @else
                                    {{ $registration->mosque_name }}
                                @endif
                                @if ($registration->possible_duplicate)
                                    <flux:badge size="sm" color="amber" inset="top bottom" data-test="possible-duplicate">مكرّرٌ محتمَل</flux:badge>
                                @endif
                                @if (filled($registration->notes))
                                    <flux:icon icon="chat-bubble-bottom-center-text" variant="micro" class="inline size-4 text-muted" aria-label="فيه ملاحظات" />
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $registration->manager_name }}</flux:table.cell>
                            <flux:table.cell>
                                <a href="{{ $registration->whatsappUrl() }}" target="_blank" rel="noopener" class="latin-numerals rounded-sm whitespace-nowrap text-primary hover:underline" dir="ltr">{{ $registration->whatsapp }}</a>
                            </flux:table.cell>
                            <flux:table.cell>
                                {{ $registration->governorate->label() }}
                                <span class="block text-xs text-muted">{{ $registration->area }}</span>
                            </flux:table.cell>
                            <flux:table.cell>{{ $registration->audience->label() }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals whitespace-nowrap">{{ $registration->created_at?->format('Y-m-d') }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$registration->status->color()">{{ $registration->status->label() }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell class="text-end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="إجراءات الطلب" />
                                    <flux:menu>
                                        <flux:menu.item icon="eye" wire:click="inspect({{ $registration->id }})">التفاصيل</flux:menu.item>
                                        <flux:menu.separator />
                                        @foreach (RegistrationStatus::cases() as $case)
                                            @continue($case === $registration->status)
                                            <flux:menu.item wire:click="setStatus({{ $registration->id }}, '{{ $case->value }}')">{{ $case->label() }}</flux:menu.item>
                                        @endforeach
                                        <flux:menu.separator />
                                        <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $registration->id }})">حذف</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    <flux:modal name="registration-details" class="w-full max-w-lg">
        @if ($registration = $this->viewed)
            <div class="flex flex-col gap-5">
                <div>
                    <flux:heading size="lg">{{ $registration->mosque_name }}</flux:heading>
                    <flux:text class="mt-1">
                        <flux:badge size="sm" :color="$registration->status->color()">{{ $registration->status->label() }}</flux:badge>
                        <span class="latin-numerals ms-2">{{ $registration->created_at?->format('Y-m-d H:i') }}</span>
                    </flux:text>
                </div>

                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-3 text-sm">
                    <dt class="text-muted">المدير</dt>
                    <dd>{{ $registration->manager_name }}</dd>
                    <dt class="text-muted">واتساب</dt>
                    <dd><a href="{{ $registration->whatsappUrl() }}" target="_blank" rel="noopener" class="latin-numerals text-primary hover:underline" dir="ltr">{{ $registration->whatsapp }}</a></dd>
                    <dt class="text-muted">المحافظة</dt>
                    <dd>{{ $registration->governorate->label() }}</dd>
                    <dt class="text-muted">المنطقة</dt>
                    <dd>{{ $registration->area }}</dd>
                    <dt class="text-muted">الطلاب</dt>
                    <dd>{{ $registration->audience->label() }}</dd>
                    @if ($registration->reviewer)
                        <dt class="text-muted">آخر من راجعه</dt>
                        <dd>{{ $registration->reviewer->name }} <span class="latin-numerals text-muted">· {{ $registration->reviewed_at?->format('Y-m-d') }}</span></dd>
                    @endif
                </dl>

                <div>
                    <flux:text class="mb-1 font-medium">ملاحظات</flux:text>
                    <flux:text class="whitespace-pre-line" dir="auto">{{ filled($registration->notes) ? $registration->notes : 'لا ملاحظات.' }}</flux:text>
                </div>

                <div class="flex flex-wrap justify-between gap-2">
                    <flux:button variant="primary" icon="chat-bubble-left-right" :href="$registration->whatsappUrl()" target="_blank">تواصل على واتساب</flux:button>
                    <flux:button variant="ghost" icon="trash" wire:click="confirmDelete({{ $registration->id }})">حذف</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal name="registration-delete" class="w-full max-w-md">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">حذف الطلب؟</flux:heading>
            <flux:text>يُحذف الطلب نهائيًا من القائمة. لتأرشفه دون حذف، اجعل حالته «معتذَر عنه».</flux:text>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                <flux:button wire:click="delete" variant="danger" data-test="confirm-delete-registration">حذف</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
