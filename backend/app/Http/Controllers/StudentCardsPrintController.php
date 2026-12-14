<?php

namespace App\Http\Controllers;

use App\Queries\StudentCardsQuery;
use App\Support\InstituteTheme;
use App\Support\PanelScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ✅ م.12.2 — صفحةُ طباعة بطاقات الطلاب على وجهين: عشرُ بطاقاتٍ بمقاس بطاقة الهوية (85.6×54 ملم) في كل صفحة A4،
 * وجهُها ببيانات الطالب وظهرُها برمز QR، والظهرُ معكوس الأعمدة ليطابق القلبَ على الحافة الطويلة.
 *
 * وتُطبع على دفعاتٍ من {@see self::PER_BATCH} طالباً (خمسُ أوراقٍ بوجهين): مئاتُ البطاقات في صفحةٍ واحدة
 * تُنهك المتصفحَ عند الطباعة، فيفتح المستخدمُ الدفعةَ تلو الدفعة بترتيبٍ ثابت (الحلقة ثم الاسم).
 */
class StudentCardsPrintController extends Controller
{
    /** عددُ الطلاب في الدفعة: 50 = خمسُ أوراق A4 وجهاً وظهراً. */
    public const PER_BATCH = 50;

    public function __invoke(Request $request, StudentCardsQuery $cards): View
    {
        $validated = $request->validate([
            'circle' => ['nullable', 'integer'],
            'students' => ['nullable', 'string', 'max:20000'],
            'batch' => ['nullable', 'integer', 'min:1'],
        ]);

        $institute = PanelScope::resolve();
        abort_if($institute === null, 404);

        $studentIds = filled($validated['students'] ?? null)
            ? array_values(array_filter(array_map('intval', explode(',', $validated['students']))))
            : null;

        $all = $cards->rows($institute, isset($validated['circle']) ? (int) $validated['circle'] : null, $studentIds);

        $batches = max(1, (int) ceil($all->count() / self::PER_BATCH));
        $batch = min(max((int) ($validated['batch'] ?? 1), 1), $batches);

        return view('reports.student-cards', [
            'institute' => $institute,
            'theme' => InstituteTheme::for($institute)->toArray(),
            'rows' => $all->slice(($batch - 1) * self::PER_BATCH, self::PER_BATCH)->values(),
            'total' => $all->count(),
            'batch' => $batch,
            'batches' => $batches,
            'prevUrl' => $batch > 1 ? $request->fullUrlWithQuery(['batch' => $batch - 1]) : null,
            'nextUrl' => $batch < $batches ? $request->fullUrlWithQuery(['batch' => $batch + 1]) : null,
        ]);
    }
}
