<?php

namespace App\Http\Controllers;

use App\Models\Institute;
use App\Queries\InstituteWorkbookQuery;
use App\Support\InstituteWorkbookLayout;
use App\Support\PanelScope;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * مصنّفُ المعهد من اللوحة: تصديرُ معهدٍ قائم، ونموذجٌ فارغ يُرسل إلى المعاهد لتملأه — نظيرا
 * `php artisan institute:export` و`institute:template`.
 *
 * كلاهما بترتيب الحلقات (InstituteWorkbookLayout): المعهدُ ودواماته، والأساتذة، وورقةٌ لكل حلقةٍ بطلابها — وهو
 * نفسُه ما يقرؤه الاستيراد. ويزيد التصديرُ ورقتي «أولياء الأمور» و«الحسابات» (أسماءُ الدخول وحالُ الكلمة، لا
 * الكلماتُ نفسُها).
 *
 * ✅ م.11.8b — ومنذ التسجيل الذاتي يصل إليهما المديرُ لمعهده: النموذجُ بـ`institute.import`، وتصديرُ معهده العامل
 * بـ`institute.export` (exportCurrent)، والرفعُ في صفحة «الاستيراد والتصدير».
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

    /**
     * ✅ م.11.8b — المديرُ يصدّر معهدَه العامل وحده (`institute.export`).
     */
    public function exportCurrent(InstituteWorkbookQuery $query): BinaryFileResponse
    {
        $institute = PanelScope::resolve();

        abort_if($institute === null, 404);

        return $this->export($institute, $query);
    }

    public function template(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'template-').'.xlsx';

        InstituteWorkbookLayout::write($path, InstituteWorkbookLayout::template(), pad: 40);

        return response()->download($path, 'نموذج-بيانات-المعهد.xlsx')->deleteFileAfterSend();
    }
}
