<?php

use App\Actions\CloseOwnInstitute;
use App\Actions\ImportIntoOwnInstitute;
use App\Concerns\InteractsWithInstitute;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * ✅ م.11.8 — المديرُ وبياناتُ معهده كلِّها، بلا رجوعٍ إلى الفريق: يصدّرها في Excel، ويضيف إليها حلقاتٍ وطلاباً من
 * مصنّف، ويطلب إغلاقَ المعهد.
 */
new #[Title('الاستيراد والتصدير')] class extends Component {
    use InteractsWithInstitute, WithFileUploads;

    public $workbook = null;

    /**
     * @var array{checked: bool, errors: list<string>, warnings: list<string>, counts: list<array{label: string, count: int}>, imported: bool}|null
     */
    public ?array $report = null;

    public string $closeConfirmation = '';

    public string $closeReason = '';

    public function checkWorkbook(): void
    {
        $this->runImport(dryRun: true);
    }

    public function importWorkbook(): void
    {
        $this->runImport(dryRun: false);
    }

    private function runImport(bool $dryRun): void
    {
        abort_unless(Auth::user()->can('institute.import') && $this->institute !== null, 403);

        $this->validate(
            ['workbook' => ['required', 'file', 'mimes:xlsx', 'max:'.ImportIntoOwnInstitute::MAX_KILOBYTES]],
            attributes: ['workbook' => 'المصنّف'],
        );

        $result = app(ImportIntoOwnInstitute::class)->handle(Auth::user(), $this->institute, $this->workbook->getRealPath(), $dryRun);

        $this->report = ['checked' => $dryRun, ...$result];

        if ($result['imported']) {
            $this->workbook = null;
            Flux::toast(variant: 'success', text: 'أُضيفت بياناتُ المصنّف إلى المعهد.');
        }
    }

    /**
     * ✅ م.11.8c — يُؤرشف المعهدُ الآن، فيُخرج الطلبُ التالي أهلَه كلَّهم (EnsureInstituteIsOperational)، ومنهم المدير.
     */
    public function closeInstitute(): void
    {
        abort_unless(Auth::user()->can('institute.close') && $this->institute !== null, 403);

        $this->validate(
            ['closeConfirmation' => ['required', 'string', 'max:255'], 'closeReason' => ['nullable', 'string', 'max:500']],
            attributes: ['closeConfirmation' => 'اسم المعهد', 'closeReason' => 'السبب'],
        );

        try {
            app(CloseOwnInstitute::class)->handle(Auth::user(), $this->institute, $this->closeConfirmation, $this->closeReason);
        } catch (\RuntimeException $exception) {
            $this->addError('closeConfirmation', $exception->getMessage());

            return;
        }

        $this->redirect(route('dashboard'), navigate: false);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الاستيراد والتصدير" subheading="بياناتُ معهدك في Excel: تنزيلُها كاملةً، والإضافةُ إليها من مصنّف — وإغلاقُ المعهد" />

    @can('institute.export')
        <section class="max-w-3xl space-y-3 rounded-xl border border-line bg-raised p-6" data-test="export-section">
            <flux:heading size="lg">تصدير المعهد</flux:heading>
            <flux:text>
                مصنّفٌ واحد فيه المعهدُ ودواماته، والأساتذة، وورقةٌ لكل حلقةٍ بطلابها، وأولياءُ الأمور، وأسماءُ الدخول (بلا كلمات المرور).
                احفظه نسخةً لك، أو انقل به بياناتك إلى حيث تشاء.
            </flux:text>
            <flux:button :href="route('institute.data.export')" icon="arrow-down-tray" variant="primary" data-test="export-institute">
                تنزيل بيانات المعهد (xlsx)
            </flux:button>
        </section>
    @endcan

    @can('institute.import')
        <section class="max-w-3xl space-y-4 rounded-xl border border-line bg-raised p-6" data-test="import-section">
            <div class="space-y-1">
                <flux:heading size="lg">الإضافة من Excel</flux:heading>
                <flux:text>
                    يضيف إلى معهدك حلقاتٍ جديدة بطلابها وأوليائهم، وأساتذةً ودوامات. الحلقةُ الموجودة باسمها تُرفض ولا تُدمج،
                    والأستاذُ والدوامُ الموجودان باسمهما يُستعملان. وخطأٌ واحد يُلغي الإضافة كلَّها ويُسرد مع غيره بموضعه.
                    والحساباتُ تُنشأ بلا كلمات مرور: أصدِرها بعدُ من «بيانات الدخول».
                </flux:text>
            </div>

            <flux:callout icon="document-arrow-down" variant="secondary">
                <flux:callout.text>ابدأ من النموذج الفارغ: فيه التعليمات، وورقةٌ للأساتذة، وورقةٌ لكل حلقةٍ بطلابها.</flux:callout.text>
                <x-slot name="actions">
                    <flux:button :href="route('institute.data.template')" size="sm" icon="arrow-down-tray" data-test="download-template">تحميل النموذج الفارغ</flux:button>
                </x-slot>
            </flux:callout>

            <flux:input type="file" wire:model="workbook" accept=".xlsx" label="المصنّف (xlsx)" data-test="import-workbook" />

            @if ($report)
                @if ($report['errors'] !== [])
                    <flux:callout variant="danger" icon="x-circle" data-test="import-errors">
                        <flux:callout.heading>لم يُضف شيء — صحّح المصنّف ثم أعد ({{ count($report['errors']) }})</flux:callout.heading>
                        <flux:callout.text>
                            <ul class="mt-2 max-h-64 list-disc space-y-1 overflow-y-auto ps-5">
                                @foreach ($report['errors'] as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                @else
                    <flux:callout :variant="$report['checked'] ? 'secondary' : 'success'" icon="check-circle" data-test="import-ok">
                        <flux:callout.heading>{{ $report['checked'] ? 'المصنّف سليم — لم يُحفظ شيء بعد.' : 'أُضيف المصنّف إلى المعهد.' }}</flux:callout.heading>
                        <flux:callout.text>
                            <span class="latin-numerals">{{ collect($report['counts'])->map(fn ($row) => $row['label'].': '.$row['count'])->implode(' · ') }}</span>
                            @unless ($report['checked'])
                                <br>وزّع بياناتِ دخول الحسابات الجديدة من «بيانات الدخول».
                            @endunless
                        </flux:callout.text>
                    </flux:callout>
                @endif

                @if ($report['warnings'] !== [])
                    <flux:callout variant="warning" icon="exclamation-triangle">
                        <flux:callout.heading>تنبيهات ({{ count($report['warnings']) }})</flux:callout.heading>
                        <flux:callout.text>
                            <ul class="mt-2 max-h-40 list-disc space-y-1 overflow-y-auto ps-5">
                                @foreach ($report['warnings'] as $warning)
                                    <li>{{ $warning }}</li>
                                @endforeach
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                @endif
            @endif

            <div class="flex flex-wrap gap-2">
                <flux:button wire:click="checkWorkbook" icon="magnifying-glass" data-test="check-workbook">تحقّق بلا حفظ</flux:button>
                <flux:button wire:click="importWorkbook" variant="primary" icon="arrow-up-tray" data-test="run-import"
                    wire:confirm="تُضاف حلقاتُ المصنّف وطلابُه إلى المعهد الآن. متابعة؟">
                    أضِف إلى المعهد
                </flux:button>
            </div>
        </section>
    @endcan

    @can('institute.close')
        <section class="max-w-3xl space-y-3 rounded-xl border border-red-300 bg-raised p-6 dark:border-red-900" data-test="close-section">
            <flux:heading size="lg">إغلاق المعهد</flux:heading>
            <flux:text>
                يُؤرشف المعهدُ فوراً فلا يدخله أحدٌ من أهله — أنت والمشرفون والأساتذة والطلاب وأولياؤهم — وتتوقّف تطبيقاتُهم.
                ويبقى {{ \App\Actions\CloseOwnInstitute::graceDays() }} يوماً يستطيع فريقُ نزلاً في أثنائها إعادتَه كما كان، ثم تُحذف بياناتُه نهائياً.
                نزّل بيانات المعهد قبل الإغلاق إن أردت الاحتفاظ بها.
            </flux:text>

            <flux:modal.trigger name="close-institute">
                <flux:button variant="danger" icon="archive-box-x-mark" data-test="open-close-institute">إغلاق المعهد…</flux:button>
            </flux:modal.trigger>

            <flux:modal name="close-institute" class="md:w-lg">
                <form wire:submit="closeInstitute" class="space-y-4">
                    <flux:heading size="lg">إغلاق «{{ $this->institute?->name }}»</flux:heading>
                    <flux:text>للتأكيد، اكتب اسم المعهد كما هو.</flux:text>

                    <flux:input wire:model="closeConfirmation" :label="'اسم المعهد'" autocomplete="off" data-test="close-confirmation" />
                    <flux:textarea wire:model="closeReason" label="السبب (اختياري)" rows="2" />

                    <div class="flex justify-end gap-2">
                        <flux:modal.close>
                            <flux:button variant="ghost">تراجع</flux:button>
                        </flux:modal.close>
                        <flux:button type="submit" variant="danger" data-test="confirm-close-institute">أغلق المعهد</flux:button>
                    </div>
                </form>
            </flux:modal>
        </section>
    @endcan
</div>
