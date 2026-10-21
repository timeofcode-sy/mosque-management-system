<?php

namespace App\Http\Controllers;

use App\Support\ChangeLogArchive;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * تنزيلُ أرشيف يومٍ من سجلّ التغييرات — ملفُّ JSON Lines مضغوط، قيدٌ في كل سطر.
 */
class ChangeLogArchiveController extends Controller
{
    public function download(string $date): BinaryFileResponse
    {
        $archive = ChangeLogArchive::make();

        abort_unless($archive->has($date), 404);

        return response()->download($archive->path($date), "change-log-{$date}.jsonl.gz");
    }
}
