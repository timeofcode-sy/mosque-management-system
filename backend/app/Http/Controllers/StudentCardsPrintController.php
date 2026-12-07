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
 */
class StudentCardsPrintController extends Controller
{
    public function __invoke(Request $request, StudentCardsQuery $cards): View
    {
        $validated = $request->validate([
            'circle' => ['nullable', 'integer'],
            'students' => ['nullable', 'string', 'max:20000'],
        ]);

        $institute = PanelScope::resolve();
        abort_if($institute === null, 404);

        $studentIds = filled($validated['students'] ?? null)
            ? array_values(array_filter(array_map('intval', explode(',', $validated['students']))))
            : null;

        return view('reports.student-cards', [
            'institute' => $institute,
            'theme' => InstituteTheme::for($institute)->toArray(),
            'rows' => $cards->rows($institute, isset($validated['circle']) ? (int) $validated['circle'] : null, $studentIds),
        ]);
    }
}
