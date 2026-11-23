<?php

namespace App\Console\Commands;

use App\Models\Institute;
use App\Support\InstituteDatabase;
use App\Support\InstituteSyncEpoch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * ✅ م.11.4 — يستعيد ملفَّ معهدٍ واحد من نسخته (أرشيف BackUpInstituteFiles أو لقطة `.sqlite`)، ولا يمسّ غيرَه.
 *
 * الملفُّ الحالي لا يُحذف: يُنقل جانباً (`….before-restore-<الوقت>`) فيُرجَع إليه إن كانت النسخةُ الخطأ. ثم تُرحَّل
 * اللقطةُ إلى المخطّط الحالي، وتُرفع حقبةُ المعهد (InstituteSyncEpoch) فتعيد أجهزتُه بناءَ مخزنها وتُبقي طوابيرها.
 * والصورُ الناقصة على القرص تُعاد من الأرشيف، والموجودةُ لا تُستبدل.
 *
 * أرشيفٌ قُسم أجزاءً (`.zip.001`…) يُجمع أوّلاً بـ 7-Zip، ثم يُمرَّر الـ zip أو الـ sqlite المستخرج.
 */
class InstitutesRestoreCommand extends Command
{
    protected $signature = 'institutes:restore
        {institute : uuid المعهد}
        {--file= : الأرشيف (.zip) أو لقطةُ الملف (.sqlite)}
        {--force : بلا سؤال تأكيد}';

    protected $description = 'يستعيد ملفَّ قاعدة معهدٍ واحد من نسخته الاحتياطية';

    public function handle(InstituteDatabase $databases): int
    {
        if (! InstituteDatabase::isPerInstitute()) {
            $this->error('الاستعادةُ لمعهدٍ واحد في تخطيط per_institute وحده.');

            return self::FAILURE;
        }

        $institute = Institute::withTrashed()->where('uuid', (string) $this->argument('institute'))->first();

        if ($institute === null) {
            $this->error('لا معهدَ بهذا الـ uuid.');

            return self::FAILURE;
        }

        $workspace = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nuzuln-restore-'.bin2hex(random_bytes(4));
        mkdir($workspace, 0700, true);

        try {
            [$snapshot, $archive] = $this->snapshotFrom((string) $this->option('file'), $institute, $workspace);
            $this->assertUsable($snapshot);

            if (! $this->option('force') && ! $this->confirm("يُستبدل ملفُّ «{$institute->name}» بالنسخة، ويُنقل الحاليُّ جانباً. متابعة؟")) {
                return self::FAILURE;
            }

            $path = $databases->path($institute);
            $offsetBefore = is_file($path) ? $databases->run($institute, fn (): int => InstituteSyncEpoch::offset($institute)) : 0;
            $aside = $this->moveAside($databases, $institute, $path);

            copy($snapshot, $path);

            if (Artisan::call('institutes:migrate', ['--institute' => [$institute->uuid]]) !== 0) {
                throw new RuntimeException('اللقطةُ لم تُرحَّل إلى المخطّط الحالي: '.trim(Artisan::output()).($aside ? " — الملفُّ السابق في {$aside}" : ''));
            }

            $offset = $databases->run($institute, fn (): int => InstituteSyncEpoch::raiseAbove($institute, $offsetBefore));
            $uploads = $archive === null ? 0 : $this->restoreUploads($archive);

            $this->info("استُعيد «{$institute->name}». حقبةُ أجهزته رُفعت إلى +{$offset} فتعيد بناءَ مخزنها مع أوّل مزامنة.");
            $this->line('الصورُ المستعادة: '.$uploads.($aside ? " · الملفُّ السابق: {$aside}" : ''));

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            $this->removeDirectory($workspace);
        }
    }

    /**
     * @return array{0: string, 1: ?ZipArchive} اللقطةُ المستخرجة، والأرشيفُ مفتوحاً إن كان المصدرُ أرشيفاً
     */
    private function snapshotFrom(string $file, Institute $institute, string $workspace): array
    {
        if ($file === '' || ! is_file($file)) {
            throw new RuntimeException('حدّد النسخة: --file=/path/nuzuln-<uuid>-<الوقت>.zip أو لقطة .sqlite');
        }

        if (preg_match('/\.zip\.\d{3}$/', $file)) {
            throw new RuntimeException('هذا جزءٌ من أرشيفٍ مقسوم: اجمع الأجزاءَ أوّلاً بفتح الجزء الأوّل في 7-Zip، ثم مرّر الـ zip.');
        }

        if (! str_ends_with(strtolower($file), '.zip')) {
            $snapshot = $workspace.DIRECTORY_SEPARATOR.'institute.sqlite';
            copy($file, $snapshot);

            return [$snapshot, null];
        }

        $zip = new ZipArchive;

        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('الأرشيفُ لا يُفتح.');
        }

        if (filled(config('backup.password'))) {
            $zip->setPassword((string) config('backup.password'));
        }

        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);

        if (($manifest['institute_uuid'] ?? null) !== $institute->uuid) {
            throw new RuntimeException('الأرشيفُ لمعهدٍ آخر ('.($manifest['institute_name'] ?? 'غير معروف').') — لا يُستعاد فوق «'.$institute->name.'».');
        }

        if (! $zip->extractTo($workspace, 'institute.sqlite')) {
            throw new RuntimeException('تعذّر استخراجُ اللقطة: كلمةُ المرور (BACKUP_PASSWORD) غيرُ كلمة النسخة؟');
        }

        return [$workspace.DIRECTORY_SEPARATOR.'institute.sqlite', $zip];
    }

    private function assertUsable(string $snapshot): void
    {
        $pdo = new PDO('sqlite:'.$snapshot);
        $integrity = $pdo->query('PRAGMA integrity_check')?->fetchColumn();
        $tables = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('students', 'change_log', 'migrations')")?->fetchColumn();
        $pdo = null;

        if ($integrity !== 'ok' || (int) $tables !== 3) {
            throw new RuntimeException('اللقطةُ ليست ملفَّ معهدٍ سليماً.');
        }
    }

    /**
     * @return ?string أين نُقل الملفُّ الحالي
     */
    private function moveAside(InstituteDatabase $databases, Institute $institute, string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        DB::purge((string) config('database.default'));
        $aside = $path.'.before-restore-'.now()->format('Y-m-d_His');

        foreach (['', '-wal', '-shm'] as $suffix) {
            if (is_file($path.$suffix) && ! rename($path.$suffix, $aside.$suffix)) {
                throw new RuntimeException("تعذّر نقلُ {$path}{$suffix} جانباً — هل الموقعُ في وضع الصيانة؟");
            }
        }

        return $aside;
    }

    private function restoreUploads(ZipArchive $zip): int
    {
        $disk = Storage::disk('public');
        $restored = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if (! str_starts_with($name, 'uploads/') || str_ends_with($name, '/')) {
                continue;
            }

            $relative = substr($name, strlen('uploads/'));

            if (str_contains($relative, '..') || $disk->exists($relative)) {
                continue;
            }

            $disk->put($relative, (string) $zip->getFromIndex($index));
            $restored++;
        }

        $zip->close();

        return $restored;
    }

    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$entry;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }

        @rmdir($directory);
    }
}
