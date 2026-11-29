<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\LessonCategory;
use App\Models\LessonSession;
use App\Queries\LessonAudienceQuery;
use App\Queries\LessonReportQuery;
use App\Support\PanelScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ✅ م.12.2 — صفحاتُ طباعة الدروس الجماعية: كشفُ موعدٍ واحد بأسماء جمهوره وحالاتهم وتواقيعه، وتقريرُ حضورٍ لدرسٍ أو
 * تصنيفٍ في مدّة. على الورق الرسمي (report-sheet) كبقية التقارير.
 */
class LessonPrintController extends Controller
{
    public function session(LessonSession $session, LessonAudienceQuery $audience): View
    {
        $institute = PanelScope::resolve();
        abort_if($institute === null || $session->lesson?->institute_id !== $institute->id, 404);

        $date = $session->session_date->toDateString();
        $statuses = $session->attendances()->with('student')->get()->keyBy('student_id');
        $rows = $audience->on($session->lesson, $date)->map(fn (array $row): array => [...$row, 'guest' => false]);

        foreach ($statuses as $studentId => $attendance) {
            if (! $rows->has($studentId) && $attendance->student !== null) {
                $rows->put($studentId, ['student_id' => $studentId, 'name' => $attendance->student->full_name, 'circle' => 'ضيوف', 'guest' => true]);
            }
        }

        return view('reports.lesson-session', [
            'institute' => $institute,
            'session' => $session,
            'lesson' => $session->lesson,
            'rows' => $rows->sortBy(fn (array $row) => ($row['circle'] ?? '').'|'.$row['name'])->values(),
            'statuses' => $statuses,
        ]);
    }

    public function summary(Request $request, LessonReportQuery $report): View
    {
        $institute = PanelScope::resolve();
        abort_if($institute === null, 404);

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'lesson' => ['nullable', 'integer'],
            'category' => ['nullable', 'integer'],
        ]);

        $from = $validated['from'] ?? Carbon::today()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? Carbon::today()->toDateString();
        $lesson = isset($validated['lesson']) ? Lesson::query()->where('institute_id', $institute->id)->findOrFail($validated['lesson']) : null;
        $category = isset($validated['category']) ? LessonCategory::query()->where('institute_id', $institute->id)->findOrFail($validated['category']) : null;

        return view('reports.lesson-summary', [
            'institute' => $institute,
            'from' => $from,
            'to' => $to,
            'scope' => $lesson?->title ?? ($category !== null ? 'تصنيف «'.$category->name.'»' : 'كل الدروس'),
            'report' => $report->build($institute, $from, $to, $lesson?->id, $category?->id),
        ]);
    }
}
