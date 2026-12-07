<?php

use App\Actions\CreateInstitute;
use App\Actions\SetInstituteStatus;
use App\Actions\UpdateInstitutePlan;
use App\Enums\InstituteStatus;
use App\Models\Institute;
use App\Support\AttendanceSettings;
use App\Support\InstituteDatabase;
use App\Support\InstituteFeatures;
use App\Support\InstituteForm;
use App\Support\InstituteLimits;
use App\Support\InstituteTheme;
use App\Support\PointsSettings;
use App\Support\SabrSettings;
use App\Support\StudentSettings;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * إنشاء معهد أو تحريره من نطاق المشرف الأعلى — الشاشة نفسها بحالتين.
 *
 * لا تستعمل InteractsWithInstitute: هذه الشاشة تحرّر معهداً بعينه لا «المعهد العامل»،
 * وربطُها بالجلسة كان سيُبدّل السياق بمجرّد فتح معهد آخر للتعديل.
 */
new #[Title('معهد')] class extends Component {
    use WithFileUploads;

    public ?Institute $institute = null;

    public string $name = '';

    public string $short_name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public bool $is_active = true;

    public $logo = null;
    public $card_logo_png = null;
    public $card_logo_jpg = null;

    /**
     * @var array<string, mixed>
     */
    public array $points = [];

    /**
     * ألوان المعهد الثلاثة — تُقرأ وتُكتب في institutes.settings['theme'].
     *
     * @var array<string, string>
     */
    public array $theme = [];

    /**
     * @var array<string, mixed>
     */
    public array $attendance = [];

    /**
     * @var array<string, mixed>
     */
    public array $sabr = [];

    /**
     * @var array<string, mixed>
     */
    public array $students = [];

    /**
     * ✅ م.11.5d — «حساب المعهد في نزلاً»: الحدود (فارغٌ بلا حد) والميزات، وسببُ الإيقاف.
     *
     * @var array<string, mixed>
     */
    public array $limits = [];

    /**
     * @var array<string, bool>
     */
    public array $features = [];

    public string $statusReason = '';

    public function mount(?Institute $institute = null): void
    {
        $this->points = PointsSettings::for($institute)->toArray();
        $this->theme = InstituteTheme::for($institute)->toArray();
        $this->attendance = AttendanceSettings::for($institute)->toArray();
        $this->sabr = SabrSettings::for($institute)->toArray();
        $this->students = StudentSettings::for($institute)->toArray();

        if ($institute?->exists !== true) {
            return;
        }

        $this->institute = $institute;
        $this->fill($institute->only('name', 'is_active'));
        // ✅ م.11.2b — العمودُ يقبل null، والخاصيّةُ نصّ: معهدٌ بلا اسمٍ مختصر كان يُسقط الصفحة بخطأ خادم.
        $this->short_name = (string) $institute->short_name;
        $this->phone = (string) $institute->phone;
        $this->email = (string) $institute->email;
        $this->address = (string) $institute->address;

        $this->fillPlan();
    }

    private function fillPlan(): void
    {
        foreach (InstituteLimits::KEYS as $key) {
            $this->limits[$key] = (string) (InstituteLimits::limitOf($this->institute, $key) ?? '');
        }

        foreach (array_keys(InstituteFeatures::catalog()) as $feature) {
            $this->features[$feature] = InstituteFeatures::enabled($this->institute, $feature);
        }
    }

    /**
     * الاستهلاكُ الآن مقابلَ كل حد — يُعدّ في ملف المعهد المعدَّل لا في المعهد العامل (per_institute).
     *
     * @return array<string, int>
     */
    #[Computed]
    public function usage(): array
    {
        if ($this->institute === null) {
            return [];
        }

        return app(InstituteDatabase::class)->run($this->institute, fn (): array => collect(InstituteLimits::KEYS)
            ->mapWithKeys(fn (string $key): array => [$key => InstituteLimits::usage($this->institute, $key)])
            ->all());
    }

    #[Computed]
    public function events(): Collection
    {
        return $this->institute?->events()->with('actor')->limit(8)->get() ?? collect();
    }

    public function savePlan(UpdateInstitutePlan $plan): void
    {
        $this->validate([
            'limits.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'features.*' => ['boolean'],
        ], attributes: ['limits.*' => 'الحد']);

        try {
            $plan->handle(auth()->user(), $this->institute, $this->limits, $this->features);
        } catch (\RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->institute->refresh();
        unset($this->events);
        Flux::toast(variant: 'success', text: 'حُفظت حدودُ المعهد وميزاتُه.');
    }

    public function setStatus(string $status, SetInstituteStatus $action): void
    {
        try {
            $action->handle(auth()->user(), $this->institute, InstituteStatus::from($status), $this->statusReason);
        } catch (\RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        $this->institute->refresh();
        $this->statusReason = '';
        unset($this->events);
        Flux::toast(variant: 'success', text: 'صار المعهد: '.$this->institute->status->label().'.');
    }

    public function save(): void
    {
        $validated = $this->validate(InstituteForm::rules(), attributes: InstituteForm::attributes());

        $attributes = InstituteForm::attributesFor($this->institute, $validated, $this->points, $this->logo, $this->card_logo_png, $this->card_logo_jpg);

        if ($this->institute === null) {
            app(CreateInstitute::class)->handle($attributes);

            Flux::toast(variant: 'success', text: 'أُنشئ المعهد ومعه دورة أولى مسودّة.');
            $this->redirect(route('institutes.index'), navigate: true);

            return;
        }

        $this->institute->fill($attributes)->save();
        $this->logo = null;
        $this->card_logo_png = null;
        $this->card_logo_jpg = null;

        Flux::toast(variant: 'success', text: 'حُفظت بيانات المعهد.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header
        :heading="$institute ? 'تعديل معهد' : 'معهد جديد'"
        :subheading="$institute?->name ?: 'يُنشأ معه دورة أولى مسودّة ليعمل التسجيل والتفقّد'"
    >
        <x-slot name="actions">
            <flux:button :href="route('institutes.index')" wire:navigate variant="ghost" icon="arrow-right">رجوع</flux:button>
        </x-slot>
    </x-page-header>

    <form wire:submit="save" class="max-w-2xl space-y-6 rounded-xl border border-line bg-raised p-6">
        <x-institute-form-fields
            :logo-url="$institute?->logo_path ? Storage::url($institute->logo_path) : null"
            :card-logo-png-url="$institute?->card_logo_png_path ? Storage::url($institute->card_logo_png_path) : null"
            :card-logo-jpg-url="$institute?->card_logo_jpg_path ? Storage::url($institute->card_logo_jpg_path) : null"
        />

        <flux:button type="submit" variant="primary" data-test="save-institute">حفظ</flux:button>
    </form>

    @if ($institute)
        {{-- ✅ م.11.5d — ما يقرّره فريقُ نزلاً وحده: الحالة والحدود والميزات (SetInstituteStatus و UpdateInstitutePlan). --}}
        <section class="max-w-2xl space-y-6 rounded-xl border border-line bg-raised p-6" data-test="institute-plan">
            <div class="flex items-center justify-between gap-4">
                <flux:heading size="lg">حساب المعهد في نزلاً</flux:heading>
                <flux:badge :color="$institute->status->color()">{{ $institute->status->label() }}</flux:badge>
            </div>

            @if ($institute->suspended_reason)
                <flux:callout variant="danger" icon="no-symbol" :heading="'السبب: '.$institute->suspended_reason" />
            @endif

            <div class="space-y-3">
                <flux:input wire:model="statusReason" label="سبب الإيقاف" description="يقرؤه أهلُ المعهد عند الدخول. مطلوبٌ للإيقاف." />

                <div class="flex flex-wrap gap-2">
                    @if ($institute->isOperational())
                        <flux:button wire:click="setStatus('suspended')" variant="danger" icon="pause" data-test="suspend-institute">إيقاف</flux:button>
                        <flux:button wire:click="setStatus('archived')" variant="ghost" icon="archive-box" wire:confirm="يُؤرشف المعهد فلا يدخله أحدٌ من أهله. متابعة؟">أرشفة</flux:button>
                    @else
                        <flux:button wire:click="setStatus('active')" variant="primary" icon="play" data-test="activate-institute">تفعيل</flux:button>
                    @endif
                </div>
            </div>

            <flux:separator text="الحدود" />

            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (\App\Support\InstituteLimits::KEYS as $key)
                    <flux:input
                        wire:model="limits.{{ $key }}"
                        type="number" min="0"
                        :label="\App\Support\InstituteLimits::label($key)"
                        :description="'المستعمل الآن: '.($this->usage[$key] ?? 0).' · فارغٌ بلا حد'"
                        class="latin-numerals"
                    />
                @endforeach
            </div>

            <flux:separator text="الميزات" />

            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (\App\Support\InstituteFeatures::catalog() as $feature => $definition)
                    <flux:switch wire:model="features.{{ $feature }}" :label="$definition['label']" />
                @endforeach
            </div>

            <flux:button wire:click="savePlan" variant="primary" data-test="save-plan">حفظ الحدود والميزات</flux:button>

            @if ($this->events->isNotEmpty())
                <flux:separator text="آخر القرارات" />

                <ul class="space-y-1 text-sm text-ink-muted">
                    @foreach ($this->events as $event)
                        <li>
                            <span class="latin-numerals">{{ $event->created_at?->format('Y-m-d H:i') }}</span>
                            · {{ $event->actor?->name ?? '—' }}
                            · {{ $event->label() }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</div>
