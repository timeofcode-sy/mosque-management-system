<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\AnnouncementResource;
use App\Http\Resources\V1\AttendanceResource;
use App\Http\Resources\V1\BadgeCabinetResource;
use App\Http\Resources\V1\LibraryBookResource;
use App\Http\Resources\V1\ProgressResource;
use App\Http\Resources\V1\ReaderProfileResource;
use App\Http\Resources\V1\StandingResource;
use App\Models\Student;
use App\Queries\AnnouncementQuery;
use App\Queries\BadgeCohortQuery;
use App\Queries\JuzExamQuery;
use App\Queries\LibraryCatalogQuery;
use App\Queries\LibraryLeaderboardQuery;
use App\Queries\ReaderProfileQuery;
use App\Queries\RecitationLogQuery;
use App\Queries\StudentBadgesQuery;
use App\Queries\StudentBehaviorQuery;
use App\Queries\StudentLessonsQuery;
use App\Queries\StudentPointsQuery;
use App\Queries\StudentProfileQuery;
use App\Queries\StudentStandingQuery;
use App\Support\InstituteFeatures;
use App\Support\LibrarySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * قراءة الطالب لبياناته الخاصة — تطبيق الطالب للقراءة فقط.
 */
class StudentSelfController extends Controller
{
    public function attendance(Request $request, StudentProfileQuery $query): JsonResponse
    {
        $student = $this->student($request);

        return response()->json([
            'summary' => $query->attendanceSummary($student),
            'trend' => $query->attendanceTrend($student),
            'recent' => AttendanceResource::collection($query->recentAttendances($student)),
        ]);
    }

    /**
     * 🔄 م.7.1: صارت تمرّ بـ`ProgressResource` كنظيرتِها عند ولي الأمر.
     *
     * كانت **النقطةَ الوحيدة في النظام** التي تعيد نموذجاً خاماً: كلَّ أعمدة
     * `student_curriculum_progress` بمفاتيحها الداخلية وبشكلٍ غير مثبَّتٍ بعقد،
     * وكان تثبيتُها مؤجَّلاً إلى «ما قبل م.8» ([API.md §8](../../../../../docs/API.md)).
     * قُدّم لأن م.7.1 فتحت نقطةَ تقدُّمٍ ثانيةً لولي الأمر، ولا معنى لأن يُثبَّت
     * شكلُ إحداهما ويُترك شكلُ الأخرى — ولا لأن يُضاعَف غيرُ المثبَّت.
     */
    public function progress(Request $request, StudentProfileQuery $query): JsonResponse
    {
        $student = $this->student($request);

        // 🔴 م.7.4: `(object)` تُجبر الخريطةَ الفارغة على `{}` بدل `[]` — وإلا
        // بدّل الحقلُ **نوعَه** بحسب محتواه فرمى العميلُ عند فكّ الحمولة. كُشف في
        // نقطة ولي الأمر بتجريبٍ على جهاز، وهذه نظيرتُها حرفياً
        // ([GuardianController::groupedProgress](GuardianController.php)).
        return response()->json([
            'data' => (object) $query->progressByCurriculum($student)
                ->map(fn ($entries) => ProgressResource::collection($entries))
                ->all(),
        ]);
    }

    /**
     * سجلُّ تسميعي — الأحدثُ أولاً، تحت شريط الأجزاء في «حفظي».
     */
    public function recitations(Request $request, RecitationLogQuery $recitations): JsonResponse
    {
        return response()->json(['data' => $recitations->forStudent($this->student($request))]);
    }

    /**
     * سجلُّ سبري: الأجزاءُ التي اختُبرتُ فيها بعلاماتها — تحت سجلّ التسميع في «حفظي».
     */
    public function exams(Request $request, JuzExamQuery $exams): JsonResponse
    {
        return response()->json($exams->forStudent($this->student($request)));
    }

    /**
     * موقعُه بين زملائه — ✅ م.8.1، **رقمٌ لا كشف**.
     *
     * 🔑 الرتبةُ تُحسب في الخادم لأن حسابَها على الجهاز يعني أن يستقبل هاتفُ
     * الطالب صفوفَ حضورِ كلِّ زملائه ليستخرج منها رقماً واحداً
     * ([PHASE-8-STAGES.MD §1.1](../../../../../docs/phases/PHASE-8-STAGES.MD)).
     */
    /**
     * الجانب السلوكي للطالب نفسه — ما كتبه أساتذته عنه، بالشكل الذي يقرؤه وليُّ أمره.
     */
    public function behavior(Request $request, StudentBehaviorQuery $query): JsonResponse
    {
        return response()->json($query->for($this->student($request)));
    }

    /**
     * م.10.1 — خزانةُ أوسمته، وما يقترب منه، وجدارُ شرف حلقته.
     */
    public function badges(Request $request, StudentBadgesQuery $query): JsonResponse
    {
        return response()->json(['data' => new BadgeCabinetResource($query->for($this->student($request)))]);
    }

    /**
     * م.10.2 — «مكتبتي»: ملفُّه القرائي، ومعه لوحةُ مستواه.
     */
    public function library(Request $request, ReaderProfileQuery $profile): JsonResponse
    {
        return response()->json(['data' => new ReaderProfileResource($profile->for($this->libraryStudent($request)))]);
    }

    /**
     * فهرسُ المكتبة للتصفّح — بالأغلفة والتوفّر، بلا من استعار ماذا.
     */
    public function libraryCatalog(Request $request, LibraryCatalogQuery $catalog): JsonResponse
    {
        $student = $this->libraryStudent($request);

        return LibraryBookResource::collection(
            $catalog->search($student->institute, $request->only(['q', 'shelf', 'status']), 30),
        )->response();
    }

    public function libraryLeaderboard(Request $request, LibraryLeaderboardQuery $board, BadgeCohortQuery $cohorts): JsonResponse
    {
        $student = $this->libraryStudent($request);
        $level = $cohorts->members($student->institute)[$student->id]['level'] ?? null;

        return response()->json(['data' => $board->build($student->institute, (string) $request->query('period', 'month'), $student, $level)]);
    }

    /**
     * الطالبُ ومكتبةُ معهده مفعّلة — وإلا 404 كأن المكتبة لا وجود لها.
     */
    /**
     * ✅ م.12.1 — سجلُّه في الدروس الجماعية (404 إن كانت موقوفة في معهده).
     */
    public function lessons(Request $request, StudentLessonsQuery $lessons): JsonResponse
    {
        $student = $this->student($request);

        if (! InstituteFeatures::enabled($student->institute, 'lessons')) {
            throw new NotFoundHttpException('الدروس الجماعية غير مفعّلة في هذا المعهد.');
        }

        return response()->json(['data' => $lessons->for($student)]);
    }

    private function libraryStudent(Request $request): Student
    {
        $student = $this->student($request);

        if (! LibrarySettings::for($student->institute)->enabled()) {
            throw new NotFoundHttpException('المكتبة غير مفعّلة في هذا المعهد.');
        }

        return $student;
    }

    public function standing(Request $request, StudentStandingQuery $query): JsonResponse
    {
        $student = $this->student($request);

        return response()->json([
            // صورتُه مع موقعه: هي الشاشةُ التي يُرحَّب به فيها، ولا طلبَ ثانياً لأجلها.
            'data' => [
                ...(new StandingResource($query->for($student)))->resolve($request),
                'photo_path' => $student->photo_path,
            ],
        ]);
    }

    /**
     * نقاطُه بمصادرها الخمسة في الدورة الجارية — ✅ م.8.1.
     *
     * `student_points` جدولٌ يُزامَن، لكنّ الطالبَ خارج التيّار (§1.1) —
     * و`StudentPointsQuery` قائمٌ منذ م.4.5، فالغلافُ وحده كان ينقص.
     */
    public function points(Request $request, StudentPointsQuery $query): JsonResponse
    {
        $student = $this->student($request);
        $course = $student->institute?->currentCourse();

        if ($course === null) {
            // لا دورةَ جارية ⇒ أصفارٌ لا خطأ: معهدٌ بين دورتين حالٌ عادية،
            // وشاشةُ الطالب تعرض صفراً مفهوماً لا رسالةَ عطب.
            return response()->json(['data' => StudentPointsQuery::EMPTY]);
        }

        return response()->json([
            'data' => $query->forStudent(
                $student,
                $course->starts_on->toDateString(),
                $course->ends_on->toDateString(),
            ),
        ]);
    }

    /**
     * إعلاناتُ معهده وحلقته — ✅ م.8.1، والترشيحُ في الخادم (§1.3).
     */
    public function announcements(Request $request, AnnouncementQuery $query): JsonResponse
    {
        return response()->json([
            'data' => AnnouncementResource::collection($query->forStudent($this->student($request))),
        ]);
    }

    private function student(Request $request): Student
    {
        $student = $request->user()->student;

        if ($student === null) {
            throw new NotFoundHttpException('هذا الحساب ليس حساب طالب.');
        }

        return $student;
    }
}
