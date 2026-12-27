<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\ActivateCourse;
use App\Actions\AssignCircleTeacher;
use App\Actions\CloneCourseCircles;
use App\Actions\DeleteCircle;
use App\Actions\EndEnrollment;
use App\Actions\RunCircleInCourse;
use App\Actions\SaveCircleWithRun;
use App\Actions\SaveCourse;
use App\Actions\SaveShift;
use App\Actions\SyncCustomFieldValues;
use App\Actions\UpdateCourseCircle;
use App\Enums\CourseStatus;
use App\Enums\TeacherRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CourseCircleResource;
use App\Models\Circle;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\CourseCircleTeacher;
use App\Models\Institute;
use App\Models\Shift;
use App\Models\Student;
use App\Models\Teacher;
use App\Support\ApiScope;
use App\Support\ShiftForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * الدوراتُ والدواماتُ والحلقات — الكتابةُ وحدَها، ✅ م.6.2.
 *
 * **القرار المطلوب في [PHASE-6-STAGES.MD §3.2] البند 3 مَحسوم هنا: REST لا طابور.**
 * ثلاثةُ أسباب، كلُّها من قاعدة §3.1:
 *
 * 1. **الكتابةُ نادرةٌ ومتّصلةٌ بطبعها** — تُهيَّأ الدورةُ وأوقاتُ دوامها مرّةً في الفصل
 *    من مكتبٍ لا من مسجدٍ بلا شبكة، بخلاف التفقّد الذي يُكتب كل يوم أوف-لاين.
 * 2. **هي بنيةٌ يُبنى عليها لا حدثٌ يُسجَّل.** الجلسةُ والتسجيلُ والتفقّد تُعلَّق كلُّها
 *    على `course_circles`؛ ولو صُفَّت أوف-لاين لَصفَّ الجهازُ فوقها عشراتِ العمليات
 *    ثم رُفض أصلُها فسقط ما فوقه — وهو بالضبط ما تعالجه عزلةُ العملية المرفوضة، لا
 *    ما ينبغي أن يُستدعى عمداً.
 * 3. **الأثرُ يعود في `sync/pull` على أي حال** — الجداول الثلاثة تُزامَن، فما يُكتب
 *    هنا يصل مخزنَ الجهاز في دورته التالية بلا نقطةِ قراءةٍ ثانية.
 *
 * ولذلك لا `GET` في هذا المتحكّم: الديسكتوب يقرأ الكتالوج من drift لا من الشبكة
 * ([APPS-FEATURES.md §4.3] — «لا يصير مصدرَ الحقيقة»).
 */
class CatalogController extends Controller
{
    public function storeCourse(Request $request, SaveCourse $saveCourse): JsonResponse
    {
        $institute = $this->institute($request);

        $course = $saveCourse->handle($institute, $this->courseAttributes($request));

        return response()->json(['data' => self::coursePayload($course)], 201);
    }

    public function updateCourse(Request $request, string $uuid, SaveCourse $saveCourse): JsonResponse
    {
        $institute = $this->institute($request);
        $course = $this->course($uuid, $institute);

        $course = $saveCourse->handle($institute, $this->courseAttributes($request), $course);

        return response()->json(['data' => self::coursePayload($course)]);
    }

    /**
     * «اجعلها الدورة الجارية» — فعلٌ مستقلّ لأنه يمسّ كلَّ شاشةٍ تشغيلية في المعهد،
     * ولأنه يُنزل الجاريةَ السابقة (ActivateCourse).
     */
    public function activateCourse(Request $request, string $uuid, ActivateCourse $activateCourse): JsonResponse
    {
        $course = $this->course($uuid, $this->institute($request));

        $activateCourse->handle($course);

        return response()->json(['data' => self::coursePayload($course->refresh())]);
    }

    public function storeShift(Request $request, SaveShift $saveShift): JsonResponse
    {
        [$attributes, $weekdays, $course] = $this->shiftInput($request);

        return response()->json(['data' => self::shiftPayload($saveShift->handle($course, $attributes, $weekdays))], 201);
    }

    public function updateShift(Request $request, string $uuid, SaveShift $saveShift): JsonResponse
    {
        $institute = $this->institute($request);

        $shift = Shift::query()
            ->where('uuid', $uuid)
            ->whereHas('course', fn ($query) => $query->where('institute_id', $institute->id))
            ->firstOrFail();

        [$attributes, $weekdays, $course] = $this->shiftInput($request, $shift->course);

        return response()->json(['data' => self::shiftPayload($saveShift->handle($course, $attributes, $weekdays, $shift))]);
    }

    /**
     * دوامٌ تعمل فيه حلقاتٌ لا يُحذف — كاللوحة.
     */
    public function destroyShift(Request $request, string $uuid): JsonResponse
    {
        $shift = Shift::query()
            ->where('uuid', $uuid)
            ->whereHas('course', fn ($query) => $query->where('institute_id', $this->institute($request)->id))
            ->firstOrFail();

        if ($shift->courseCircles()->exists()) {
            return response()->json(['message' => 'لا يمكن حذف دوام تعمل فيه حلقات.'], 422);
        }

        $shift->delete();

        return response()->json(status: 204);
    }

    /**
     * نسخُ دواماتِ دورةٍ سابقة وحلقاتِها وأساتذتها إلى هذه الدورة — بلا تسجيلاتٍ ولا تفقّد.
     */
    public function cloneCourse(Request $request, string $uuid, CloneCourseCircles $clone): JsonResponse
    {
        $institute = $this->institute($request);
        $validated = $request->validate(['source_uuid' => ['required', 'uuid', Rule::notIn([$uuid])]], attributes: ['source_uuid' => 'الدورة المصدر']);

        $result = $clone->handle($this->course($validated['source_uuid'], $institute), $this->course($uuid, $institute));

        return response()->json(['data' => $result]);
    }

    /**
     * حذفُ طالب: يخرج من حلقته أولاً ثم يُحذف، كزرّ اللوحة.
     */
    public function destroyStudent(Request $request, string $uuid, EndEnrollment $endEnrollment): JsonResponse
    {
        $student = Student::query()->where('uuid', $uuid)->where('institute_id', $this->institute($request)->id)->firstOrFail();

        DB::transaction(function () use ($student, $endEnrollment): void {
            $endEnrollment->allOf($student->id);
            $student->delete();
        });

        return response()->json(status: 204);
    }

    /**
     * 🔄 1.1.0: والتشغيلُ في الدورة الجارية معها اختيارياً (`shift_uuid` · `room` · `capacity`) — النموذجُ الواحد
     * في التطبيق واللوحة (SaveCircleWithRun). والقديمُ بلا هذه الحقول يحفظ الهويّةَ وحدها كما كان.
     */
    public function storeCircle(Request $request, SaveCircleWithRun $save): JsonResponse
    {
        return $this->saveCircleWithRun($request, $save, null, 201);
    }

    public function updateCircle(Request $request, string $uuid, SaveCircleWithRun $save): JsonResponse
    {
        $circle = Circle::query()->where('uuid', $uuid)->where('institute_id', $this->institute($request)->id)->firstOrFail();

        return $this->saveCircleWithRun($request, $save, $circle, 200);
    }

    private function saveCircleWithRun(Request $request, SaveCircleWithRun $save, ?Circle $circle, int $status): JsonResponse
    {
        $institute = $this->institute($request);
        $identity = $this->circleAttributes($request);

        $validated = $request->validate([
            'course_uuid' => ['nullable', 'uuid'],
            'shift_uuid' => ['nullable', 'uuid'],
            'room' => ['nullable', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            // 🔄 1.1.0 — واصفاتُ الحلقة المخصّصة، مفتاحُها uuid الواصفة.
            'custom_fields' => ['sometimes', 'array'],
        ]);

        $course = filled($validated['shift_uuid'] ?? null) || filled($validated['course_uuid'] ?? null)
            ? $this->courseOrCurrent($validated['course_uuid'] ?? null, $institute)
            : Course::query()->where('institute_id', $institute->id)->where('is_current', true)->first();

        $run = ! filled($validated['shift_uuid'] ?? null) ? null : [
            'shift' => Shift::query()->where('uuid', $validated['shift_uuid'])->where('course_id', $course->id)->firstOrFail(),
            'room' => $validated['room'] ?? null,
            'capacity' => isset($validated['capacity']) ? (int) $validated['capacity'] : null,
        ];

        try {
            $saved = $save->handle($institute, $identity, $course, $run, $circle, (array) ($validated['custom_fields'] ?? []));
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $courseCircle = $saved['run']?->loadMissing('circle', 'shift')->loadCount('activeEnrollments');

        return response()->json([
            'data' => [
                ...self::circlePayload($saved['circle']),
                'run' => $courseCircle === null ? null : new CourseCircleResource($courseCircle),
                'capacity_notice' => $courseCircle?->capacityNotice(),
            ],
        ], $status);
    }

    /**
     * حذفُ الحلقة — وحلقةٌ فيها طلابٌ مسجَّلون تُرفض برسالتها (DeleteCircle).
     */
    public function destroyCircle(Request $request, string $uuid, DeleteCircle $deleteCircle): JsonResponse
    {
        $circle = Circle::query()->where('uuid', $uuid)->where('institute_id', $this->institute($request)->id)->firstOrFail();

        try {
            $deleteCircle->handle($circle);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['deleted' => true]);
    }

    /**
     * تشغيلُ الحلقة في دورةٍ ودوام — الصفُّ الذي تُعلَّق عليه الجلساتُ والتسجيلات.
     */
    public function runCircle(Request $request, string $uuid, RunCircleInCourse $runCircle): JsonResponse
    {
        $institute = $this->institute($request);

        $validated = $request->validate([
            'course_uuid' => ['nullable', 'uuid'],
            'shift_uuid' => ['required', 'uuid'],
            'room' => ['nullable', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $circle = Circle::query()->where('uuid', $uuid)->where('institute_id', $institute->id)->firstOrFail();
        $course = $this->courseOrCurrent($validated['course_uuid'] ?? null, $institute);

        $shift = Shift::query()
            ->where('uuid', $validated['shift_uuid'])
            ->where('course_id', $course->id)
            ->firstOrFail();

        try {
            $courseCircle = $runCircle->handle(
                $course,
                $circle,
                $shift,
                $validated['room'] ?? null,
                isset($validated['capacity']) ? (int) $validated['capacity'] : null,
            );
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $courseCircle->loadMissing('circle', 'shift')->loadCount('activeEnrollments');

        return response()->json(['data' => new CourseCircleResource($courseCircle)], 201);
    }

    /**
     * تعديلُ تشغيل الحلقة في دورتها (الدوام · القاعة · الطاقة) — الحلقةُ تعمل مرّةً في الدورة،
     * فالصفُّ يُعرف بالحلقة والدورة معاً.
     */
    /**
     * 🔄 1.1.0 — إسنادُ أستاذٍ إلى الحلقة العاملة (`{uuid}` تشغيلُها `course_circles`) أو تغييرُ دوره فيها.
     */
    public function assignTeacher(Request $request, string $uuid, AssignCircleTeacher $assign): JsonResponse
    {
        $institute = $this->institute($request);
        $validated = $request->validate([
            'teacher_uuid' => ['required', 'uuid'],
            'role' => ['required', Rule::enum(TeacherRole::class)],
        ]);

        $courseCircle = $this->courseCircleOf($institute, $uuid);
        $teacher = Teacher::query()->where('institute_id', $institute->id)->where('uuid', $validated['teacher_uuid'])->firstOrFail();

        try {
            $assignment = $assign->handle($courseCircle, $teacher, TeacherRole::from($validated['role']));
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => [
            'uuid' => $assignment->uuid,
            'teacher_uuid' => $teacher->uuid,
            'role' => $assignment->role->value,
            'joined_on' => $assignment->joined_on?->toDateString(),
        ]]);
    }

    /**
     * 🔄 1.1.0 — إنهاءُ إسناد الأستاذ اليوم؛ ويبقى تفقّدُه السابق منسوباً إليه.
     */
    public function unassignTeacher(Request $request, string $uuid, string $teacherUuid, AssignCircleTeacher $assign): JsonResponse
    {
        $institute = $this->institute($request);
        $courseCircle = $this->courseCircleOf($institute, $uuid);

        $assignment = CourseCircleTeacher::query()
            ->where('course_circle_id', $courseCircle->id)
            ->whereNull('left_on')
            ->whereHas('teacher', fn ($query) => $query->where('uuid', $teacherUuid))
            ->firstOrFail();

        $assign->end($assignment);

        return response()->json(['deleted' => true]);
    }

    private function courseCircleOf(Institute $institute, string $uuid): CourseCircle
    {
        return CourseCircle::query()
            ->where('uuid', $uuid)
            ->whereHas('course', fn ($query) => $query->where('institute_id', $institute->id))
            ->firstOrFail();
    }

    public function updateRun(Request $request, string $uuid, UpdateCourseCircle $updateCourseCircle): JsonResponse
    {
        $institute = $this->institute($request);

        $validated = $request->validate([
            'course_uuid' => ['nullable', 'uuid'],
            'shift_uuid' => ['required', 'uuid'],
            'room' => ['nullable', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $circle = Circle::query()->where('uuid', $uuid)->where('institute_id', $institute->id)->firstOrFail();
        $course = $this->courseOrCurrent($validated['course_uuid'] ?? null, $institute);

        $courseCircle = CourseCircle::query()
            ->where('course_id', $course->id)
            ->where('circle_id', $circle->id)
            ->firstOrFail();

        $shift = Shift::query()
            ->where('uuid', $validated['shift_uuid'])
            ->where('course_id', $course->id)
            ->firstOrFail();

        try {
            $courseCircle = $updateCourseCircle->handle(
                $courseCircle,
                $shift,
                $validated['room'] ?? null,
                isset($validated['capacity']) ? (int) $validated['capacity'] : null,
            );
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $courseCircle->loadMissing('circle', 'shift')->loadCount('activeEnrollments');

        return response()->json(['data' => new CourseCircleResource($courseCircle)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function courseAttributes(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::enum(CourseStatus::class)],
            'notes' => ['nullable', 'string'],
        ]);

        $validated['ends_on'] = $validated['ends_on'] ?? null;

        return $validated;
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<int, int>, 2: Course}
     */
    private function shiftInput(Request $request, ?Course $course = null): array
    {
        // قواعدُ اللوحة نفسُها (ShiftForm): طرفا الدوام ساعةٌ ثابتة أو صلاةٌ بإزاحة، والنهايةُ قد تكون مدّة.
        $validated = $request->validate([
            ...ShiftForm::rules(),
            'course_uuid' => ['nullable', 'uuid'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['integer', 'between:0,6'],
        ], attributes: ShiftForm::attributes());

        $weekdays = array_map('intval', $validated['weekdays']);
        $course ??= $this->courseOrCurrent($request->input('course_uuid'), $this->institute($request));

        $attributes = array_filter(
            ShiftForm::attributesFor($validated),
            fn ($value, string $key): bool => $value !== null || in_array($key, ['starts_anchor', 'ends_anchor'], true),
            ARRAY_FILTER_USE_BOTH,
        );

        ShiftForm::assertEndsAfterStart($attributes, $course);

        return [$attributes, $weekdays, $course];
    }

    /**
     * @return array<string, mixed>
     */
    private function circleAttributes(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'level' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:16'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
        ]);

        return array_filter($validated, fn ($value): bool => $value !== null);
    }

    private function institute(Request $request): Institute
    {
        return ApiScope::for($request->user())->institute();
    }

    private function course(string $uuid, Institute $institute): Course
    {
        return Course::query()->where('uuid', $uuid)->where('institute_id', $institute->id)->firstOrFail();
    }

    /**
     * الدورةُ المقصودة، أو الجاريةُ حين لا يُذكر معرّف — فأغلبُ الكتابة تقع على
     * الجارية، والذكرُ الصريح يبقى متاحاً لتهيئة دورةٍ قادمة.
     */
    private function courseOrCurrent(?string $uuid, Institute $institute): Course
    {
        if (filled($uuid)) {
            return $this->course($uuid, $institute);
        }

        $course = Course::query()->where('institute_id', $institute->id)->where('is_current', true)->first();

        if ($course === null) {
            // 422 لا 500: «لا دورة جارية» حالةُ معهدٍ لم يُهيَّأ بعد، يعرضها العميل
            // لصاحبه ليُنشئ دورةً — لا عطلٌ في الخادم.
            throw ValidationException::withMessages(['course_uuid' => 'لا توجد دورة جارية في هذا المعهد.']);
        }

        return $course;
    }

    /**
     * @return array<string, mixed>
     */
    private static function coursePayload(Course $course): array
    {
        return [
            'uuid' => $course->uuid,
            'name' => $course->name,
            'starts_on' => $course->starts_on?->toDateString(),
            'ends_on' => $course->ends_on?->toDateString(),
            'status' => $course->status->value,
            'is_current' => (bool) $course->is_current,
            'notes' => $course->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function shiftPayload(Shift $shift): array
    {
        return [
            'uuid' => $shift->uuid,
            'course_uuid' => $shift->course?->uuid,
            'name' => $shift->name,
            'starts_at' => substr((string) $shift->starts_at, 0, 5),
            'ends_at' => substr((string) $shift->ends_at, 0, 5),
            'starts_anchor' => $shift->starts_anchor?->value,
            'starts_offset' => (int) $shift->starts_offset,
            'ends_anchor' => $shift->ends_anchor,
            'ends_offset' => (int) $shift->ends_offset,
            'sort_order' => $shift->sort_order,
            'is_active' => (bool) $shift->is_active,
            'weekdays' => $shift->days()->pluck('weekday')->map(fn ($day): int => (int) $day)->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function circlePayload(Circle $circle): array
    {
        return [
            'uuid' => $circle->uuid,
            'custom_fields' => SyncCustomFieldValues::valuesOf($circle),
            'name' => $circle->name,
            'level' => $circle->level,
            'color' => $circle->color,
            'sort_order' => $circle->sort_order,
            'is_active' => (bool) $circle->is_active,
            'notes' => $circle->notes,
        ];
    }
}
