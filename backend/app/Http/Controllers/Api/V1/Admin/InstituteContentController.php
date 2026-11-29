<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\GenerateAccount;
use App\Actions\PublishAnnouncement;
use App\Actions\RecordJuzExam;
use App\Actions\SaveCustomField;
use App\Actions\SavePersonalTrait;
use App\Actions\SaveTeacher;
use App\Enums\CustomFieldType;
use App\Enums\TraitPolarity;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\CustomField;
use App\Models\Institute;
use App\Models\PersonalTrait;
use App\Models\Student;
use App\Models\Teacher;
use App\Queries\AnnouncementQuery;
use App\Queries\JuzExamQuery;
use App\Support\ApiScope;
use App\Support\SabrSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * ما كان في اللوحة وحدها فصار في برنامج الإدارة: الأساتذةُ والإعلاناتُ والواصفاتُ المخصّصة والصفات.
 *
 * كتابةٌ بـREST كالكتالوج ([CatalogController]): الأساتذةُ والواصفاتُ والصفاتُ جداولُ تُزامَن، فما
 * يُكتب هنا يعود إلى مخزن الجهاز في `sync/pull`، ولا `GET` لها. والإعلاناتُ وحدها لا تُزامَن إلى
 * الإدارة، فلها قراءتُها — وكذلك سجلُّ السبر. والأفعالُ نفسُها التي تكتب بها اللوحة — لا قواعدُ ثانية.
 */
class InstituteContentController extends Controller
{
    // ---------------------------------------------------------------- الأساتذة

    /**
     * 🔄 1.1.0 — الأستاذُ بحقوله كلّها وواصفاته لاستمارة التعديل: جدولُ الجهاز يحمل ما يُعرض في القائمة
     * وحده (الاسم والحالة والصورة)، فلا تُفتح الاستمارةُ ناقصةً فيُمحى بحفظها ما لم يظهر فيها.
     */
    public function showTeacher(Request $request, string $uuid): JsonResponse
    {
        $teacher = Teacher::query()->where('institute_id', $this->institute($request)->id)->where('uuid', $uuid)->firstOrFail();

        return response()->json(['data' => self::teacherPayload($teacher)]);
    }

    public function storeTeacher(Request $request, SaveTeacher $save): JsonResponse
    {
        $teacher = $save->handle($this->institute($request), $request->validate(SaveTeacher::rules()));

        return response()->json(['data' => self::teacherPayload($teacher->refresh())], 201);
    }

    public function updateTeacher(Request $request, string $uuid, SaveTeacher $save): JsonResponse
    {
        $institute = $this->institute($request);
        $teacher = Teacher::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();

        $teacher = $save->handle($institute, $request->validate(SaveTeacher::rules()), $teacher);

        return response()->json(['data' => self::teacherPayload($teacher)]);
    }

    public function destroyTeacher(Request $request, string $uuid): JsonResponse
    {
        Teacher::query()->where('institute_id', $this->institute($request)->id)->where('uuid', $uuid)->firstOrFail()->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * حسابٌ لأستاذٍ بلا حساب — وكلمتُه تعود مرّةً واحدة.
     *
     * 🔄 1.1.0 — لا يدعوه برنامجُ الإدارة بعد (الحسابُ يُنشأ مع الأستاذ وتديره «بيانات الدخول»)، ويبقى
     * لنسخه الأقدم.
     */
    public function teacherAccount(Request $request, string $uuid, GenerateAccount $generate): JsonResponse
    {
        $teacher = Teacher::query()->where('institute_id', $this->institute($request)->id)->where('uuid', $uuid)->firstOrFail();

        $result = $generate->handle($teacher);

        if ($result === null) {
            return response()->json(['message' => 'لهذا الأستاذ حسابٌ أصلاً.'], 422);
        }

        return response()->json([
            'credentials' => ['username' => $result['user']->username, 'password' => $result['password']],
        ], 201);
    }

    // ---------------------------------------------------------------- السبر

    /**
     * سجلُّ سبر المعهد: أحدثُ ما سُبر فيه، أو سجلُّ طالبٍ بعينه (`student_uuid`).
     */
    public function exams(Request $request, JuzExamQuery $query): JsonResponse
    {
        return response()->json($query->forInstitute(
            $this->institute($request),
            $request->string('student_uuid')->toString(),
        ));
    }

    /**
     * سبرُ جزءٍ من برنامج الإدارة — ما يفعله الأستاذُ من تطبيقه لطالبٍ من حلقاته، يفعله
     * المديرُ لأيّ طالبٍ في المعهد، بالفعل نفسه.
     */
    public function storeExam(Request $request, RecordJuzExam $record): JsonResponse
    {
        $validated = $request->validate(RecordJuzExam::rules(), attributes: RecordJuzExam::attributes());
        $institute = $this->institute($request);

        $student = Student::query()
            ->where('institute_id', $institute->id)
            ->where('uuid', $validated['student_uuid'])
            ->firstOrFail();

        try {
            $exam = $record->handle(
                $student,
                (int) $validated['juz'],
                (int) $validated['score'],
                $validated['examined_on'] ?? null,
                $validated['notes'] ?? null,
                $request->user(),
            );
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $exam->load('student', 'teacher', 'recordedBy', 'courseCircle.circle');

        return response()->json(['data' => JuzExamQuery::row($exam, SabrSettings::for($institute))], 201);
    }

    // ---------------------------------------------------------------- الإعلانات

    public function announcements(Request $request, AnnouncementQuery $query): JsonResponse
    {
        return response()->json([
            'data' => $query->forInstitute($this->institute($request))
                ->map(fn (Announcement $announcement): array => self::announcementPayload($announcement))
                ->values()
                ->all(),
        ]);
    }

    public function storeAnnouncement(Request $request, PublishAnnouncement $publish): JsonResponse
    {
        $announcement = $publish->handle($this->institute($request), $this->announcementAttributes($request), $request->user());

        return response()->json(['data' => self::announcementPayload($announcement)], 201);
    }

    public function updateAnnouncement(Request $request, string $uuid, PublishAnnouncement $publish): JsonResponse
    {
        $institute = $this->institute($request);
        $announcement = Announcement::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();

        $announcement = $publish->handle($institute, $this->announcementAttributes($request, $announcement), $request->user(), $announcement);

        return response()->json(['data' => self::announcementPayload($announcement)]);
    }

    /**
     * السحبُ إخفاءٌ لا حذف — كما في اللوحة: يُعاد نشرُه بالتعديل.
     */
    public function unpublishAnnouncement(Request $request, string $uuid): JsonResponse
    {
        $announcement = Announcement::query()->where('institute_id', $this->institute($request)->id)->where('uuid', $uuid)->firstOrFail();
        $announcement->update(['published_at' => null]);

        return response()->json(['data' => self::announcementPayload($announcement->refresh())]);
    }

    // ---------------------------------------------------------------- الواصفات والصفات

    public function storeField(Request $request, SaveCustomField $save): JsonResponse
    {
        $field = $save->handle($this->institute($request), $this->fieldAttributes($request));

        return response()->json(['data' => ['uuid' => $field->uuid]], 201);
    }

    public function updateField(Request $request, string $uuid, SaveCustomField $save): JsonResponse
    {
        $institute = $this->institute($request);
        $field = CustomField::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();

        $field = $save->handle($institute, $this->fieldAttributes($request), $field);

        return response()->json(['data' => ['uuid' => $field->uuid]]);
    }

    public function destroyField(Request $request, string $uuid): JsonResponse
    {
        CustomField::query()->where('institute_id', $this->institute($request)->id)->where('uuid', $uuid)->firstOrFail()->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * `scope: global` يُنشئ صفةً عامّة لكل المعاهد — لمن يكتب العامّة وحده (User::managesGlobalTraits).
     */
    public function storeTrait(Request $request, SavePersonalTrait $save): JsonResponse
    {
        $request->validate(['scope' => ['nullable', Rule::in(['global', 'institute'])]]);
        $global = $request->input('scope') === 'global';

        abort_if($global && ! $request->user()->managesGlobalTraits(), 403, 'الصفات العامّة يكتبها المشرف الأعلى أو مشرف المعاهد.');

        $trait = $save->handle($this->institute($request), $this->traitAttributes($request), global: $global);

        return response()->json(['data' => ['uuid' => $trait->uuid]], 201);
    }

    public function updateTrait(Request $request, string $uuid, SavePersonalTrait $save): JsonResponse
    {
        $institute = $this->institute($request);
        $trait = $this->writableTrait($request, $uuid);

        $trait = $save->handle($institute, $this->traitAttributes($request), $trait);

        return response()->json(['data' => ['uuid' => $trait->uuid]]);
    }

    public function destroyTrait(Request $request, string $uuid, SavePersonalTrait $save): JsonResponse
    {
        $trait = $this->writableTrait($request, $uuid);

        try {
            $save->delete($trait);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['deleted' => true]);
    }

    /**
     * ترتيبُ الصفات بالسحب: `uuids` بترتيبها الجديد، كلُّها من قسمٍ واحد — صفاتُ المعهد، أو العامّةُ
     * لمن يكتبها. فلا يرتّب معهدٌ ما يشترك فيه المعاهد كلُّها.
     */
    public function reorderTraits(Request $request): JsonResponse
    {
        $uuids = $this->orderedUuids($request);
        $global = $request->input('scope') === 'global';

        abort_if($global && ! $request->user()->managesGlobalTraits(), 403, 'الصفات العامّة يكتبها المشرف الأعلى أو مشرف المعاهد.');

        $traits = PersonalTrait::query()
            ->when($global, fn ($query) => $query->whereNull('institute_id'), fn ($query) => $query->where('institute_id', $this->institute($request)->id))
            ->orderBy('sort_order')
            ->get();

        return $this->applyOrder($traits, $uuids);
    }

    /** ترتيبُ الواصفات المخصّصة بالسحب: `uuids` بترتيبها الجديد. */
    public function reorderFields(Request $request): JsonResponse
    {
        $fields = CustomField::query()
            ->where('institute_id', $this->institute($request)->id)
            ->orderBy('sort_order')
            ->get();

        return $this->applyOrder($fields, $this->orderedUuids($request));
    }

    // ---------------------------------------------------------------- مساعدات

    /**
     * @return array<int, string>
     */
    private function orderedUuids(Request $request): array
    {
        return $request->validate([
            'scope' => ['nullable', Rule::in(['global', 'institute'])],
            'uuids' => ['required', 'array', 'min:1'],
            'uuids.*' => ['uuid'],
        ])['uuids'];
    }

    /**
     * القائمةُ كاملةً بالترتيب المرسَل؛ ومعرّفٌ ليس منها يعني أن العميل يرتّب ما لا يملك — 422.
     *
     * @param  Collection<int, Model>  $rows
     * @param  array<int, string>  $uuids
     */
    private function applyOrder(Collection $rows, array $uuids): JsonResponse
    {
        $byUuid = $rows->keyBy('uuid');

        if (array_diff($uuids, $byUuid->keys()->all()) !== []) {
            return response()->json(['message' => 'في الترتيب عنصرٌ ليس من هذه القائمة.'], 422);
        }

        // المرسَلُ أوّلاً بترتيبه، وما لم يُرسَل (أُضيف من جهازٍ آخر) يبقى بعده بترتيبه القديم.
        $ordered = collect($uuids)->map(fn (string $uuid) => $byUuid[$uuid])
            ->concat($rows->reject(fn (Model $row): bool => in_array($row->getAttribute('uuid'), $uuids, true)))
            ->values();

        foreach ($ordered as $index => $row) {
            if ((int) $row->getAttribute('sort_order') !== $index) {
                $row->forceFill(['sort_order' => $index])->save();
            }
        }

        return response()->json(['ordered' => count($uuids)]);
    }

    /** صفةُ المعهد، أو صفةٌ عامّة لمن يكتب العامّة — وما سواهما 404 لا 403 فلا يُكشف وجودُها. */
    private function writableTrait(Request $request, string $uuid): PersonalTrait
    {
        $instituteId = $this->institute($request)->id;
        $managesGlobal = $request->user()->managesGlobalTraits();

        return PersonalTrait::query()
            ->where('uuid', $uuid)
            ->where(fn ($query) => $query->where('institute_id', $instituteId)
                ->when($managesGlobal, fn ($query) => $query->orWhereNull('institute_id')))
            ->firstOrFail();
    }

    private function institute(Request $request): Institute
    {
        return ApiScope::for($request->user())->institute();
    }

    /**
     * @return array<string, mixed>
     */
    private function announcementAttributes(Request $request, ?Announcement $existing = null): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
            'scope' => ['required', 'in:all,circle'],
            'scope_ids' => ['array', 'required_if:scope,circle'],
            'scope_ids.*' => ['integer'],
            'audience' => ['required', 'array', 'min:1'],
            'audience.*' => [Rule::in(Announcement::AUDIENCES)],
            'publish' => ['boolean'],
        ]);

        return [
            ...$validated,
            // التعديلُ لا يغيّر تاريخ النشر الأول؛ و`publish: false` يحفظه مسودّة.
            'published_at' => ($validated['publish'] ?? true) ? ($existing?->published_at ?? now()) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fieldAttributes(Request $request): array
    {
        return $request->validate([
            'entity' => ['required', Rule::in(array_keys(SaveCustomField::ENTITIES))],
            'label' => ['required', 'string', 'max:255'],
            'key' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]*$/'],
            'type' => ['required', Rule::enum(CustomFieldType::class)],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'max:255'],
            'group' => ['nullable', 'string', 'max:64'],
            'is_required' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['integer', 'min:0'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function traitAttributes(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'polarity' => ['required', Rule::enum(TraitPolarity::class)],
            'sort_order' => ['integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function teacherPayload(Teacher $teacher): array
    {
        $teacher->loadMissing('customFieldValues.customField');

        return [
            'uuid' => $teacher->uuid,
            'display_name' => $teacher->display_name,
            'phone' => $teacher->phone,
            'national_id' => $teacher->national_id,
            'birth_date' => $teacher->birth_date?->toDateString(),
            'specialization' => $teacher->specialization,
            'qualification' => $teacher->qualification,
            'address' => $teacher->address,
            'hired_on' => $teacher->hired_on?->toDateString(),
            'notes' => $teacher->notes,
            'photo_path' => $teacher->photo_path,
            'status' => $teacher->status?->value,
            'has_account' => $teacher->user_id !== null,
            'can_conduct_exams' => (bool) $teacher->can_conduct_exams,
            'can_recite_hadith' => (bool) $teacher->can_recite_hadith,
            'can_recite_mutun' => (bool) $teacher->can_recite_mutun,
            'can_take_lesson_attendance' => (bool) $teacher->can_take_lesson_attendance,
            // مفتاحُها uuid الواصفة — كما تُرسَل في الحفظ.
            'custom_fields' => $teacher->customFieldValues
                ->filter(fn ($value) => $value->customField !== null)
                ->mapWithKeys(fn ($value) => [$value->customField->uuid => $value->value])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function announcementPayload(Announcement $announcement): array
    {
        return [
            'uuid' => $announcement->uuid,
            'title' => $announcement->title,
            'body' => $announcement->body,
            'image_path' => $announcement->image_path,
            'scope' => $announcement->scope,
            'scope_ids' => array_map('intval', $announcement->scope_ids ?? []),
            'audience' => $announcement->audience ?? ['students'],
            'published_at' => $announcement->published_at?->toIso8601String(),
            'author' => $announcement->createdBy?->name,
        ];
    }
}
