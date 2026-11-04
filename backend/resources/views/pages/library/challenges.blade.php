<?php

use App\Actions\SaveLibraryChallenge;
use App\Concerns\InteractsWithInstitute;
use App\Models\Circle;
use App\Models\LibraryChallenge;
use App\Models\LibraryShelf;
use App\Support\LibraryForm;
use App\Support\LibrarySettings;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * تحدّياتُ القراءة — م.10.3: «أربعةُ كتب في رمضان»، لمستوى حلقاتٍ أو للمعهد كلّه، بمكافأةٍ من نقاط
 * المكتبة وبوسام «بطل تحدٍّ». يُنجَز التحدّي وحده عند الإرجاع الذي يبلغ به الطالبُ الهدف.
 */
new #[Title('تحدّيات القراءة')] class extends Component {
    use InteractsWithInstitute;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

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
     * @return Collection<int, LibraryChallenge>
     */
    #[Computed]
    public function challenges(): Collection
    {
        return LibraryChallenge::query()->where('institute_id', $this->institute->id)->with('shelf')->withCount('completions')->orderByDesc('ends_on')->get();
    }

    /**
     * @return Collection<int, LibraryShelf>
     */
    #[Computed]
    public function shelves(): Collection
    {
        return LibraryShelf::query()->where('institute_id', $this->institute->id)->orderBy('sort_order')->get();
    }

    public function create(): void
    {
        $this->editingId = null;
        $this->form = [
            'title' => '', 'description' => '', 'starts_on' => Carbon::today()->toDateString(),
            'ends_on' => Carbon::today()->addMonth()->toDateString(), 'target_books' => 4, 'target_pages' => null,
            'shelf_uuid' => '', 'circle_level' => '', 'reward_points' => 20,
        ];
        $this->resetValidation();

        Flux::modal('challenge-form')->show();
    }

    public function edit(int $id): void
    {
        $challenge = $this->owned($id);

        $this->editingId = $challenge->id;
        $this->form = [
            'title' => $challenge->title, 'description' => $challenge->description,
            'starts_on' => $challenge->starts_on->toDateString(), 'ends_on' => $challenge->ends_on->toDateString(),
            'target_books' => $challenge->target_books, 'target_pages' => $challenge->target_pages,
            'shelf_uuid' => $challenge->shelf?->uuid ?? '', 'circle_level' => $challenge->circle_level ?? '',
            'reward_points' => (float) $challenge->reward_points,
        ];
        $this->resetValidation();

        Flux::modal('challenge-form')->show();
    }

    public function save(): void
    {
        $rules = collect(LibraryForm::challengeRules($this->institute))
            ->mapWithKeys(fn (array $rule, string $key): array => ["form.$key" => array_map(
                fn ($item) => is_string($item) ? str_replace('after_or_equal:starts_on', 'after_or_equal:form.starts_on', $item) : $item,
                $rule,
            )])
            ->all();

        $this->form['shelf_uuid'] = $this->form['shelf_uuid'] ?: null;
        $this->form['circle_level'] = $this->form['circle_level'] ?: null;

        $validated = $this->validate($rules, attributes: [
            'form.title' => 'العنوان', 'form.ends_on' => 'تاريخ النهاية', 'form.target_books' => 'عدد الكتب', 'form.reward_points' => 'المكافأة',
        ])['form'];

        app(SaveLibraryChallenge::class)->handle($this->institute, $validated, $this->editingId ? $this->owned($this->editingId) : null);

        unset($this->challenges);
        Flux::modal('challenge-form')->close();
        Flux::toast(variant: 'success', text: 'حُفظ التحدّي.');
    }

    public function delete(int $id): void
    {
        $this->owned($id)->delete();

        unset($this->challenges);
        Flux::modal('challenge-form')->close();
    }

    private function owned(int $id): LibraryChallenge
    {
        return LibraryChallenge::query()->where('institute_id', $this->institute->id)->findOrFail($id);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="تحدّيات القراءة" :subheading="$this->institute?->name">
        @if ($this->enabled)
            <x-slot name="actions">
                <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-challenge">تحدٍّ جديد</flux:button>
            </x-slot>
        @endif
    </x-page-header>

    <x-library-tabs :enabled="$this->enabled" />

    @if ($this->enabled)
        @if ($this->challenges->isEmpty())
            <div class="rounded-xl border border-line bg-raised p-10 text-center"><flux:text>لا تحدّياتٍ بعد — أنشئ أوّلها: «أربعة كتب هذا الشهر».</flux:text></div>
        @endif

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($this->challenges as $challenge)
                @php($running = $challenge->starts_on->lte(today()) && $challenge->ends_on->gte(today()))
                <button type="button" wire:key="challenge-{{ $challenge->id }}" wire:click="edit({{ $challenge->id }})" @class([
                    'flex flex-col gap-2 rounded-xl border p-5 text-start',
                    'nz-pattern-night border-night-line text-mist' => $running,
                    'border-line bg-raised' => ! $running,
                ])>
                    <div class="flex items-center gap-2">
                        <flux:icon icon="flame" @class(['size-5', 'text-bronze' => $running, 'text-muted' => ! $running]) />
                        <span class="font-display text-lg">{{ $challenge->title }}</span>
                        <span class="nz-tag ms-auto">{{ $running ? 'جارٍ' : ($challenge->ends_on->lt(today()) ? 'انتهى' : 'قادم') }}</span>
                    </div>
                    <span class="latin-numerals text-sm opacity-80">
                        {{ $challenge->target_books }} كتب{{ $challenge->target_pages ? ' و'.$challenge->target_pages.' صفحة' : '' }}
                        {{ $challenge->shelf ? ' من «'.$challenge->shelf->name.'»' : '' }}
                        · {{ $challenge->circle_level ? 'للمستوى '.$challenge->circle_level : 'للمعهد كلّه' }}
                    </span>
                    <span class="latin-numerals text-sm opacity-80"><bdi>{{ $challenge->starts_on->toDateString() }}</bdi> — <bdi>{{ $challenge->ends_on->toDateString() }}</bdi></span>
                    <span class="latin-numerals text-sm font-semibold">+{{ (float) $challenge->reward_points }} نقطة · أنجزه {{ $challenge->completions_count }}</span>
                </button>
            @endforeach
        </div>

        <flux:modal name="challenge-form" class="w-full max-w-lg">
            <form wire:submit="save" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ $editingId ? 'تعديل تحدٍّ' : 'تحدٍّ جديد' }}</flux:heading>
                <flux:input wire:model="form.title" label="العنوان" placeholder="أربعة كتب في رمضان" data-test="challenge-title" />
                <flux:textarea wire:model="form.description" label="الوصف (اختياري)" rows="2" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="form.starts_on" type="date" label="من" />
                    <flux:input wire:model="form.ends_on" type="date" label="إلى" />
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:input wire:model="form.target_books" type="number" min="1" label="عدد الكتب" />
                    <flux:input wire:model="form.target_pages" type="number" min="1" label="الصفحات (اختياري)" />
                    <flux:input wire:model="form.reward_points" type="number" step="0.5" min="0" label="المكافأة" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="form.shelf_uuid" label="من تصنيف">
                        <flux:select.option value="">أيّ تصنيف</flux:select.option>
                        @foreach ($this->shelves as $shelf)
                            <flux:select.option value="{{ $shelf->uuid }}">{{ $shelf->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="form.circle_level" label="لمستوى">
                        <flux:select.option value="">المعهد كلّه</flux:select.option>
                        @foreach (Circle::LEVELS as $level)
                            <flux:select.option value="{{ $level }}">{{ $level }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <div class="flex justify-between gap-2">
                    @if ($editingId)
                        <flux:button wire:click="delete({{ $editingId }})" wire:confirm="حذفُ التحدّي؟ تبقى مكافآتُ من أنجزه." variant="danger" icon="trash">حذف</flux:button>
                    @endif
                    <div class="ms-auto flex gap-2">
                        <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                        <flux:button type="submit" variant="primary" data-test="save-challenge">حفظ</flux:button>
                    </div>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
