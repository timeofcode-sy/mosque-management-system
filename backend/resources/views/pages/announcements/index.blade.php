<?php

use App\Actions\PublishAnnouncement;
use App\Actions\ReplaceStoredImage;
use App\Concerns\InteractsWithInstitute;
use App\Models\Announcement;
use App\Models\CourseCircle;
use App\Queries\AnnouncementQuery;
use App\Support\PanelScope;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * إعلاناتُ المعهد — ✅ م.8.1، **وهي الطرفُ الكاتب** الذي كان ينقص جدولاً قائماً
 * منذ م.1 ([PHASE-8-STAGES.MD §1.3](../../../../docs/phases/PHASE-8-STAGES.MD)).
 *
 * بلا هذه الشاشة تبقى `GET /student/me/announcements` نقطةً لا محتوى لها، وشاشةُ
 * الطالب وعداً لا يُنجَز — نظيرَ ما تحذّر منه [CLIENTS.md §3](CLIENTS.md) عن
 * أعذار ولي الأمر بلا طاقمٍ يراجعها.
 */
new #[Title('الإعلانات')] class extends Component {
    use InteractsWithInstitute, WithFileUploads;

    public ?int $editingId = null;

    /** 🔄 1.1.0 — صورةُ الإعلان: تُرفع مع الحفظ، وتُحذف بزرّها. */
    public $image = null;

    public ?string $existingImagePath = null;

    public bool $removeImage = false;

    /** الإعلانُ المفتوح في صفحة التفاصيل. */
    public ?int $viewingId = null;

    public string $title = '';

    public string $body = '';

    public string $scope = 'all';

    /** @var array<int, int> */
    public array $circleIds = [];

    /**
     * الفئاتُ المستهدفة: طلاب وأولياء أمور وأساتذة، فئةٌ أو أكثر. الافتراضيُّ الطلاب كما كان قبل الفئات.
     *
     * @var array<int, string>
     */
    public array $audience = ['students'];

    public bool $publishNow = true;

    public function mount(): void
    {
        $this->requireInstitute();
    }

    /**
     * @return Collection<int, Announcement>
     */
    #[Computed]
    public function announcements(): Collection
    {
        return app(AnnouncementQuery::class)->forInstitute($this->institute);
    }

    /**
     * حلقاتُ الدورة الجارية — وهي وحدها ما يصلح نطاقاً لإعلانٍ يُقرأ اليوم.
     *
     * @return Collection<int, CourseCircle>
     */
    #[Computed]
    public function circles(): Collection
    {
        $course = $this->institute?->currentCourse();

        if ($course === null) {
            return new Collection;
        }

        return CourseCircle::query()
            ->where('course_id', $course->id)
            ->with('circle')
            ->get();
    }

    #[Computed]
    public function viewing(): ?Announcement
    {
        return $this->viewingId === null ? null : $this->announcements->firstWhere('id', $this->viewingId);
    }

    public function show(Announcement $announcement): void
    {
        PanelScope::ensureOwns($announcement);

        $this->viewingId = $announcement->id;
        unset($this->viewing);

        Flux::modal('announcement-detail')->show();
    }

    public function create(): void
    {
        $this->reset('editingId', 'title', 'body', 'scope', 'circleIds', 'publishNow', 'audience', 'image', 'existingImagePath', 'removeImage');
        $this->publishNow = true;
        $this->audience = ['students'];
        $this->resetValidation();

        Flux::modal('announcement-form')->show();
    }

    public function edit(Announcement $announcement): void
    {
        PanelScope::ensureOwns($announcement);

        $this->editingId = $announcement->id;
        $this->title = $announcement->title;
        $this->body = $announcement->body;
        $this->scope = $announcement->scope;
        $this->circleIds = array_map('intval', $announcement->scope_ids ?? []);
        $this->audience = $announcement->audience ?? ['students'];
        $this->publishNow = $announcement->published_at !== null;
        $this->image = null;
        $this->existingImagePath = $announcement->image_path;
        $this->removeImage = false;
        $this->resetValidation();

        Flux::modal('announcement-detail')->close();
        Flux::modal('announcement-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
            'scope' => ['required', 'in:all,circle'],
            // نطاقُ «حلقة» بلا حلقةٍ واحدة إعلانٌ لا يقرؤه أحد — يُمنع في
            // الاستمارة لا يُكتشَف بعد النشر.
            'circleIds' => ['array', 'required_if:scope,circle'],
            'circleIds.*' => ['integer'],
            // فئةٌ واحدة على الأقل، وما يُعرف منها فقط: إعلانٌ بلا قرّاء لا يراه أحد.
            'audience' => ['required', 'array', 'min:1'],
            'audience.*' => ['in:'.implode(',', Announcement::AUDIENCES)],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:'.ReplaceStoredImage::MAX_KILOBYTES],
        ], attributes: [
            'image' => 'الصورة',
            'title' => 'العنوان',
            'body' => 'النص',
            'scope' => 'النطاق',
            'circleIds' => 'الحلقات',
            'audience' => 'الفئات المستهدفة',
        ]);

        $announcement = app(PublishAnnouncement::class)->handle(
            $this->institute,
            [
                'title' => $validated['title'],
                'body' => $validated['body'],
                'scope' => $validated['scope'],
                'scope_ids' => $validated['circleIds'] ?? [],
                'audience' => $validated['audience'],
                'published_at' => $this->publishNow ? now() : null,
            ],
            auth()->user(),
            $this->editingId === null ? null : $this->findOwned(Announcement::class, $this->editingId),
        );

        $images = app(ReplaceStoredImage::class);

        if ($this->image !== null) {
            $images->store($announcement, 'image_path', 'announcements', $this->image);
        } elseif ($this->removeImage) {
            $images->remove($announcement, 'image_path');
        }

        $this->reset('image', 'removeImage');
        unset($this->announcements);

        Flux::modal('announcement-form')->close();
        Flux::toast(
            variant: 'success',
            text: $this->publishNow ? 'نُشر الإعلان ويظهر للفئات المستهدفة الآن.' : 'حُفظ الإعلان مسودّةً ولا يظهر لأحد.',
        );
    }

    public function unpublish(Announcement $announcement): void
    {
        PanelScope::ensureOwns($announcement);

        // السحبُ إخفاءٌ لا حذف: الإعلانُ يبقى في السجلّ وتُفرَّغ `published_at`،
        // فمن سحبه بالخطأ يعيده بضغطة.
        $announcement->update(['published_at' => null]);

        unset($this->announcements);

        Flux::toast(variant: 'warning', text: 'سُحب الإعلان ولم يعد يظهر للطلاب.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الإعلانات" :subheading="$this->institute?->name">
        <x-slot name="actions">
            <flux:button wire:click="create" variant="primary" icon="plus" data-test="new-announcement">إعلان جديد</flux:button>
        </x-slot>
    </x-page-header>

    <flux:text>
        اختر من يقرؤه: الطلاب أو أولياء الأمور أو الأساتذة، فئةً أو أكثر. ووجّهه إلى المعهد كلِّه أو إلى حلقاتٍ بعينها —
        فيصل طلابَ تلك الحلقات وأولياءَ أمورهم وأساتذتَها، ولا يصل غيرَهم.
    </flux:text>

    @if ($this->announcements->isEmpty())
        <div class="rounded-xl border border-line bg-raised p-10 text-center">
            <flux:text>لا إعلاناتٍ بعد.</flux:text>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" data-test="announcement-cards">
            @foreach ($this->announcements as $announcement)
                <x-announcement-card
                    :announcement="$announcement"
                    wire:key="announcement-{{ $announcement->id }}"
                    wire:click="show('{{ $announcement->uuid }}')"
                    data-test="announcement-card"
                >
                    <x-slot name="actions">
                        <flux:button wire:click="edit('{{ $announcement->uuid }}')" size="sm" variant="ghost" icon="pencil">تعديل</flux:button>
                        @if ($announcement->published_at !== null)
                            <flux:button wire:click="unpublish('{{ $announcement->uuid }}')" size="sm" variant="ghost" icon="eye-slash">سحب</flux:button>
                        @endif
                        <flux:text size="sm" class="ms-auto self-center">
                            {{ $announcement->scope === 'all' ? 'المعهد كلّه' : 'حلقات محدّدة ('.count($announcement->scope_ids ?? []).')' }}
                        </flux:text>
                    </x-slot>
                </x-announcement-card>
            @endforeach
        </div>
    @endif

    <flux:modal name="announcement-form" class="w-full max-w-xl">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? 'تعديل إعلان' : 'إعلان جديد' }}</flux:heading>

            <flux:input wire:model="title" label="العنوان" data-test="announcement-title" />
            <flux:textarea wire:model="body" label="النص" rows="5" data-test="announcement-body" />

            <x-image-upload
                model="image"
                label="صورة الإعلان (اختيارية)"
                :existing-url="$existingImagePath && ! $removeImage ? Storage::url($existingImagePath) : null"
                size="h-28 w-48"
                hint="تظهر في بطاقة الإعلان بنسبة 16:9 — PNG أو JPG أو WebP، حتى 2 ميغابايت"
                wire:key="announcement-image-{{ $editingId ?? 'new' }}"
            />
            @if ($existingImagePath && ! $removeImage && $image === null)
                <flux:button wire:click="$set('removeImage', true)" size="sm" variant="ghost" icon="trash" class="self-start" data-test="remove-announcement-image">حذف الصورة</flux:button>
            @endif

            <flux:checkbox.group wire:model="audience" label="الفئات المستهدفة" data-test="announcement-audience">
                @foreach (Announcement::AUDIENCE_LABELS as $key => $label)
                    <flux:checkbox value="{{ $key }}" label="{{ $label }}" />
                @endforeach
            </flux:checkbox.group>
            <flux:error name="audience" />

            <flux:select wire:model.live="scope" label="النطاق" data-test="announcement-scope">
                <flux:select.option value="all">المعهد كلّه</flux:select.option>
                <flux:select.option value="circle">حلقات محدّدة</flux:select.option>
            </flux:select>

            @if ($scope === 'circle')
                <flux:checkbox.group wire:model="circleIds" label="الحلقات">
                    @foreach ($this->circles as $courseCircle)
                        <flux:checkbox value="{{ $courseCircle->id }}" label="{{ $courseCircle->circle?->name }}" />
                    @endforeach
                </flux:checkbox.group>

                @if ($this->circles->isEmpty())
                    <flux:text size="sm">لا حلقاتٍ في الدورة الجارية — فعّل دورةً أوّلاً.</flux:text>
                @endif
            @endif

            <flux:checkbox wire:model="publishNow" label="انشره الآن" description="المسودّة تُحفظ ولا تظهر لأحد." />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="save-announcement">حفظ</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- صفحةُ الإعلان: الصورةُ كاملة، ثم العنوانُ والنصّ والفئاتُ والتاريخ — نظيرُ AnnouncementDetailScreen. --}}
    <flux:modal name="announcement-detail" class="w-full max-w-2xl">
        @if ($viewing = $this->viewing)
            <article class="flex flex-col gap-4" data-test="announcement-detail">
                @if ($viewing->image_path)
                    <img src="{{ Storage::url($viewing->image_path) }}" alt="" class="max-h-[60vh] w-full rounded-lg object-contain" />
                @else
                    <div class="nz-pattern-night flex aspect-video w-full items-center justify-center rounded-lg">
                        <img src="{{ asset('brand/logos/nuzuln-mark-on-night.svg') }}" alt="" class="h-16 w-16" />
                    </div>
                @endif

                <h2 class="font-display text-2xl text-ink">{{ $viewing->title }}</h2>

                <div class="flex flex-wrap items-center gap-2">
                    @foreach ($viewing->audience ?? ['students'] as $audienceKey)
                        <span class="nz-tag nz-tag--bronze">{{ Announcement::AUDIENCE_LABELS[$audienceKey] ?? $audienceKey }}</span>
                    @endforeach
                    <span class="text-sm text-muted">
                        · {{ $viewing->scope === 'all' ? 'المعهد كلّه' : 'حلقات محدّدة' }}
                    </span>
                    <span class="latin-numerals ms-auto text-sm text-muted">
                        {{ $viewing->published_at?->format('Y-m-d H:i') ?? 'مسودّة' }}
                    </span>
                </div>

                <p class="whitespace-pre-line leading-8 text-ink">{{ $viewing->body }}</p>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <flux:button wire:click="edit('{{ $viewing->uuid }}')" variant="primary" icon="pencil">تعديل</flux:button>
                    <flux:modal.close><flux:button variant="ghost">إغلاق</flux:button></flux:modal.close>
                </div>
            </article>
        @endif
    </flux:modal>
</div>
