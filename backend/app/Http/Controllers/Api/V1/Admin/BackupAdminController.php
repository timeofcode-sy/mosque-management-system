<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\CreateBackup;
use App\Http\Controllers\Controller;
use App\Support\BackupArchives;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * «النسخ الاحتياطية» في برنامج الإدارة — تصديرُ قاعدة الخادم كاملةً، للمبرمج وحده (`system.debug`).
 *
 * الكتابةُ والتنزيلُ طلبان لا طلبٌ واحد: `POST` يكتب الأرشيفَ ويعيد اسمَه، ثم يُنزَّل بـ`GET`
 * كأيّ أرشيفٍ في القائمة — فلا يُحمل ملفٌّ كبير في ردٍّ قد ينقطع قبل أن يُعرف اسمُه.
 */
class BackupAdminController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => BackupArchives::make()->all()->map(self::payload(...))->all(),
            'driver' => (string) config('database.connections.'.config('database.default').'.driver'),
        ]);
    }

    public function store(CreateBackup $backup): JsonResponse
    {
        // تفريغُ قاعدةٍ كبيرة يتجاوز مهلةَ الطلب المعتادة.
        set_time_limit(0);

        $archives = BackupArchives::make();

        try {
            $path = $backup->handle($archives->directory());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => 'تعذّر تصدير النسخة: '.$exception->getMessage()], 500);
        }

        return response()->json(['data' => self::payload($archives->describe($path))], 201);
    }

    public function download(string $name): BinaryFileResponse
    {
        $path = BackupArchives::make()->path($name);

        abort_if($path === null, 404);

        return response()->download($path, $name, ['Content-Type' => 'application/zip']);
    }

    /**
     * @param  array{name: string, bytes: int, created_at: CarbonInterface}  $archive
     * @return array{name: string, bytes: int, created_at: string}
     */
    private static function payload(array $archive): array
    {
        return [
            'name' => $archive['name'],
            'bytes' => $archive['bytes'],
            'created_at' => $archive['created_at']->toIso8601String(),
        ];
    }
}
