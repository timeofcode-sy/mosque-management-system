<?php

namespace App\Console\Commands;

use App\Actions\CreateBackup;
use Illuminate\Console\Command;
use RuntimeException;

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

        return self::SUCCESS;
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
