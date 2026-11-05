<?php

use App\Actions\SaveLibrarySettings;
use App\Concerns\InteractsWithInstitute;
use App\Enums\ReadingLevel;
use App\Enums\Weekday;
use App\Models\Circle;
use App\Support\BadgeSettings;
use App\Support\LibraryForm;
use App\Support\LibrarySettings;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * إعداداتُ المكتبة والشارات — م.10.3، لمن يملك إعدادات المعهد (مديره): التفعيل، والصيغةُ المركّبة،
 * والمستوى القرائي، ولوحةُ التميّز (الأسماءُ وعددُ أوائل كلّ مستوى)، ونهايةُ أسبوع الشارات وإشعارُها.
 */
new #[Title('إعدادات المكتبة')] class extends Component {
    use InteractsWithInstitute;

    /** @var array<string, mixed> */
    public array $library = [];

    /** @var array<string, mixed> */
    public array $badges = [];

    public function mount(): void
    {
        $this->requireInstitute();

        $this->library = LibrarySettings::for($this->institute)->toArray();
        $this->library['leaderboard']['top_per_level'] = array_replace(
            array_fill_keys(Circle::LEVELS, null),
            (array) $this->library['leaderboard']['top_per_level'],
        );
        $this->badges = BadgeSettings::for($this->institute)->toArray();
    }

    public function save(): void
    {
        $this->library['leaderboard']['top_per_level'] = array_filter(
            (array) $this->library['leaderboard']['top_per_level'],
            fn ($top): bool => filled($top),
        );

        $validated = $this->validate([
            ...LibraryForm::settingsRules(),
            'badges.week_ends_on' => ['required', 'integer', 'min:0', 'max:6'],
            'badges.notify' => ['boolean'],
        ]);

        app(SaveLibrarySettings::class)->handle($this->institute, $validated['library'], $validated['badges']);

        $this->mount();
        Flux::toast(variant: 'success', text: $this->library['enabled'] ? 'حُفظت الإعدادات، والمكتبة مفعّلة.' : 'حُفظت الإعدادات.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-library-nav />

    <x-page-header heading="إعدادات المكتبة والشارات" :subheading="$this->institute?->name" />


    <form wire:submit="save" class="flex flex-col gap-6">
        <section class="flex flex-col gap-4 rounded-xl border border-line bg-raised p-5">
            <flux:heading size="lg">المكتبة</flux:heading>
            <flux:switch wire:model.live="library.enabled" label="المكتبةُ مفعّلة" description="تظهر «مكتبتي» للطلاب وأولياء أمورهم، ويُفتح بابُها في برنامج الإدارة. وأوّلُ تفعيلٍ ينشئ التصنيفات الخمسة." data-test="library-enabled" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="library.default_loan_days" type="number" min="1" label="مدة الإعارة الافتراضية (أيام)" />
                <flux:input wire:model="library.max_active_loans" type="number" min="1" label="أقصى كتبٍ مع الطالب معاً" />
                <flux:switch wire:model="library.count_in_total" label="تدخل نقاطُ المكتبة مجموعَ الطالب" class="sm:mt-7" />
            </div>
        </section>

        <section class="flex flex-col gap-4 rounded-xl border border-line bg-raised p-5">
            <flux:heading size="lg">نقاط الإرجاع</flux:heading>
            <flux:text>أساسُ التصنيف × معاملُ المستوى + صفحاتٌ (نقطةٌ لكلّ N صفحة، بسقف) + الالتزامُ بالموعد. وأساسُ كلّ تصنيف يُضبط من الفهرس.</flux:text>
            <div class="grid gap-4 sm:grid-cols-4">
                @foreach (ReadingLevel::cases() as $level)
                    <flux:input wire:model="library.points.level_multiplier.{{ $level->value }}" type="number" step="0.5" min="0" :label="'معامل «'.$level->label().'»'" />
                @endforeach
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="library.points.pages_per_point" type="number" min="1" label="صفحاتُ النقطة الواحدة" />
                <flux:input wire:model="library.points.pages_cap" type="number" min="0" label="سقفُ نقاط الصفحات" />
                <flux:input wire:model="library.points.on_time" type="number" step="0.5" min="0" label="نقاطُ الالتزام بالموعد" />
            </div>
        </section>

        <section class="flex flex-col gap-4 rounded-xl border border-line bg-raised p-5">
            <flux:heading size="lg">المستوى القرائي ولوحة التميّز</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach ([0 => 'من «مبتدئ» إلى «مثابر»', 1 => 'إلى «متميّز»', 2 => 'إلى «متقن»'] as $index => $label)
                    <flux:input wire:model="library.reader_levels.{{ $index }}" type="number" min="1" :label="$label.' (نقطة)'" />
                @endforeach
            </div>
            <flux:switch wire:model="library.leaderboard.names" label="تُظهر اللوحةُ أسماءَ الأوائل للطلاب" description="وإلا فالرتبُ والنقاط وحدها." />
            <flux:input wire:model="library.leaderboard.top_default" type="number" min="1" max="50" label="عددُ الأوائل الظاهرين في كلّ مستوى" class="max-w-xs" />
            <flux:text size="sm">ولكلّ مستوى عددُه إن شئت (فارغٌ = العددُ أعلاه):</flux:text>
            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @foreach (Circle::LEVELS as $level)
                    <flux:input wire:model="library.leaderboard.top_per_level.{{ $level }}" type="number" min="1" max="50" :label="$level" />
                @endforeach
            </div>
        </section>

        <section class="flex flex-col gap-4 rounded-xl border border-line bg-raised p-5">
            <flux:heading size="lg">الشارات</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="badges.week_ends_on" label="آخرُ يومٍ في أسبوع الشارات" description="بعده تُمنح أوسمةُ أوائل الأسبوع ليلاً.">
                    @foreach (Weekday::options() as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:switch wire:model="badges.notify" label="إشعارُ الطالب ووليّ أمره بكلّ وسام" class="sm:mt-7" />
            </div>
        </section>

        <div class="flex justify-end">
            <flux:button type="submit" variant="primary" data-test="save-library-settings">حفظ الإعدادات</flux:button>
        </div>
    </form>
</div>
