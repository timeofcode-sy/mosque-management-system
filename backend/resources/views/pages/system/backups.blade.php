<?php

use App\Actions\CreateBackup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * النسخ الاحتياطية — أداة مبرمج (system.debug).
 *
 * تصديرُ قاعدة البيانات كاملةً من الخادم بزرٍّ واحد (مع رفوعات المعاهد: شعاراتها)، وتنزيلُ
 * ما كتبته النسخةُ الليلية (`mousqe:backup`) في مجلَّد النسخ.
 */
new #[Title('النسخ الاحتياطية')] class extends Component {
    /**
     * @return Collection<int, array{name: string, bytes: int, created_at: \Carbon\CarbonInterface}>
     */
    #[Computed]
    public function backups(): Collection
    {
        $directory = rtrim(config('backup.path'), '/\\');

        return collect(glob($directory.DIRECTORY_SEPARATOR.'mousqe-*.zip') ?: [])
            ->filter(fn (string $path) => preg_match(CreateBackup::PATTERN, basename($path)) === 1)
            ->map(fn (string $path) => [
                'name' => basename($path),
                'bytes' => (int) filesize($path),
                'created_at' => Date::createFromTimestamp((int) filemtime($path), config('app.timezone')),
            ])
            ->sortByDesc('name')
            ->values();
    }

    #[Computed]
    public function driver(): string
    {
        return (string) config('database.connections.'.config('database.default').'.driver');
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="النسخ الاحتياطية" subheading="صدِّر قاعدة البيانات كاملةً من الخادم، أو نزِّل نسخةً من النسخ الليلية" />

    @if (session('backup-error'))
        <flux:callout variant="danger" icon="exclamation-triangle" heading="تعذّر تصدير النسخة" data-test="backup-error">
            <flux:callout.text dir="auto">{{ session('backup-error') }}</flux:callout.text>
        </flux:callout>
    @endif

    <div class="flex flex-col gap-4 rounded-xl border border-line bg-raised p-6 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="lg">تصدير قاعدة البيانات الآن</flux:heading>
            <flux:text class="mt-1">
                أرشيف ZIP فيه القاعدة كاملة (<span dir="ltr" class="latin-numerals">{{ $this->driver }}</span>) ورفوعات المعاهد، يُكتب على الخادم ثم يُنزَّل إلى جهازك.
                احفظه في مكانٍ آمن: فيه بيانات كل المعاهد.
            </flux:text>
        </div>

        <form method="POST" action="{{ route('system.backups.store') }}" class="shrink-0" x-data="{ busy: false }" x-on:submit="busy = true; setTimeout(() => busy = false, 8000)">
            @csrf
            <flux:button type="submit" variant="primary" icon="arrow-down-tray" x-bind:disabled="busy" data-test="export-database">
                <span x-show="! busy">صدِّر نسخةً الآن</span>
                <span x-show="busy" x-cloak>جارٍ التصدير…</span>
            </flux:button>
        </form>
    </div>

    <div class="rounded-xl border border-line bg-raised">
        @if ($this->backups->isEmpty())
            <flux:text class="p-6 text-center">لا توجد نسخ على الخادم بعد.</flux:text>
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>النسخة</flux:table.column>
                    <flux:table.column>الوقت</flux:table.column>
                    <flux:table.column>الحجم</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->backups as $backup)
                        <flux:table.row :key="$backup['name']">
                            <flux:table.cell class="latin-numerals" dir="ltr">{{ $backup['name'] }}</flux:table.cell>
                            <flux:table.cell class="latin-numerals whitespace-nowrap">
                                {{ $backup['created_at']->format('Y-m-d') }}
                                <span class="block text-xs text-muted">{{ $backup['created_at']->format('H:i') }}</span>
                            </flux:table.cell>
                            <flux:table.cell class="latin-numerals whitespace-nowrap" dir="ltr">{{ Number::fileSize($backup['bytes'], precision: 1) }}</flux:table.cell>
                            <flux:table.cell class="text-end">
                                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('system.backups.download', $backup['name'])" data-test="download-backup">
                                    تنزيل
                                </flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>
</div>
