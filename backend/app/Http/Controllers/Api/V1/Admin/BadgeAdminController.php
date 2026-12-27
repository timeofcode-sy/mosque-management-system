<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\AwardStudentBadge;
use App\Actions\RevokeStudentBadge;
use App\Actions\SaveBadge;
use App\Actions\SeedDefaultBadges;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\BadgeCabinetResource;
use App\Http\Resources\V1\BadgeResource;
use App\Http\Resources\V1\StudentBadgeResource;
use App\Models\Badge;
use App\Models\Institute;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Queries\HonourWallQuery;
use App\Queries\StudentBadgesQuery;
use App\Support\ApiScope;
use App\Support\BadgeForm;
use App\Support\SyncScope;
use App\Support\TeacherCircles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\UnauthorizedException;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * الشاراتُ في برنامج الإدارة — م.10.1. REST مباشر: الكتالوجُ والمنحُ من المكتب متّصلان بطبعهما،
 * ومنحُ الأستاذ أوف-لاين يمرّ بطابور المزامنة (`badge.award`) لا من هنا.
 */
class BadgeAdminController extends Controller
{
    public function index(Request $request, SeedDefaultBadges $seed): JsonResponse
    {
        $institute = $this->institute($request);
        $seed->ensure($institute);

        $badges = Badge::query()
            ->where('institute_id', $institute->id)
            // كم طالباً نال كلَّ شارة — لا كم مرّةً مُنحت.
            ->withCount(['awards as holders_count' => fn ($query) => $query->select(DB::raw('count(distinct student_id)'))])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => BadgeResource::collection($badges)]);
    }

    public function store(Request $request, SaveBadge $save): JsonResponse
    {
        $validated = $request->validate(BadgeForm::rules($request->input('kind')));

        return response()->json(['data' => new BadgeResource($save->handle($this->institute($request), $validated))], 201);
    }

    public function update(Request $request, string $uuid, SaveBadge $save): JsonResponse
    {
        $badge = $this->badge($request, $uuid);
        $validated = $request->validate(BadgeForm::rules($request->input('kind')));

        return response()->json(['data' => new BadgeResource($save->handle($this->institute($request), $validated, $badge))]);
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->badge($request, $uuid)->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * سجلُّ المنح — الأحدثُ أولاً، ويُصفّى بالشارة.
     */
    public function awards(Request $request): JsonResponse
    {
        $institute = $this->institute($request);
        $own = TeacherCircles::ids($request->user());

        $awards = StudentBadge::query()
            // والأستاذُ يرى منحَ طلاب حلقاته وحدهم، كاللوحة.
            ->whereHas('student', fn ($query) => TeacherCircles::constrain($query->where('institute_id', $institute->id), $own))
            ->when($request->query('badge'), fn ($query, $uuid) => $query->whereHas('badge', fn ($badge) => $badge->where('uuid', $uuid)))
            ->with(['badge', 'student:id,uuid,first_name,father_name,family_name', 'awardedBy:id,first_name,last_name'])
            ->orderByDesc('awarded_on')
            ->orderByDesc('id')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 50))));

        return StudentBadgeResource::collection($awards)->response();
    }

    public function honourWall(Request $request, HonourWallQuery $wall): JsonResponse
    {
        return response()->json(['data' => $wall->build($this->institute($request))]);
    }

    public function studentBadges(Request $request, string $uuid, StudentBadgesQuery $query): JsonResponse
    {
        $student = $this->student($request, $uuid);
        TeacherCircles::ensureStudent($student);

        return response()->json(['data' => new BadgeCabinetResource($query->for($student))]);
    }

    public function award(Request $request, string $uuid, AwardStudentBadge $award): JsonResponse
    {
        $validated = $request->validate([
            'badge_uuid' => ['required', 'uuid'],
            'uuid' => ['nullable', 'uuid'],
            'note' => ['nullable', 'string', 'max:500'],
            'awarded_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $institute = $this->institute($request);
        // خارجَ try: «لا وجود له» 404 لا خطأَ تحقّق (ModelNotFoundException من نسل RuntimeException).
        $student = $this->student($request, $uuid);
        $badge = Badge::where('uuid', $validated['badge_uuid'])->where('institute_id', $institute->id)->firstOrFail();

        try {
            $granted = $award->handle($student, $badge, $request->user(), $validated);
        } catch (UnauthorizedException $exception) {
            abort(403, $exception->getMessage());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['badge_uuid' => $exception->getMessage()]);
        }

        return response()->json(['data' => new StudentBadgeResource($granted->load('badge'))], 201);
    }

    public function revoke(Request $request, string $uuid, RevokeStudentBadge $revoke): JsonResponse
    {
        $award = StudentBadge::where('uuid', $uuid)->firstOrFail();

        if (SyncScope::via(Student::class, $award->student_id) !== $this->institute($request)->id) {
            abort(404);
        }

        try {
            $revoke->handle($award, $request->user());
        } catch (UnauthorizedException $exception) {
            abort(403, $exception->getMessage());
        }

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function badge(Request $request, string $uuid): Badge
    {
        return Badge::where('uuid', $uuid)->where('institute_id', $this->institute($request)->id)->firstOrFail();
    }

    private function student(Request $request, string $uuid): Student
    {
        return Student::where('uuid', $uuid)->where('institute_id', $this->institute($request)->id)->firstOrFail();
    }

    private function institute(Request $request): Institute
    {
        return ApiScope::for($request->user())->institute();
    }
}
