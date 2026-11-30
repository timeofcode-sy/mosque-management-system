<?php

use App\Actions\ChangeUserPassword;
use App\Actions\IssueMissingPasswords;
use App\Concerns\InteractsWithInstitute;
use App\Enums\PanelRole;
use App\Models\CourseCircle;
use App\Models\User;
use App\Queries\CredentialQuery;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * بيانات الدخول: عرضُها وتبديلُها وتسليمُها.
 *
 * كلمات المرور مخفيّة افتراضاً وتُكشف بمفتاح واحد — الشاشة تُفتح أمام قاعة فيها
 * طلاب، وكشفُ عمودٍ كامل بلا قصد تسريبٌ لحلقةٍ بأكملها.
 *
 * القيود كلها في CredentialQuery و ChangeUserPassword لا هنا: الرتبة تحكم من تُرى
 * بياناتُه ومن تُبدَّل كلمتُه، والواجهة تعرض ما يُرجَع إليها لا أكثر.
 */
new #[Title('بيانات الدخول')] class extends Component {
    use InteractsWithInstitute, WithPagination;

    /** عدد الصفوف في الصفحة: كشفُ المعهد يبلغ المئات (243 في التجربة). */
    private const PER_PAGE = 25;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    #[Url(except: '')]
    public string $circle = '';

    public bool $revealed = false;

    /** تبديل كلمة مرور حساب بعينه */
    public ?int $targetUserId = null;

    public string $targetName = '';

    public string $new_password = '';

    public ?string $issuedPassword = null;

    /** تغيّر المرشّح يعيد إلى الصفحة الأولى، وإلا بقي المستخدمُ على صفحةٍ لم تعد موجودة. */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRole(): void
    {
        $this->resetPage();
    }

    public function updatedCircle(): void
    {
        $this->resetPage();
    }

    public function mount(): void
    {
        $this->requireInstitute();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function rows(): Collection
    {
        if ($this->institute === null) {
            return new Collection;
        }

        return app(CredentialQuery::class)->rows(
            $this->institute,
            auth()->user(),
            $this->role,
            $this->search,
            $this->circle === '' ? null : (int) $this->circle,
        );
    }

    /**
     * صفحةٌ من الصفوف يقطّعها الاستعلامُ نفسه (CredentialQuery::page) — كانت الحساباتُ كلُّها تُجلب وتُفكّ
     * كلماتُها ثم تُقطّع هنا، فتُبطئ الشاشةُ بالمئات. والتصديرُ والطباعة يقرآن rows() كاملةً.
     */
    #[Computed]
    public function pagedRows(): LengthAwarePaginator
    {
        if ($this->institute === null) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, self::PER_PAGE);
        }

        return app(CredentialQuery::class)->page(
            $this->institute,
            auth()->user(),
            $this->role,
            $this->search,
            $this->circle === '' ? null : (int) $this->circle,
            self::PER_PAGE,
            $this->getPage(),
        )->withPath(request()->url());
    }

    /**
     * @return Collection<int, CourseCircle>
     */
    #[Computed]
    public function circles(): Collection
    {
        return $this->currentCourse?->courseCircles()->with('circle')->get() ?? new Collection;
    }

    /**
     * @return array<int, PanelRole>
     */
    #[Computed]
    public function roles(): array
    {
        return CredentialQuery::roles();
    }

    /**
     * المرشّحات نفسها تُمرَّر إلى التصدير والطباعة فتخرج القائمةُ المعروضة بعينها.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function exportParameters(): array
    {
        return array_filter([
            'q' => $this->search,
            'role' => $this->role,
            'circle' => $this->circle,
        ]);
    }

    /**
     * عددُ من لم تُصدَر لهم كلمةٌ بعد في المعهد كلِّه — لا في الصفحة المرشَّحة، فهو ما يُصدره الزرّ.
     */
    #[Computed]
    public function pendingCount(): int
    {
        if ($this->institute === null) {
            return 0;
        }

        return app(IssueMissingPasswords::class)->pending(auth()->user(), $this->institute);
    }

    /**
     * يُصدر كلمةً (ثمانية أرقام) لكلّ من لا كلمةَ له بعد، ولا يمسّ من صدرت له كلمةٌ أو بدّلها بنفسه.
     */
    public function issueMissingPasswords(): void
    {
        if ($this->institute === null) {
            return;
        }

        // الفعلُ نفسُه الذي يدعوه برنامجُ الإدارة (1.1.0).
        try {
            $issued = app(IssueMissingPasswords::class)->handle(auth()->user(), $this->institute);
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->rows, $this->pagedRows, $this->pendingCount);
        $left = $this->pendingCount;
        Flux::toast(variant: 'success', text: match (true) {
            $issued === 0 => 'لا حسابات بلا كلمة مرور.',
            $left > 0 => "أُصدرت {$issued} كلمة مرور، وبقي {$left} — اضغط مرّةً أخرى لإصدارها.",
            default => "أُصدرت {$issued} كلمة مرور.",
        });
    }

    public function openPasswordForm(int $userId, string $name): void
    {
        $this->targetUserId = $userId;
        $this->targetName = $name;
        $this->new_password = '';
        $this->issuedPassword = null;
        $this->resetValidation();

        Flux::modal('change-password')->show();
    }

    /**
     * كلمةٌ يكتبها المشرف، أو ثمانيةُ أرقام يولّدها النظام إن تُرك الحقل فارغاً.
     */
    public function changePassword(): void
    {
        $validated = $this->validate([
            'new_password' => ['nullable', 'string', 'min:8', 'max:64'],
        ], attributes: ['new_password' => 'كلمة المرور']);

        try {
            $this->issuedPassword = app(ChangeUserPassword::class)->handle(
                auth()->user(),
                User::findOrFail($this->targetUserId),
                $validated['new_password'] ?: null,
            );
        } catch (RuntimeException $exception) {
            Flux::toast(variant: 'danger', text: $exception->getMessage());

            return;
        }

        unset($this->rows, $this->pagedRows);
        Flux::toast(variant: 'success', text: 'بُدّلت كلمة المرور.');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="بيانات الدخول" subheading="أسماء المستخدمين وكلمات المرور للطباعة والتوزيع">
        <x-slot name="actions">
            {{-- 🔄 1.1.0: يظهر حين يكون في المعهد من لا كلمةَ له، ويغيب حين لا يبقى أحد. --}}
            @if (auth()->user()->can('credentials.manage') && $this->pendingCount > 0)
                <flux:button
                    wire:click="issueMissingPasswords"
                    wire:confirm="تُصدَر كلمةُ مرور جديدة لكل حسابٍ لم تُصدَر له كلمة بعد. متابعة؟"
                    icon="key"
                    variant="filled"
                    :disabled="$this->pendingCount === 0"
                    data-test="issue-missing-passwords"
                >توليد كلمات المرور لمن لا كلمة له ({{ $this->pendingCount }})</flux:button>
            @endif

            <flux:button
                :href="route('credentials.print', $this->exportParameters)"
                target="_blank"
                icon="printer"
                variant="ghost"
                data-test="print-credentials"
            >طباعة البطاقات</flux:button>

            <flux:button
                :href="route('credentials.csv', $this->exportParameters)"
                icon="arrow-down-tray"
                variant="primary"
                data-test="export-credentials"
            >تصدير CSV</flux:button>
        </x-slot>
    </x-page-header>

    <div class="flex flex-wrap items-end gap-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="ابحث بالاسم أو اسم المستخدم" class="sm:max-w-xs" />

        <flux:select wire:model.live="role" class="sm:max-w-40">
            <flux:select.option value="">كل الأدوار</flux:select.option>
            @foreach ($this->roles as $panelRole)
                <flux:select.option value="{{ $panelRole->value }}">{{ $panelRole->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        @if ($this->circles->isNotEmpty())
            <flux:select wire:model.live="circle" class="sm:max-w-56">
                <flux:select.option value="">كل الحلقات</flux:select.option>
                @foreach ($this->circles as $courseCircle)
                    <flux:select.option value="{{ $courseCircle->id }}">{{ $courseCircle->circle->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif

        <flux:switch wire:model.live="revealed" label="إظهار كلمات المرور" />
    </div>

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->rows->isEmpty())
            <flux:text class="p-6 text-center">لا توجد بيانات دخول مطابقة.</flux:text>
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>الاسم</flux:table.column>
                    <flux:table.column>الدور</flux:table.column>
                    <flux:table.column>اسم المستخدم</flux:table.column>
                    <flux:table.column>كلمة المرور</flux:table.column>
                    <flux:table.column>الحالة</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->pagedRows as $row)
                        <flux:table.row :key="$row['id']">
                            <flux:table.cell>{{ $row['name'] }}</flux:table.cell>
                            <flux:table.cell>{{ $row['role'] }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">{{ $row['username'] }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals">
                                @if ($row['pending'])
                                    <flux:text size="sm" class="text-muted">لم تُصدَر بعد</flux:text>
                                @elseif ($row['password'] === null)
                                    <flux:text size="sm" class="text-muted">غيّرها صاحبها</flux:text>
                                @elseif ($revealed)
                                    {{ $row['password'] }}
                                @else
                                    ••••••••
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$row['is_active'] ? 'lime' : 'zinc'">
                                    {{ $row['is_active'] ? 'نشط' : 'مقفل' }}
                                </flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('credentials.manage')
                                    <flux:button
                                        wire:click="openPasswordForm({{ $row['id'] }}, {{ \Illuminate\Support\Js::from($row['name']) }})"
                                        size="sm"
                                        variant="subtle"
                                        icon="key"
                                        data-test="change-password"
                                    >تبديل</flux:button>
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            <flux:pagination :paginator="$this->pagedRows" />
        @endif
    </div>

    <flux:modal name="change-password" class="w-full max-w-md">
        <form wire:submit="changePassword" class="space-y-6">
            <flux:heading size="lg">كلمة مرور {{ $targetName }}</flux:heading>

            @if ($issuedPassword)
                <flux:callout icon="key" variant="success">
                    <flux:callout.heading>كلمة المرور الجديدة</flux:callout.heading>
                    <flux:input readonly :value="$issuedPassword" class="latin-numerals mt-3" data-test="issued-password" />
                </flux:callout>

                <flux:modal.close><flux:button variant="primary">تمّ</flux:button></flux:modal.close>
            @else
                <flux:input
                    wire:model="new_password"
                    label="كلمة مرور جديدة"
                    description="اتركه فارغاً ليولّد النظام ثمانية أرقام"
                    class="latin-numerals"
                />

                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary" data-test="save-password">تبديل</flux:button>
                    <flux:modal.close><flux:button variant="ghost">إلغاء</flux:button></flux:modal.close>
                </div>
            @endif
        </form>
    </flux:modal>
</div>
