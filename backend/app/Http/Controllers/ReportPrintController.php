<?php

namespace App\Http\Controllers;

use App\Actions\BuildCircleDailyReport;
use App\Actions\BuildCirclePointsReport;
use App\Actions\BuildStudentProgressMap;
use App\Models\CourseCircle;
use App\Models\Shift;
use App\Models\Student;
use App\Queries\CircleRankingQuery;
use App\Queries\HonourWallQuery;
use App\Queries\ReportQuery;
use App\Queries\StudentProfileQuery;
use App\Support\DateRange;
use App\Support\PanelScope;
use App\Support\TeacherCircles;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * صفحات التقارير المهيّأة للطباعة.
 *
 * هذه استجابات HTTP عادية لا مكوّنات Livewire — لا حالة ولا تفاعل، فقط صفحة تُطبع
 * أو تُحوَّل PDF.
 *
 * 🔴 وكلُّ سجلٍّ فيها من المعهد العامل وحده (PanelScope::ensureOwns): صلاحيةُ reports.view
 * على الطريق لا تقول إن الحلقةَ في الرابط من معهد صاحبها، وتغييرُ الرقم كان يفتح تقاريرَ معهدٍ آخر.
 */
class ReportPrintController extends Controller
{
    public function circleDaily(Request $request, CourseCircle $courseCircle, BuildCircleDailyReport $report): View
    {
        PanelScope::ensureOwns($courseCircle);
        TeacherCircles::ensureCircle($courseCircle);

        $date = $this->date($request);

        return view('reports.circle-daily', [
            'date' => $date,
            ...$report->handle($courseCircle, $date),
        ]);
    }

    public function circlePoints(Request $request, CourseCircle $courseCircle, BuildCirclePointsReport $report): View
    {
        PanelScope::ensureOwns($courseCircle);
        TeacherCircles::ensureCircle($courseCircle);

        $range = DateRange::make(
            $request->string('range')->toString() ?: DateRange::WEEK,
            $courseCircle->course,
            $request->string('from')->toString() ?: null,
            $request->string('to')->toString() ?: null,
        );

        return view('reports.circle-points', $report->handle($courseCircle, $range));
    }

    /**
     * م.10.3 — جدارُ الشرف للطباعة: أصحابُ أوسمة آخر أسبوعٍ أُغلق، مجمَّعين بالحلقة، ليعلَّق في المعهد.
     */
    public function honourWall(HonourWallQuery $wall): View
    {
        $institute = PanelScope::resolve();
        abort_if($institute === null, 404);

        return view('reports.honour-wall', ['institute' => $institute, 'wall' => $wall->build($institute)]);
    }

    /**
     * 🔄 1.1.0 — طباعةُ التقرير المخصّص بمعايير صفحته (`pages::reports.custom`)، للمعهد العامل ودورته الجارية.
     */
    public function custom(Request $request, ReportQuery $reports): View
    {
        $institute = PanelScope::resolve();
        abort_if($institute === null, 404);

        $course = $institute->currentCourse();
        $range = DateRange::make(
            $request->string('range')->toString() ?: DateRange::WEEK,
            $course,
            $request->string('from')->toString() ?: null,
            $request->string('to')->toString() ?: null,
        );

        // الدوامُ والحلقةُ من دورة المعهد العامل وحدها: معرّفٌ من معهدٍ آخر لا يطابق شيئاً.
        $shift = $course?->shifts()->whereKey($request->integer('shift') ?: 0)->first();
        $courseCircle = $course?->courseCircles()->with('circle')->whereKey($request->integer('circle') ?: 0)->first();

        $report = $reports->run($course, $range, [
            'entity' => $request->string('entity')->toString(),
            'type' => $request->string('type')->toString(),
            'sort' => $request->string('sort')->toString(),
            'group' => $request->string('group')->toString(),
            'shift_id' => $request->filled('shift') ? ($shift?->id ?? 0) : null,
            'only' => TeacherCircles::ids(),
            'course_circle_id' => $request->filled('circle') ? ($courseCircle?->id ?? 0) : null,
        ]);

        return view('reports.custom', [
            'report' => $report,
            'range' => $range,
            'institute' => $institute,
            'course' => $course,
            'shiftName' => $shift?->name,
            'circleName' => $courseCircle?->circle->name,
        ]);
    }

    public function shiftRanking(Request $request, Shift $shift, CircleRankingQuery $ranking): View
    {
        PanelScope::ensureOwns($shift);

        $date = $this->date($request);
        $mode = $request->string('mode')->toString() === 'cumulative' ? 'cumulative' : 'daily';

        return view('reports.shift-ranking', [
            'shift' => $shift->load('course.institute', 'days'),
            'date' => $date,
            'mode' => $mode,
            'rows' => $mode === 'cumulative'
                ? $ranking->cumulative($shift, $date, TeacherCircles::ids())
                : $ranking->daily($shift, $date, TeacherCircles::ids()),
        ]);
    }

    public function student(Student $student, StudentProfileQuery $profile, BuildStudentProgressMap $progress): View
    {
        PanelScope::ensureOwns($student);
        TeacherCircles::ensureStudent($student);

        return view('reports.student', [
            'student' => $student->load('institute', 'guardians'),
            'summary' => $profile->attendanceSummary($student),
            'enrollments' => $profile->enrollments($student),
            'progressByCurriculum' => $profile->progressByCurriculum($student),
            'map' => $progress->handle($student),
        ]);
    }

    private function date(Request $request): string
    {
        $date = $request->string('date')->toString();

        return $date !== '' ? Carbon::parse($date)->toDateString() : Carbon::today()->toDateString();
    }
}
