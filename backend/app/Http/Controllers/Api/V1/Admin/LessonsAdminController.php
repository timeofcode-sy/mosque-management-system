<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\SaveLesson;
use App\Actions\SaveLessonCategory;
use App\Http\Controllers\Controller;
use App\Models\Circle;
use App\Models\Institute;
use App\Models\Lesson;
use App\Models\LessonCategory;
use App\Support\ApiScope;
use App\Support\LessonForm;
use App\Support\LessonSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * ✅ م.12.1 — إدارةُ الدروس الجماعية في برنامج الإدارة: التصنيفاتُ والدروسُ وإعدادُ النقاط. REST متّصل كالمكتبة؛
 * صفوفُها تصل الأجهزةَ بالسحب، والتسجيلُ نفسُه يُصفّ أوف-لاين (`lesson.*` في sync/push).
 *
 * المعرّفاتُ في الطلب uuid (التصنيف، والمُلقي، والحلقات)، تُحلّ هنا إلى أرقام المعهد ثم يتحقّق منها LessonForm.
 */
class LessonsAdminController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $institute = $this->institute($request);

        return response()->json(['data' => [
            'settings' => LessonSettings::for($institute)->toArray(),
            'categories' => $institute->lessonCategories()->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (LessonCategory $category): array => $this->category($category)),
            'lessons' => $institute->lessons()->with(['category', 'presenter', 'circles'])->latest('starts_on')->get()
                ->map(fn (Lesson $lesson): array => $this->lesson($lesson)),
        ]]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $institute = $this->institute($request);
        $validated = $request->validate(LessonForm::settingsRules());

        $institute->forceFill(['settings' => [
            ...(array) $institute->settings,
            'lessons' => ['points' => LessonSettings::pointsFrom($validated['points'])],
        ]])->save();

        return response()->json(['data' => LessonSettings::for($institute->refresh())->toArray()]);
    }

    public function storeCategory(Request $request, SaveLessonCategory $save): JsonResponse
    {
        $category = $save->handle($this->institute($request), $request->validate(LessonForm::categoryRules()));

        return response()->json(['data' => $this->category($category)], 201);
    }

    public function updateCategory(Request $request, string $uuid, SaveLessonCategory $save): JsonResponse
    {
        $institute = $this->institute($request);
        $category = $institute->lessonCategories()->where('uuid', $uuid)->firstOrFail();

        return response()->json(['data' => $this->category(
            $save->handle($institute, $request->validate(LessonForm::categoryRules()), $category),
        )]);
    }

    /**
     * حذفُ التصنيف لا يحذف دروسَه: تبقى بلا تصنيف.
     */
    public function destroyCategory(Request $request, string $uuid): Response
    {
        $category = $this->institute($request)->lessonCategories()->where('uuid', $uuid)->firstOrFail();

        $category->lessons()->get()->each(fn (Lesson $lesson) => $lesson->update(['lesson_category_id' => null]));
        $category->delete();

        return response()->noContent();
    }

    public function store(Request $request, SaveLesson $save): JsonResponse
    {
        $institute = $this->institute($request);
        $lesson = $save->handle($institute, $this->validatedLesson($request, $institute), by: $request->user());

        return response()->json(['data' => $this->lesson($lesson->load(['category', 'presenter', 'circles']))], 201);
    }

    public function update(Request $request, string $uuid, SaveLesson $save): JsonResponse
    {
        $institute = $this->institute($request);
        $lesson = $institute->lessons()->where('uuid', $uuid)->firstOrFail();

        $lesson = $save->handle($institute, $this->validatedLesson($request, $institute), $lesson, $request->user());

        return response()->json(['data' => $this->lesson($lesson->load(['category', 'presenter', 'circles']))]);
    }

    /**
     * حذفٌ ليّن: حضورُ مواعيده يبقى في سجلّ الطلاب ونقاطهم.
     */
    public function destroy(Request $request, string $uuid): Response
    {
        $this->institute($request)->lessons()->where('uuid', $uuid)->firstOrFail()->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedLesson(Request $request, Institute $institute): array
    {
        $input = $request->all();

        $input['lesson_category_id'] = filled($input['category_uuid'] ?? null)
            ? ($institute->lessonCategories()->where('uuid', $input['category_uuid'])->value('id') ?? -1)
            : null;
        $input['presenter_teacher_id'] = filled($input['presenter_teacher_uuid'] ?? null)
            ? ($institute->teachers()->where('uuid', $input['presenter_teacher_uuid'])->value('id') ?? -1)
            : null;
        $input['circle_ids'] = collect((array) ($input['circle_uuids'] ?? []))
            ->map(fn ($uuid) => $institute->circles()->where('uuid', $uuid)->value('id') ?? -1)
            ->all();

        $validated = Validator::make($input, LessonForm::lessonRules())->validate();

        if (($error = LessonForm::ownershipError($institute, $validated)) !== null) {
            throw ValidationException::withMessages(['title' => $error]);
        }

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function category(LessonCategory $category): array
    {
        return [
            'uuid' => $category->uuid,
            'name' => $category->name,
            'color' => $category->color,
            'sort_order' => $category->sort_order,
            'is_active' => $category->is_active,
            'notes' => $category->notes,
            'lessons_count' => $category->lessons()->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lesson(Lesson $lesson): array
    {
        return [
            'uuid' => $lesson->uuid,
            'title' => $lesson->title,
            'category_uuid' => $lesson->category?->uuid,
            'category_name' => $lesson->category?->name,
            'presenter_name' => $lesson->presenter_name,
            'presenter_teacher_uuid' => $lesson->presenter?->uuid,
            'location' => $lesson->location,
            'description' => $lesson->description,
            'audience' => $lesson->audience->value,
            'include_unassigned' => $lesson->include_unassigned,
            'circle_uuids' => $lesson->circles->map(fn (Circle $circle) => $circle->uuid)->values(),
            'schedule' => $lesson->schedule->value,
            'starts_on' => $lesson->starts_on?->toDateString(),
            'ends_on' => $lesson->ends_on?->toDateString(),
            'weekdays' => $lesson->weekdays ?? [],
            'start_time' => $lesson->start_time,
            'end_time' => $lesson->end_time,
            'points' => $lesson->points,
            'is_active' => $lesson->is_active,
        ];
    }

    private function institute(Request $request): Institute
    {
        return ApiScope::for($request->user())->institute();
    }
}
