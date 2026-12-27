<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Teacher;
use App\Queries\InstituteAdminQuery;
use App\Queries\TeacherAttendanceQuery;
use App\Support\ApiScope;
use App\Support\DateRange;
use App\Support\PanelScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * شاشتا المتابعة اللتان كانتا في اللوحة وحدها: مقارنةُ المعاهد، وتفقّدُ الأساتذة — بالاستعلامات نفسِها.
 */
class OversightController extends Controller
{
    /**
     * معاهدُ صاحب الطلب وحدها: كلُّها لحامل الدور العابر، والمسندةُ إليه لمشرف المعاهد.
     */
    public function institutes(Request $request, InstituteAdminQuery $query): JsonResponse
    {
        $user = $request->user();
        $range = $this->range($request);

        $overview = $query->overview($range, $user->hasGlobalRole() ? null : PanelScope::institutesFor($user)->modelKeys());

        return response()->json([
            'data' => collect($overview['rows'])->map(fn (array $row): array => [
                ...collect($row)->except('institute')->all(),
                'uuid' => $row['institute']->uuid,
                'name' => $row['institute']->name,
                'is_active' => (bool) $row['institute']->is_active,
            ])->values()->all(),
            'totals' => $overview['totals'],
            'range' => ['from' => $range->from, 'to' => $range->to],
        ]);
    }

    public function teachers(Request $request, TeacherAttendanceQuery $query): JsonResponse
    {
        $course = ApiScope::for($request->user())->institute()->currentCourse();
        $range = $this->range($request, $course);

        return response()->json([
            'data' => $query->summary($course, $range->from, $range->to)->map(fn (array $row): array => [
                ...collect($row)->except('teacher')->all(),
                'uuid' => $row['teacher']->uuid,
                'name' => $row['teacher']->display_name,
            ])->all(),
            'range' => ['from' => $range->from, 'to' => $range->to],
        ]);
    }

    public function teacherLog(Request $request, string $uuid, TeacherAttendanceQuery $query): JsonResponse
    {
        $institute = ApiScope::for($request->user())->institute();
        $teacher = Teacher::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();
        $course = $institute->currentCourse();
        $range = $this->range($request, $course);

        return response()->json([
            'data' => $query->log($teacher, $course, $range->from, $range->to)->map(fn (array $row): array => [
                ...$row,
                'status' => $row['status']?->value,
                'status_label' => $row['status']?->label() ?? 'بلا تسجيل',
            ])->all(),
        ]);
    }

    private function range(Request $request, mixed $course = null): DateRange
    {
        $validated = $request->validate([
            'range' => ['nullable', Rule::in([DateRange::WEEK, DateRange::MONTH, DateRange::COURSE])],
        ]);

        return DateRange::make($validated['range'] ?? DateRange::MONTH, $course);
    }
}
