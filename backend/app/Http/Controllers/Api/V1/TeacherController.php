<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\RecordJuzExam;
use App\Enums\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\AnnouncementResource;
use App\Http\Resources\V1\AttendanceSessionResource;
use App\Http\Resources\V1\CourseCircleResource;
use App\Models\CourseCircle;
use App\Models\JuzExam;
use App\Models\Student;
use App\Models\Teacher;
use App\Queries\AnnouncementQuery;
use App\Queries\JuzExamQuery;
use App\Queries\TeacherCircleQuery;
use App\Support\ApiScope;
use App\Support\SabrSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * حلقات الأستاذ وجلساته — نطاقه محصور بما أُسند إليه فعلياً، لا كل حلقات المعهد.
 */
class TeacherController extends Controller
{
    public function circles(Request $request, TeacherCircleQuery $query): JsonResponse
    {
        $teacher = $this->teacher($request);
        $course = ApiScope::for($request->user())->institute()->currentCourse();

        return response()->json([
            'data' => CourseCircleResource::collection($query->circles($teacher, $course)),
        ]);
    }

    /**
     * إعلاناتُ المعهد وحلقاتِه الموجَّهة إلى الأساتذة — والترشيحُ في الخادم: حلقةٌ لم تُسنَد إليه لا يصله إعلانُها.
     */
    public function announcements(Request $request, AnnouncementQuery $query): JsonResponse
    {
        return response()->json([
            'data' => AnnouncementResource::collection($query->forTeacher($this->teacher($request))),
        ]);
    }

    public function session(Request $request, string $date, TeacherCircleQuery $query): JsonResponse
    {
        $teacher = $this->teacher($request);
        $courseCircleUuid = $request->string('course_circle_uuid')->toString();

        $courseCircle = CourseCircle::query()
            ->where('uuid', $courseCircleUuid)
            ->whereHas('teachers', fn ($q) => $q->where('teachers.id', $teacher->id))
            ->firstOrFail();

        $session = $query->sessionOn($courseCircle, Carbon::parse($date)->toDateString());

        return response()->json([
            'data' => $session === null ? null : new AttendanceSessionResource($session),
        ]);
    }

    /**
     * سجلُّ السبر: لطالبٍ بعينه (`student_uuid`)، أو أحدثُ ما سُبر في حلقات الأستاذ.
     * والنطاقُ طلابُ حلقاته في الدورة الجارية وحدهم.
     */
    public function exams(Request $request, JuzExamQuery $query): JsonResponse
    {
        $teacher = $this->teacher($request);
        $studentUuid = $request->string('student_uuid')->toString();

        return response()->json($query->payload(
            JuzExam::query()
                ->whereIn('student_id', $this->studentsOf($request, $teacher)->select('students.id'))
                ->when($studentUuid !== '', fn ($query) => $query->whereHas('student', fn ($query) => $query->where('uuid', $studentUuid))),
            SabrSettings::for(ApiScope::for($request->user())->institute()),
            $studentUuid === '' ? JuzExamQuery::RECENT_LIMIT : JuzExamQuery::STUDENT_LIMIT,
        ));
    }

    /**
     * يسجّل سبرَ جزءٍ لطالبٍ من حلقات الأستاذ — بالشبكة لا بالطابور: العلامةُ تُرى فوراً في
     * ملفّ الطالب، وتُعلِّم الجزءَ محفوظاً.
     */
    public function storeExam(Request $request, RecordJuzExam $record): JsonResponse
    {
        $teacher = $this->teacher($request);

        $validated = $request->validate([
            'student_uuid' => ['required', 'uuid'],
            'juz' => ['required', 'integer', 'between:1,30'],
            'score' => ['required', 'integer', 'between:0,100'],
            'examined_on' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['juz' => 'الجزء', 'score' => 'العلامة', 'examined_on' => 'تاريخ السبر']);

        $student = $this->studentsOf($request, $teacher)->where('students.uuid', $validated['student_uuid'])->firstOrFail();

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

        $exam->load('student', 'teacher', 'courseCircle.circle');

        return response()->json([
            'data' => JuzExamQuery::row($exam, SabrSettings::for(ApiScope::for($request->user())->institute())),
        ], 201);
    }

    /**
     * طلابُ حلقات الأستاذ المسجَّلون الآن في الدورة الجارية.
     *
     * @return Builder<Student>
     */
    private function studentsOf(Request $request, Teacher $teacher): Builder
    {
        $course = ApiScope::for($request->user())->institute()->currentCourse();

        return Student::query()->whereHas('enrollments', fn ($query) => $query
            ->where('status', EnrollmentStatus::Active)
            ->whereHas('courseCircle', fn ($query) => $query
                ->where('course_id', $course?->id)
                ->whereHas('teachers', fn ($query) => $query->where('teachers.id', $teacher->id))));
    }

    private function teacher(Request $request): Teacher
    {
        $teacher = $request->user()->teacher;

        if ($teacher === null) {
            throw new NotFoundHttpException('هذا الحساب ليس حساب أستاذ.');
        }

        return $teacher;
    }
}
