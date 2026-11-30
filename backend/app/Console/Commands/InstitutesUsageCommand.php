<?php

namespace App\Console\Commands;

use App\Models\ChangeLog;
use App\Models\Institute;
use App\Support\InstituteDatabase;
use App\Support\TeamAlert;
use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * ✅ م.11.9a — السعةُ كلَّ ليلة: حجمُ ملفّ كل معهد وآخرُ كتابةٍ فيه، والقرصُ والـinodes مقابل حصّة الاستضافة.
 *
 * - **آخرُ نشاط:** أحدثُ صفٍّ في `change_log` المعهد — كلُّ كتابةٍ تُزامَن تمرّ به — فيُحدَّث `institutes.last_activity_at`
 *   ومنه يقرأ `institutes:prune-inactive` الخمول. يُكتب بلا أحداث النموذج: تحديثُه لا يصير تغييراً يُزامَن.
 * - **الحصّة:** حين تُضبط (`tenancy.usage.disk_quota_gb` و`inode_quota`) يُقاس مجلّدُ الحساب نفسُه بالمرور عليه، لأن
 *   PHP لا يرى حصّة Hostinger (يرى قرصَ الخادم كلَّه). وبلا حصّة: القرصُ كما يراه النظام، ولا inodes.
 * - **التنبيه** عند كل عتبةٍ في `warn_at` (60 و80): في السجلّ وقناة Telegram (TeamAlert).
 *
 * والتقريرُ الأخير في الذاكرة المؤقّتة (`institutes.usage`) تعرضه «لوحة المعاهد».
 */
class InstitutesUsageCommand extends Command
{
    public const string CACHE_KEY = 'institutes.usage';

    protected $signature = 'institutes:usage {--top=10 : كم معهداً يُعرض من الأكبر}';

    protected $description = 'يقيس حجم ملف كل معهد وآخر نشاطه، والقرص والـinodes، وينبّه عند العتبات';

    public function handle(InstituteDatabase $databases, TeamAlert $alert): int
    {
        $institutes = Institute::query()->orderBy('id')->get();
        $rows = [];

        foreach ($institutes as $institute) {
            $rows[] = [
                'institute' => $institute,
                'bytes' => $this->fileBytes($databases, $institute),
                'last_change' => $this->lastChange($databases, $institute),
            ];
        }

        foreach ($rows as $row) {
            $this->recordActivity($row['institute'], $row['last_change']);
        }

        $disk = $this->disk();
        $report = [
            'measured_at' => now()->toIso8601String(),
            'institutes' => count($rows),
            'databases_bytes' => array_sum(array_map(fn (array $row): int => $row['bytes'] ?? 0, $rows)),
            ...$disk,
        ];

        Cache::forever(self::CACHE_KEY, $report);

        $this->table(
            ['المعهد', 'الملف', 'آخر كتابة'],
            collect($rows)
                ->sortByDesc('bytes')
                ->take(max(1, (int) $this->option('top')))
                ->map(fn (array $row): array => [
                    $row['institute']->name,
                    $row['bytes'] === null ? '—' : self::human($row['bytes']),
                    $row['last_change']?->toDateString() ?? '—',
                ])
                ->values()
                ->all(),
        );

        $this->line(sprintf(
            'المعاهد %d · قواعدها %s · القرص %s · الـinodes %s',
            $report['institutes'],
            self::human($report['databases_bytes']),
            $report['disk_percent'] === null ? '—' : self::human((int) $report['disk_used']).' ('.$report['disk_percent'].'%)',
            $report['inodes_percent'] === null ? '—' : number_format((int) $report['inodes_used']).' ('.$report['inodes_percent'].'%)',
        ));

        if (($warning = $this->warning($report)) !== null) {
            $alert->send($warning);
            $this->warn($warning);
        }

        return self::SUCCESS;
    }

    /**
     * الملفُّ وملحقُ WAL: ما لم يُدمج بعدُ في الملف جزءٌ من حجمه على القرص.
     */
    private function fileBytes(InstituteDatabase $databases, Institute $institute): ?int
    {
        if (! InstituteDatabase::isPerInstitute()) {
            return null;
        }

        $bytes = 0;

        foreach (['', '-wal'] as $suffix) {
            $path = $databases->path($institute).$suffix;
            $bytes += is_file($path) ? (int) filesize($path) : 0;
        }

        return $bytes;
    }

    private function lastChange(InstituteDatabase $databases, Institute $institute): ?Carbon
    {
        $query = fn (): mixed => ChangeLog::query()->where('scope_key', 'institute:'.$institute->uuid)->max('created_at');

        try {
            if (InstituteDatabase::isPerInstitute()) {
                if (! is_file($databases->path($institute))) {
                    return null;
                }

                $value = $databases->run($institute, $query);
            } else {
                $value = $query();
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->error("«{$institute->name}»: {$exception->getMessage()}");

            return null;
        }

        return $value === null ? null : Carbon::parse($value);
    }

    private function recordActivity(Institute $institute, ?Carbon $lastChange): void
    {
        if ($lastChange === null || ($institute->last_activity_at !== null && $institute->last_activity_at->greaterThanOrEqualTo($lastChange))) {
            return;
        }

        Institute::query()->whereKey($institute->id)->toBase()->update(['last_activity_at' => $lastChange]);
    }

    /**
     * @return array{disk_used: ?int, disk_total: ?int, disk_percent: ?float, inodes_used: ?int, inodes_total: ?int, inodes_percent: ?float}
     */
    private function disk(): array
    {
        $path = (string) (config('nuzuln.tenancy.usage.path') ?: base_path());
        $quotaGb = config('nuzuln.tenancy.usage.disk_quota_gb');
        $inodeQuota = config('nuzuln.tenancy.usage.inode_quota');

        if (filled($quotaGb) || filled($inodeQuota)) {
            [$bytes, $files] = $this->walk($path);
            $diskTotal = filled($quotaGb) ? (int) round((float) $quotaGb * 1024 ** 3) : null;
            $inodeTotal = filled($inodeQuota) ? (int) $inodeQuota : null;

            return [
                'disk_used' => $bytes,
                'disk_total' => $diskTotal,
                'disk_percent' => $diskTotal ? round($bytes / $diskTotal * 100, 1) : null,
                'inodes_used' => $files,
                'inodes_total' => $inodeTotal,
                'inodes_percent' => $inodeTotal ? round($files / $inodeTotal * 100, 1) : null,
            ];
        }

        $total = @disk_total_space($path) ?: null;
        $free = @disk_free_space($path);
        $used = $total === null || $free === false ? null : (int) ($total - $free);

        return [
            'disk_used' => $used,
            'disk_total' => $total === null ? null : (int) $total,
            'disk_percent' => $used === null ? null : round($used / $total * 100, 1),
            'inodes_used' => null,
            'inodes_total' => null,
            'inodes_percent' => null,
        ];
    }

    /**
     * حجمُ المجلّد وعددُ ما فيه (ملفّاتٍ ومجلّدات: كلٌّ منها inode). الروابطُ الرمزية لا تُتبع، فلا يُعدّ إصدارٌ مرّتين.
     *
     * @return array{0: int, 1: int}
     */
    private function walk(string $path): array
    {
        if (! is_dir($path)) {
            return [0, 0];
        }

        $bytes = 0;
        $entries = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD,
        );

        foreach ($iterator as $entry) {
            $entries++;

            if ($entry->isFile() && ! $entry->isLink()) {
                $bytes += (int) $entry->getSize();
            }
        }

        return [$bytes, $entries];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function warning(array $report): ?string
    {
        // ✅ 2026-11-30 — بلا حصّةٍ مضبوطة فالرقمُ قرصُ الخادم المشترك كلِّه لا حصّةُ الحساب: نبّه 74% وحصّتُنا 2%.
        // فيُعرض ولا يُنبَّه به؛ التنبيهُ لما قيس مقابل الحصّة وحده.
        if (blank(config('nuzuln.tenancy.usage.disk_quota_gb')) && blank(config('nuzuln.tenancy.usage.inode_quota'))) {
            return null;
        }

        $thresholds = collect((array) config('nuzuln.tenancy.usage.warn_at', [60, 80]))->map(fn ($value): float => (float) $value)->sortDesc();
        $lines = [];

        foreach (['disk_percent' => 'القرص', 'inodes_percent' => 'الـinodes'] as $key => $label) {
            $percent = $report[$key];
            $crossed = $percent === null ? null : $thresholds->first(fn (float $threshold): bool => $percent >= $threshold);

            if ($crossed !== null) {
                $lines[] = "{$label}: {$percent}% (فوق {$crossed}%)";
            }
        }

        if ($lines === []) {
            return null;
        }

        return '⚠️ نزلاً · السعة: '.implode(' · ', $lines)." — {$report['institutes']} معهداً. راجع مؤشرات الترقية (PHASE-11-STAGES §11.9).";
    }

    public static function human(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        $value = (float) $bytes;

        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return round($value, $index === 0 ? 0 : 1).' '.$units[$index];
    }
}
