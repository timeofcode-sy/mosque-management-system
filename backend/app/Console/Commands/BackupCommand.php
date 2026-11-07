<?php

namespace App\Console\Commands;

use App\Actions\CreateBackup;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * النسخةُ الليلية — يكتبها CreateBackup، ويقلّم الأمرُ ما تجاوز مدّةَ الحفظ.
 */
class BackupCommand extends Command
{
    protected $signature = 'mousqe:backup
                            {--keep= : كم يوماً تُحفظ النسخ (الافتراضُ من config/backup.php)}
                            {--path= : مجلَّدُ الوجهة}';

    protected $description = 'ينسخ قاعدة البيانات ورفوعات المعهد في أرشيفٍ واحد موقَّت';

    public function handle(CreateBackup $backup): int
    {
        $directory = $this->option('path') ?: config('backup.path');
        $keepDays = (int) ($this->option('keep') ?: config('backup.keep_days'));

        try {
            $archivePath = $backup->handle($directory);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('النسخة: '.$archivePath.' ('.$this->humanSize((int) filesize($archivePath)).')');
        $this->pruneOlderThan($directory, $keepDays);

        return $this->sendOffsite($archivePath);
    }

    /**
     * نسخةٌ على قرصٍ آخر. فشلُها فشلٌ للأمر كلِّه، فيصل التنبيه: نسخةٌ محلية وحدها لا تنجو من ضياع الخادم.
     */
    private function sendOffsite(string $archivePath): int
    {
        $diskName = config('backup.offsite_disk');

        if (blank($diskName)) {
            return self::SUCCESS;
        }

        $name = basename($archivePath);

        try {
            $disk = Storage::disk($diskName);
            $disk->writeStream($name, fopen($archivePath, 'rb'));

            if ($disk->size($name) !== filesize($archivePath)) {
                throw new RuntimeException('حجمُ النسخة الخارجية لا يطابق الأصل.');
            }

            $this->pruneOffsite($disk);
        } catch (Throwable $exception) {
            report($exception);
            $this->error('تعذّر إرسالُ النسخة الخارجية: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->line("أُرسلت إلى {$diskName}: {$name}");

        return self::SUCCESS;
    }

    private function pruneOffsite(Filesystem $disk): void
    {
        $keepDays = (int) config('backup.keep_days');

        if ($keepDays <= 0) {
            return;
        }

        $cutoff = now()->subDays($keepDays)->getTimestamp();

        foreach ($disk->files() as $file) {
            if (preg_match(CreateBackup::PATTERN, $file) === 1 && $disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
            }
        }
    }

    private function pruneOlderThan(string $directory, int $keepDays): void
    {
        if ($keepDays <= 0) {
            return;
        }

        $cutoff = now()->subDays($keepDays)->getTimestamp();
        $removed = 0;

        foreach (glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.'mousqe-*.zip') ?: [] as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
                $removed++;
            }
        }

        if ($removed > 0) {
            $this->line("حُذفت {$removed} نسخةً أقدمَ من {$keepDays} يوماً.");
        }
    }

    private function humanSize(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => round($bytes / 1048576, 1).' م.ب',
            $bytes >= 1024 => round($bytes / 1024).' ك.ب',
            default => $bytes.' بايت',
        };
    }
}
