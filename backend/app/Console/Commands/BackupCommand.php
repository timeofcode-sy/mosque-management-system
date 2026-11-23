<?php

namespace App\Console\Commands;

use App\Actions\BackUpInstituteFiles;
use App\Actions\CreateBackup;
use App\Models\BackupUpload;
use App\Models\Institute;
use App\Support\InstituteDatabase;
use App\Support\TelegramBackupChannel;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * النسخةُ الليلية — يكتبها CreateBackup، ويقلّم الأمرُ ما تجاوز مدّةَ الحفظ.
 *
 * ✅ م.11.4 — وتُرسل مشفّرةً إلى قناة Telegram متى ضُبطت (TelegramBackupChannel)، فيُبقي الخادمُ آخرَ نسخةٍ وحدها.
 * وفي تخطيط `per_institute`: أرشيفٌ للمركزية، وأرشيفٌ لكل ملف معهدٍ تغيّر منذ آخر نسخة (BackUpInstituteFiles).
 */
class BackupCommand extends Command
{
    protected $signature = 'mousqe:backup
                            {--keep= : كم يوماً تُحفظ النسخ محلّياً حين لا Telegram (الافتراضُ من config/backup.php)}
                            {--path= : مجلَّدُ الوجهة}
                            {--all : في per_institute: كلُّ ملفٍّ ولو لم يتغيّر}
                            {--telegram-test : يرسل رسالةً تجريبية إلى القناة ولا ينسخ شيئاً}';

    protected $description = 'ينسخ قاعدة البيانات ورفوعات المعهد احتياطياً، ويرسلها إلى Telegram متى ضُبط';

    public function handle(CreateBackup $backup, BackUpInstituteFiles $files, TelegramBackupChannel $telegram): int
    {
        if ($this->option('telegram-test')) {
            return $this->testTelegram($telegram);
        }

        if ($telegram->configured() && blank(config('backup.password'))) {
            $this->error('لا تُرسل نسخةٌ إلى Telegram بلا تشفير: اضبط BACKUP_PASSWORD في .env.');

            return self::FAILURE;
        }

        $directory = (string) ($this->option('path') ?: config('backup.path'));

        if (InstituteDatabase::isPerInstitute()) {
            return $this->perInstitute($files, $telegram, $directory);
        }

        try {
            $archivePath = $backup->handle($directory);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('النسخة: '.$archivePath.' ('.$this->humanSize((int) filesize($archivePath)).')');

        $shipped = $this->ship($telegram, $archivePath, null, null, 'نزلاً · القاعدة كاملة', 'mousqe-*.zip');
        $offsite = $this->sendOffsite($archivePath);

        return $shipped && $offsite === self::SUCCESS ? self::SUCCESS : self::FAILURE;
    }

    /**
     * المركزيةُ كلَّ ليلة، وكلُّ ملف معهدٍ تغيّر منذ آخر نسخةٍ أو مضى عليه `full_every_days`. وفشلُ ملفٍّ لا يوقف غيرَه.
     */
    private function perInstitute(BackUpInstituteFiles $files, TelegramBackupChannel $telegram, string $directory): int
    {
        $databases = app(InstituteDatabase::class);
        $failed = 0;
        $root = rtrim($directory, '/\\').DIRECTORY_SEPARATOR;

        $failed += $this->attempt('المركزية', fn (): bool => $this->ship(
            $telegram, $files->central($root.'central'), null, null, 'نزلاً · القاعدة المركزية', 'nuzuln-central-*.zip',
        ));

        foreach (Institute::query()->orderBy('id')->get() as $institute) {
            if (! is_file($databases->path($institute))) {
                $this->error("«{$institute->name}»: لا ملفَّ لقاعدته.");
                $failed++;

                continue;
            }

            $marker = $databases->run($institute, fn (): int => $files->marker());

            if (! $this->option('all') && $this->unchangedSinceLastBackup($institute, $marker)) {
                $this->line("«{$institute->name}»: لم يتغيّر منذ آخر نسخة.");

                continue;
            }

            $failed += $this->attempt($institute->name, function () use ($files, $telegram, $institute, $root): bool {
                ['path' => $path, 'marker' => $marker] = $files->institute($institute, $root.'institutes'.DIRECTORY_SEPARATOR.$institute->uuid);

                return $this->ship($telegram, $path, $institute, $marker, "نزلاً · {$institute->name}", 'nuzuln-'.$institute->uuid.'-*.zip');
            });
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  Closure(): bool  $callback
     */
    private function attempt(string $label, Closure $callback): int
    {
        try {
            return $callback() ? 0 : 1;
        } catch (Throwable $exception) {
            report($exception);
            $this->error("«{$label}»: {$exception->getMessage()}");

            return 1;
        }
    }

    private function unchangedSinceLastBackup(Institute $institute, int $marker): bool
    {
        $last = BackupUpload::query()
            ->where('institute_id', $institute->id)
            ->whereIn('status', [BackupUpload::SENT, BackupUpload::LOCAL])
            ->latest('id')
            ->first();

        return $last !== null
            && $last->marker === $marker
            && $last->created_at->greaterThan(now()->subDays(max(1, (int) config('backup.full_every_days'))));
    }

    /**
     * يرسل الأرشيفَ إلى Telegram ويسجّله، ثم يقلّم مجلّده: بعد إرسالٍ ناجح تبقى هذه وحدها، وبلا Telegram يُحفظ
     * `keep_days`. والإرسالُ الفاشل يُبقي كلَّ ما في المجلّد — لا تُحذف نسخةٌ لم تصل مكاناً آخر.
     */
    private function ship(TelegramBackupChannel $telegram, string $archivePath, ?Institute $institute, ?int $marker, string $title, string $pattern): bool
    {
        $record = [
            'institute_id' => $institute?->id,
            'archive' => basename($archivePath),
            'sha256' => (string) hash_file('sha256', $archivePath),
            'bytes' => (int) filesize($archivePath),
            'marker' => $marker,
        ];

        $this->line("{$title}: ".basename($archivePath).' ('.$this->humanSize($record['bytes']).')');

        if (! $telegram->configured()) {
            $this->record([...$record, 'status' => BackupUpload::LOCAL]);
            $this->pruneOlderThan(dirname($archivePath), $pattern, (int) ($this->option('keep') ?: config('backup.keep_days')));

            return true;
        }

        $caption = $title.' · '.now()->format('Y-m-d H:i').' · sha256:'.substr($record['sha256'], 0, 16);

        try {
            $messageIds = $telegram->send($archivePath, $caption);
        } catch (Throwable $exception) {
            report($exception);
            $this->record([...$record, 'status' => BackupUpload::FAILED, 'error' => mb_substr($exception->getMessage(), 0, 1000)]);
            $this->error("{$title}: لم تصل Telegram — {$exception->getMessage()}. النسخةُ المحلّية باقية.");

            return false;
        }

        $this->record([...$record, 'status' => BackupUpload::SENT, 'message_ids' => $messageIds, 'parts' => count($messageIds)]);
        $this->line('  ← Telegram ('.count($messageIds).' رسالة)');

        foreach (glob(dirname($archivePath).DIRECTORY_SEPARATOR.$pattern) ?: [] as $older) {
            if ($older !== $archivePath) {
                @unlink($older);
            }
        }

        return true;
    }

    /**
     * يُسجَّل في backup_uploads — إلا قبل ترحيل الجدول: deploy-release.sh ينسخ قبل `migrate`، فأوّلُ نشرٍ لهذا الإصدار
     * ينسخ والجدولُ لم يُنشأ بعد.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function record(array $attributes): void
    {
        if (Schema::hasTable('backup_uploads')) {
            BackupUpload::create($attributes);
        }
    }

    private function testTelegram(TelegramBackupChannel $telegram): int
    {
        if (! $telegram->configured()) {
            $this->error('اضبط BACKUP_TELEGRAM_BOT_TOKEN و BACKUP_TELEGRAM_CHAT_ID في .env.');

            return self::FAILURE;
        }

        try {
            $telegram->test('نزلاً: قناةُ النسخ الاحتياطية تعمل · '.now()->format('Y-m-d H:i'));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('وصلت الرسالةُ التجريبية إلى القناة.');

        return self::SUCCESS;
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

    private function pruneOlderThan(string $directory, string $pattern, int $keepDays): void
    {
        if ($keepDays <= 0) {
            return;
        }

        $cutoff = now()->subDays($keepDays)->getTimestamp();
        $removed = 0;

        foreach (glob(rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$pattern) ?: [] as $file) {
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
