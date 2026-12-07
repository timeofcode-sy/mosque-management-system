<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\Institute;
use App\Support\AttendanceSettings;
use App\Support\InstituteForm;
use App\Support\InstituteTheme;
use App\Support\PanelScope;
use App\Support\PointsSettings;
use App\Support\SabrSettings;
use App\Support\StudentSettings;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('بيانات المعهد')] class extends Component {
    use InteractsWithInstitute, WithFileUploads;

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
     * إعدادات النقاط كما تُعرض في النموذج — تُقرأ وتُكتب في institutes.settings['points'].
     *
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

    public function mount(): void
    {
        $institute = $this->institute;

        $this->points = PointsSettings::for($institute)->toArray();
        $this->theme = InstituteTheme::for($institute)->toArray();
        $this->attendance = AttendanceSettings::for($institute)->toArray();
        $this->sabr = SabrSettings::for($institute)->toArray();
        $this->students = StudentSettings::for($institute)->toArray();

        if ($institute === null) {
            return;
        }

        $this->fill($institute->only('name', 'is_active'));
        // ✅ م.11.2b — العمودُ يقبل null (معهدٌ من الـ API أو الاستيراد أو التسجيل الذاتي بلا اسمٍ مختصر)، والخاصيّةُ نصّ.
        $this->short_name = (string) $institute->short_name;
        $this->phone = (string) $institute->phone;
        $this->email = (string) $institute->email;
        $this->address = (string) $institute->address;
    }

    public function save(): void
    {
        // 🔒 1.6.6 — بلا معهدٍ عامل كان الحفظُ ينشئ معهداً جديداً لأيّ مستخدم: مديرُ معهدٍ أُغلق أو حُذف
        // (أو طلبُ Livewire من لقطةٍ قديمة) يُنشئ معهداً لنفسه بلا تسجيلٍ ذاتيّ ولا حدود. الإنشاءُ للفريق وحده
        // (الدورُ العابر)، ولمن سواه طريقُ التسجيل الذاتي في /start.
        abort_if($this->institute === null && ! Auth::user()?->hasGlobalRole(), 403);

        $validated = $this->validate(InstituteForm::rules(), attributes: InstituteForm::attributes());

        $institute = $this->institute ?? new Institute;

        $institute->fill(InstituteForm::attributesFor($this->institute, $validated, $this->points, $this->logo, $this->card_logo_png, $this->card_logo_jpg));
        $institute->save();

        PanelScope::activate($institute);
        unset($this->institute, $this->currentCourse);
        $this->logo = null;
        $this->card_logo_png = null;
        $this->card_logo_jpg = null;

        Flux::toast(variant: 'success', text: 'حُفظت بيانات المعهد.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="بيانات المعهد" subheading="الاسم والشعار وبيانات التواصل — تظهر في الواجهات والتقارير" />

    <form wire:submit="save" class="max-w-2xl space-y-6 rounded-xl border border-line bg-raised p-6">
        <x-institute-form-fields
            :logo-url="$this->institute?->logo_path ? Storage::url($this->institute->logo_path) : null"
            :card-logo-png-url="$this->institute?->card_logo_png_path ? Storage::url($this->institute->card_logo_png_path) : null"
            :card-logo-jpg-url="$this->institute?->card_logo_jpg_path ? Storage::url($this->institute->card_logo_jpg_path) : null"
        />

        <flux:button type="submit" variant="primary" data-test="save-institute">حفظ</flux:button>
    </form>
</div>
