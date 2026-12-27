<?php

use App\Actions\ImportInstitute;
use App\Models\Institute;
use App\Queries\InstituteAdminQuery;
use App\Support\PanelScope;
use App\Support\XlsxReader;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('المعاهد')] class extends Component {
    use WithFileUploads, WithPagination;

    /** مصنّف الاستيراد (xlsx) — بنيتُه في docs/IMPORT.md، وهو ما يكتبه «تصدير Excel» نفسُه. */
    public $workbook;

    /** الحساباتُ بأسماء دخولها وبلا كلمات حتى تُصدَر من «بيانات الدخول» — كخيار --without-passwords. */
    public bool $withoutPasswords = true;

    /**
     * نتيجةُ آخر فحصٍ أو استيراد: الأخطاءُ والتنبيهات والأعداد.
     *
     * @var array{checked: bool, imported: ?string, errors: list<string>, warnings: list<string>, counts: array<string, int>}|null
     */
    public ?array $importReport = null;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Institute>
     */
    #[Computed]
    public function institutes(): LengthAwarePaginator
    {
        return app(InstituteAdminQuery::class)->list($this->search);
    }

    public function currentInstituteId(): ?int
    {
        return PanelScope::resolve()?->id;
    }

    /**
     * الدخول إلى معهد: تبديل السياق ثم إعادة تحميل كاملة — كل ما في اللوحة مشتقّ
     * من المعهد، فإعادة بناء الخصائص المحسوبة واحدةً واحدة أطول وأخطأ.
     */
    public function enter(Institute $institute): void
    {
        if (! PanelScope::switchTo($institute)) {
            abort(403);
        }

        Flux::toast(variant: 'success', text: "أنت الآن داخل «{$institute->name}».");

        $this->redirect(route('dashboard'), navigate: false);
    }

    public function openImport(): void
    {
        $this->reset('workbook', 'importReport');
        $this->withoutPasswords = true;
        $this->resetValidation();

        Flux::modal('import-institute')->show();
    }

    /**
     * فحصٌ بلا حفظ: يكتب المعهدَ كاملاً ثم يتراجع — أصدقُ تحقّقٍ لأنه يمرّ بالقيود كلِّها.
     */
    public function checkWorkbook(): void
    {
        $this->runImport(dryRun: true);
    }

    /**
     * الاستيراد: كلُّه أو لا شيء — خطأٌ واحد يُلغي المعهدَ كاملاً ويُسرد مع غيره بمواضعها.
     */
    public function importWorkbook(): void
    {
        $this->runImport(dryRun: false);
    }

    private function runImport(bool $dryRun): void
    {
        $this->validate(
            ['workbook' => ['required', 'file', 'mimes:xlsx', 'max:20480']],
            attributes: ['workbook' => 'مصنّف الاستيراد'],
        );

        try {
            $result = app(ImportInstitute::class)->handle(
                XlsxReader::read($this->workbook->getRealPath()),
                $dryRun,
                $this->withoutPasswords,
            );
        } catch (Throwable $exception) {
            report($exception);
            $result = ['errors' => ['تعذّرت قراءة المصنّف: '.$exception->getMessage()], 'warnings' => [], 'counts' => [], 'institute' => null];
        }

        $this->importReport = [
            'checked' => $dryRun,
            'imported' => $result['institute']?->name,
            'errors' => array_values($result['errors']),
            'warnings' => array_values(array_unique($result['warnings'])),
            'counts' => $result['counts'],
        ];

        if ($result['institute'] !== null) {
            unset($this->institutes);
            Flux::toast(variant: 'success', text: "استُورد «{$result['institute']->name}».");
        }
    }

    public function toggleActive(Institute $institute): void
    {
        $institute->update(['is_active' => ! $institute->is_active]);

        unset($this->institutes);
        Flux::toast(variant: 'success', text: $institute->is_active ? 'فُعّل المعهد.' : 'عُطّل المعهد.');
    }

    /**
     * حذف ناعم: SoftDeletes مفعّلة على النموذج، فالبيانات تبقى ويمكن التراجع من
     * قاعدة البيانات — والمعهد العامل لا يُحذف من تحت قدمَي صاحبه.
     */
    public function delete(Institute $institute): void
    {
        if ($institute->id === $this->currentInstituteId()) {
            Flux::toast(variant: 'danger', text: 'لا يمكن حذف المعهد الذي تعمل فيه الآن — بدّل إلى غيره أولاً.');

            return;
        }

        $institute->delete();

        unset($this->institutes);
        Flux::toast(variant: 'success', text: 'حُذف المعهد.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="المعاهد" subheading="إنشاء المعاهد وتحريرها والتنقّل بينها">
        <x-slot name="actions">
            <flux:button :href="route('institutes.overview')" wire:navigate variant="ghost" icon="chart-bar">لوحة المقارنة</flux:button>
            <flux:button wire:click="openImport" variant="ghost" icon="arrow-up-tray" data-test="import-institute">استيراد من Excel</flux:button>
            <flux:button :href="route('institutes.create')" wire:navigate variant="primary" icon="plus" data-test="new-institute">معهد جديد</flux:button>
        </x-slot>
    </x-page-header>

    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="ابحث باسم المعهد" class="sm:max-w-md" />

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->institutes->isEmpty())
            <flux:text class="p-6 text-center">لا توجد معاهد مطابقة.</flux:text>
        @else
            <flux:table :paginate="$this->institutes">
                <flux:table.columns>
                    <flux:table.column>المعهد</flux:table.column>
                    <flux:table.column>الاسم المختصر</flux:table.column>
                    <flux:table.column>الحلقات</flux:table.column>
                    <flux:table.column>الطلاب</flux:table.column>
                    <flux:table.column>الأساتذة</flux:table.column>
                    <flux:table.column>الدورة الجارية</flux:table.column>
                    <flux:table.column>الحالة</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->institutes as $institute)
                        <flux:table.row :key="$institute->id">
                            <flux:table.cell>
                                <div class="flex items-center gap-3">
                                    @if ($institute->logo_path)
                                        <x-institute-logo :path="$institute->logo_path" class="flex shrink-0" img-class="h-8 w-14 object-contain" plate="dark:rounded-md dark:bg-white dark:p-0.5" />
                                    @else
                                        <flux:icon icon="building-library" class="size-8 text-muted" />
                                    @endif

                                    <span>{{ $institute->name }}</span>

                                    @if ($institute->id === $this->currentInstituteId())
                                        <flux:badge size="sm" color="lime">الحالي</flux:badge>
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $institute->short_name ?: '—' }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $institute->circles_count }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $institute->students_count }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $institute->teachers_count }}</flux:table.cell>
                            <flux:table.cell>{{ $institute->courses->first()?->name ?: '—' }}</flux:table.cell>
                            <flux:table.cell>
                                {{-- ✅ م.11.5d — قرارُ الفريق (status) يسبق مفتاحَ المدير (is_active). --}}
                                @if (! $institute->isOperational())
                                    <flux:badge size="sm" :color="$institute->status->color()">{{ $institute->status->label() }}</flux:badge>
                                @else
                                    <flux:badge size="sm" :color="$institute->is_active ? 'lime' : 'zinc'">
                                        {{ $institute->is_active ? 'فعّال' : 'معطّل' }}
                                    </flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button icon="ellipsis-horizontal" size="sm" variant="subtle" />
                                    <flux:menu>
                                        <flux:menu.item wire:click="enter('{{ $institute->uuid }}')" icon="arrow-left-end-on-rectangle">دخول كـ</flux:menu.item>
                                        <flux:menu.item :href="route('institutes.edit', $institute)" wire:navigate icon="pencil">تعديل</flux:menu.item>
                                        <flux:menu.item :href="route('institutes.export', $institute)" icon="arrow-down-tray" data-test="export-institute">تصدير Excel</flux:menu.item>
                                        <flux:menu.item wire:click="toggleActive('{{ $institute->uuid }}')" :icon="$institute->is_active ? 'pause' : 'play'">
                                            {{ $institute->is_active ? 'تعطيل' : 'تفعيل' }}
                                        </flux:menu.item>
                                        <flux:menu.separator />
                                        <flux:menu.item wire:click="delete('{{ $institute->uuid }}')" wire:confirm="حذف معهد «{{ $institute->name }}»؟ لا يدخله أحدٌ بعد حذفه." icon="trash" variant="danger">حذف</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>
    <flux:modal name="import-institute" class="w-full max-w-2xl">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">استيراد معهد من Excel</flux:heading>
                <flux:text class="mt-1">
                    ينشئ معهداً جديداً كاملاً: الدورة والدوامات والأساتذة والحلقات والطلاب بأوليائهم ومحفوظاتهم. لا يدمج في معهدٍ قائم.
                    والمصنّفُ بأوراق «تصدير Excel» وأعمدتها نفسِها.
                </flux:text>
            </div>

            <flux:callout icon="document-arrow-down" variant="secondary">
                <flux:callout.text>
                    أرسل إلى المعهد نموذجاً فارغاً يملؤه: فيه التعليمات، وورقةٌ للمعهد ودواماته، وأخرى للأساتذة، وورقةٌ لكل حلقةٍ بطلابها.
                </flux:callout.text>
                <x-slot name="actions">
                    <flux:button :href="route('institutes.template')" size="sm" icon="arrow-down-tray" data-test="download-template">تحميل النموذج الفارغ</flux:button>
                </x-slot>
            </flux:callout>

            <flux:input type="file" wire:model="workbook" accept=".xlsx" label="مصنّف الاستيراد (xlsx)" data-test="import-workbook" />

            <flux:switch wire:model="withoutPasswords" label="الحسابات بلا كلمات مرور حتى تُصدَر من «بيانات الدخول»" />

            @if ($importReport)
                @if ($importReport['errors'] !== [])
                    <flux:callout variant="danger" icon="x-circle" data-test="import-errors">
                        <flux:callout.heading>لم يُستورد شيء — صحّح المصنّف ثم أعد ({{ count($importReport['errors']) }})</flux:callout.heading>
                        <flux:callout.text>
                            <ul class="mt-2 max-h-64 list-disc space-y-1 overflow-y-auto ps-5">
                                @foreach ($importReport['errors'] as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                @else
                    <flux:callout :variant="$importReport['checked'] ? 'secondary' : 'success'" icon="check-circle" data-test="import-ok">
                        <flux:callout.heading>
                            {{ $importReport['checked'] ? 'المصنّف سليم — لم يُحفظ شيء بعد.' : 'استُورد «'.$importReport['imported'].'».' }}
                        </flux:callout.heading>
                        <flux:callout.text>
                            <span class="latin-numerals">
                                {{ collect($importReport['counts'])->map(fn ($count, $label) => $label.': '.$count)->implode(' · ') }}
                            </span>
                            @unless ($importReport['checked'])
                                <br>بقي: إسنادُ مشرف المعهد (المستخدمون)، ورفعُ الشعار (بيانات المعهد)، وتوزيعُ بيانات الدخول.
                            @endunless
                        </flux:callout.text>
                    </flux:callout>
                @endif

                @if ($importReport['warnings'] !== [])
                    <flux:callout variant="warning" icon="exclamation-triangle">
                        <flux:callout.heading>تنبيهات ({{ count($importReport['warnings']) }})</flux:callout.heading>
                        <flux:callout.text>
                            <ul class="mt-2 max-h-40 list-disc space-y-1 overflow-y-auto ps-5">
                                @foreach ($importReport['warnings'] as $warning)
                                    <li>{{ $warning }}</li>
                                @endforeach
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                @endif
            @endif

            <div class="flex flex-wrap gap-2">
                <flux:button wire:click="checkWorkbook" variant="filled" icon="magnifying-glass" data-test="check-workbook">فحص بلا حفظ</flux:button>
                <flux:button
                    wire:click="importWorkbook"
                    wire:confirm="يُنشأ المعهد بكامل بياناته الآن. متابعة؟"
                    variant="primary"
                    icon="arrow-up-tray"
                    data-test="run-import"
                >استيراد</flux:button>
                <flux:modal.close><flux:button variant="ghost">إغلاق</flux:button></flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
