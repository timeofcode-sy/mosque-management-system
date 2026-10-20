<?php

namespace App\Http\Controllers;

use App\Models\Institute;
use App\Queries\InstituteWorkbookQuery;
use App\Support\InstituteWorkbookLayout;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * مصنّفُ المعهد من اللوحة: تصديرُ معهدٍ قائم، ونموذجٌ فارغ يُرسل إلى المعاهد لتملأه — نظيرا
 * `php artisan institute:export` و`institute:template`.
 *
 * كلاهما بترتيب الحلقات (InstituteWorkbookLayout): المعهدُ ودواماته، والأساتذة، وورقةٌ لكل حلقةٍ بطلابها — وهو
 * نفسُه ما يقرؤه الاستيراد. ويزيد التصديرُ ورقتي «أولياء الأمور» و«الحسابات» (أسماءُ الدخول وحالُ الكلمة، لا
 * الكلماتُ نفسُها).
 */
class InstituteWorkbookController extends Controller
{
    public function export(Institute $institute, InstituteWorkbookQuery $query): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'institute-').'.xlsx';

        InstituteWorkbookLayout::write($path, InstituteWorkbookLayout::perCircle($query->sheets($institute)));

        $name = Str::slug($institute->short_name ?: $institute->name, language: 'ar') ?: 'institute';

        return response()
            ->download($path, "{$name}-".now()->format('Y-m-d').'.xlsx')
            ->deleteFileAfterSend();
    }

    public function template(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'template-').'.xlsx';

        InstituteWorkbookLayout::write($path, InstituteWorkbookLayout::template(), pad: 40);

        return response()->download($path, 'نموذج-بيانات-المعهد.xlsx')->deleteFileAfterSend();
    }
}
