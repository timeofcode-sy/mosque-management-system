<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseCircle;
use App\Models\Shift;
use App\Queries\DashboardOverviewQuery;
use App\Queries\ReportQuery;
use App\Queries\StatsQuery;
use App\Support\ApiScope;
use App\Support\DateRange;
use App\Support\TeacherCircles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * 🔄 1.1.0 — التقاريرُ والإحصائياتُ من الخادم لبرنامج الإدارة، بمحرّكَي اللوحة نفسَيهما (`ReportQuery`
 * و`StatsQuery`): كان البرنامجُ يحسبها من مخزن جهازه فيختلف رقمُه عن رقم اللوحة. خلف `reports.view`.
 */
class ReportController extends Controller
{
    /**
     * التقريرُ المخصّص بصفوفه كلّها — `ReportQuery::run`.
     */
    public function report(Request $request, ReportQuery $reports): JsonResponse
    {
        $validated = $request->validate([
            'entity' => ['sometimes', Rule::in(array_keys(ReportQuery::entities()))],
            'type' => ['sometimes', Rule::in(array_keys(ReportQuery::types()))],
            'sort' => ['sometimes', Rule::in(array_keys(ReportQuery::sorts()))],
            'group' => ['sometimes', Rule::in(array_keys(ReportQuery::groupings()))],
            'shift_uuid' => ['sometimes', 'nullable', 'string'],
            'course_circle_uuid' => ['sometimes', 'nullable', 'string'],
            ...$this->rangeRules(),
        ]);

        $course = ApiScope::for($request->user())->institute()->currentCourse();
        $range = $this->range($validated, $course);

        $criteria = [
            ...$validated,
            'only' => TeacherCircles::ids($request->user()),
            'shift_id' => isset($validated['shift_uuid']) && $course !== null
                ? Shift::query()->where('course_id', $course->id)->where('uuid', $validated['shift_uuid'])->value('id') ?? 0
                : null,
            'course_circle_id' => isset($validated['course_circle_uuid']) && $course !== null
                ? CourseCircle::query()->where('course_id', $course->id)->where('uuid', $validated['course_circle_uuid'])->value('id') ?? 0
                : null,
        ];

        return response()->json(['data' => [
            ...$reports->run($course, $range, $criteria),
            'course' => $course?->name,
        ]]);
    }

    /**
     * شاشةُ الإحصائيات: الترتيبُ كاملاً بالترتيب المطلوب، وتوزيعُ حالات التفقّد، ومنحنى الحضور في المدى.
     */
    public function stats(Request $request, StatsQuery $stats, DashboardOverviewQuery $overview): JsonResponse
    {
        $validated = $request->validate([
            'entity' => ['sometimes', Rule::in(array_keys(StatsQuery::entities()))],
            'metric' => ['sometimes', Rule::in(array_keys(StatsQuery::metrics()))],
            'sort' => ['sometimes', Rule::in(['asc', 'desc'])],
            ...$this->rangeRules(),
        ]);

        $course = ApiScope::for($request->user())->institute()->currentCourse();
        $range = $this->range($validated, $course);
        $metric = $validated['metric'] ?? StatsQuery::METRIC_ATTENDANCE;

        $only = TeacherCircles::ids($request->user());
        $rows = $stats->leaderboard($validated['entity'] ?? StatsQuery::ENTITY_CIRCLES, $metric, $range, $course, $only);

        if (($validated['sort'] ?? 'desc') === 'asc') {
            $rows = $rows->reverse()->values();
        }

        $days = max(1, (int) Carbon::parse($range->from)->diffInDays($range->to) + 1);

        return response()->json(['data' => [
            'from' => $range->from,
            'to' => $range->to,
            'unit' => trim(StatsQuery::unit($metric)),
            'rows' => $rows->map(fn (array $row) => ['name' => $row['name'], 'value' => $row['value']])->all(),
            'breakdown' => $overview->statusBreakdown($course, $days, $only),
            'trend' => $overview->trend($course, min(60, $days), $only)->values()->all(),
        ]]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rangeRules(): array
    {
        return [
            'range' => ['sometimes', Rule::in(array_keys(DateRange::options()))],
            'from' => ['nullable', 'date', 'required_if:range,custom'],
            'to' => ['nullable', 'date', 'required_if:range,custom', 'after_or_equal:from'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function range(array $validated, $course): DateRange
    {
        return DateRange::make($validated['range'] ?? DateRange::WEEK, $course, $validated['from'] ?? null, $validated['to'] ?? null);
    }
}
