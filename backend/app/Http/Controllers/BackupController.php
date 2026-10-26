<?php

namespace App\Http\Controllers;

use App\Actions\CreateBackup;
use Illuminate\Http\RedirectResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * تصديرُ قاعدة البيانات كاملةً من شاشة «النسخ الاحتياطية» — أداة مبرمج (system.debug).
 *
 * «صدِّر نسخةً الآن» يكتب أرشيفاً جديداً في مجلَّد النسخ نفسِه ويسلّمه للمتصفّح، فيبقى بين النسخ
 * الليلية يُنزَّل ثانيةً ويُقلَّم معها.
 */
class BackupController extends Controller
{
    public function store(CreateBackup $backup): BinaryFileResponse|RedirectResponse
    {
        // تفريغُ قاعدةٍ كبيرة يتجاوز مهلةَ طلب الويب المعتادة.
        set_time_limit(0);

        try {
            $archivePath = $backup->handle(config('backup.path'));
        } catch (RuntimeException $exception) {
            return to_route('system.backups')->with('backup-error', $exception->getMessage());
        }

        return response()->download($archivePath, basename($archivePath));
    }

    public function download(string $name): BinaryFileResponse
    {
        abort_unless(preg_match(CreateBackup::PATTERN, $name) === 1, 404);

        $path = rtrim(config('backup.path'), '/\\').DIRECTORY_SEPARATOR.$name;

        abort_unless(is_file($path), 404);

        return response()->download($path, $name);
    }
}
