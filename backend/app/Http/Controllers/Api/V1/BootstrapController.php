<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CourseCircleResource;
use App\Models\Circle;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\User;
use App\Queries\TeacherCircleQuery;
use App\Support\ApiScope;
use App\Support\AttendanceSettings;
use App\Support\InstituteFeatures;
use App\Support\InstituteTheme;
use App\Support\LessonSettings;
use App\Support\LibrarySettings;
use App\Support\PointsSettings;
use App\Support\PrayerTimes;
use App\Support\SabrSettings;
use App\Support\StudentSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * لقطة أولية لنطاق المستخدم — يستهلكها العميل عند أول تشغيل قبل أن تبدأ المزامنة
 * التزايدية عبر sync/pull. تُعيد المعهد والدورة الجارية وحلقاتِ صاحب الحساب.
 */
class BootstrapController extends Controller
{
    public function __invoke(Request $request, TeacherCircleQuery $teacherCircles): JsonResponse
    {
        $user = $request->user();
        $scope = ApiScope::for($user);
        $institute = $scope->institute();
        $course = $institute->currentCourse();

        return response()->json([
            'user' => [
                // 🔄 1.2.2: به يعرف الجهازُ منحَه من منح غيره في `student_points.awarded_by`.
                'id' => $user->id,
                'name' => $user->name,
                // الدور هنا لا في /auth/login وحدها: هذه أول نقطة بعد الدخول ونطاقُها
                // محسوم، فيبني عليها التطبيق توجيهه بلا فحص 404 على /teacher/circles.
                'roles' => $user->getRoleNames(),
                // 🔄 م.6.1: الصلاحيات لا الأدوار وحدها — الديسكتوب يعرض أبواباً
                // يفترق فيها المشرفُ عن مدير المعهد داخل الدور الواحد (attendance.amend
                // مثلاً)، وبناءُ الواجهة على اسم الدور كان يعيد كتابة كتالوج الأدوار
                // في Dart فيفترق السطحان عند أول تعديل عليه.
                'permissions' => $scope->permissions(),
                // 🔄 م.5.3: معرّف صفّ الأستاذ نفسه — بدونه لا يستطيع العميل أن يرشّح
                // «حلقاتي» من مخزنه المحلي، لأن course_circle_teachers يصله في
                // sync/pull بمعرّف أستاذٍ لا يعرف أنه هو (SYNC-PROTOCOL §8 البند 7).
                'teacher_uuid' => $user->teacher?->uuid,
                // يكتب الصفاتِ العامّة المشتركة بين المعاهد؟ (المشرف الأعلى والمبرمج ومشرف المعاهد)
                'manages_global_traits' => $user->managesGlobalTraits(),
                // 🔄 1.2.2: حدُّه اليومي من النقاط، و`null` لمن لا حدَّ عليه — والحكمُ هنا لا في Dart.
                'daily_points_limit' => $user->dailyPointsLimit($institute),
            ],
            'institute' => [
                'uuid' => $institute->uuid,
                'name' => $institute->name,
                'logo_path' => $institute->logo_path,
                // هاتفُ المعهد وبريدُه — «حول التطبيق» يعرضهما للتواصل بدل أسماء أشخاص.
                'phone' => $institute->phone,
                'email' => $institute->email,
                // الألوان الثلاثة — منها يبني mousqe_ui سلالمَه بنفس نسب InstituteTheme.
                'theme' => InstituteTheme::for($institute)->toArray(),
                // ما يحتاجه العميل ليحسب دقائق التأخير محلياً قبل أن يؤكّدها الخادم.
                'attendance' => AttendanceSettings::for($institute)->toArray(),
                // 🔄 م.6.6: وما يحتاجه ليحسب **نقاط الحضور** في تقرير النقاط.
                //
                // نفسُ حجّة الحقل الذي فوقه حرفياً: الإحصاءات المشتقّة يحسبها العميل
                // محلياً ([SYNC-PROTOCOL.md §7])، وثوابتُ الحساب في institutes.settings
                // وهو جدولٌ **لا يُزامَن**. فكانت أعمدةُ الحضور في تقرير النقاط تُحسب
                // بافتراضيّ الحزمة لا بقيم المعهد، فيختلف رقمُ التقرير المطبوع من
                // الديسكتوب عن رقم اللوحة في معهدٍ عدّل نقاطَه — وهو اختلافٌ صامت.
                'points' => PointsSettings::for($institute)->toArray(),
                // علامة النجاح في سبر الأجزاء — ليحكم العميل على درجة السبر المزامَنة.
                'sabr' => SabrSettings::for($institute)->toArray(),
                // 🔄 1.6.5 — الجنسُ الافتراضي لاستمارة الطالب الجديد، كما في اللوحة.
                'students' => StudentSettings::for($institute)->toArray(),
                // منطقةُ المواقيت: الدوامُ المربوط بالصلاة يتبدّل كل يوم، والجهازُ بلا شبكة يحسب بدايتَه
                // (ومنها دقائقُ التأخير) بمعادلة PrayerTimes نفسِها — فتصله قيمُها لا جدولُ مواقيت.
                'prayer_zone' => PrayerTimes::zone($institute),
                // 🔄 1.1.0: مستوياتُ الحلقة قائمةٌ منسدلة في التطبيق كما في اللوحة — من الخادم لا من نسخةٍ في Dart.
                'circle_levels' => Circle::LEVELS,
                // م.10.2 — المكتبة: أمفعّلةٌ هي (فتظهر مداخلُها في التطبيقات)، وصيغتُها ولوحتُها.
                'library' => LibrarySettings::for($institute)->toArray(),
                // ✅ م.12.1 — الدروسُ الجماعية: أمفعّلةٌ في هذا المعهد (مفتاح `lessons` في ميزاته)، ونقاطُ حالاتها
                // ليحسب الجهازُ نقاطَ الطالب محلياً كنقاط التفقّد.
                'lessons' => [
                    'enabled' => InstituteFeatures::enabled($institute, 'lessons'),
                    ...LessonSettings::for($institute)->toArray(),
                ],
            ],
            'course' => $course === null ? null : [
                'uuid' => $course->uuid,
                'name' => $course->name,
            ],
            'circles' => CourseCircleResource::collection($this->circles($user, $course, $teacherCircles)),
        ]);
    }

    /**
     * حلقاتُ صاحب الحساب: المسنَدةُ إليه إن كان أستاذاً، وحلقاتُ الدورة كلُّها لمن
     * يملك circles.view — وهي حالةُ المشرف ومديرِ المعهد في الديسكتوب.
     *
     * 🔄 م.6.1: كانت تعود `[]` لكل من ليس أستاذاً، فيفتح الديسكتوبُ على معهدٍ بلا
     * حلقات حتى تكتمل أولُ دورةِ sync/pull — وهي قد تكون آلافَ الصفوف على معهدٍ
     * قائمٍ منذ شهور. وشاشةُ أوّلِ تشغيل هي بالضبط ما بُنيت له هذه النقطة.
     *
     * @return Collection<int, CourseCircle>
     */
    private function circles(User $user, ?Course $course, TeacherCircleQuery $teacherCircles): Collection
    {
        if ($course === null) {
            return new Collection;
        }

        if ($user->teacher !== null) {
            return $teacherCircles->circles($user->teacher, $course);
        }

        if (! $user->can('circles.view')) {
            return new Collection;
        }

        return CourseCircle::query()
            ->where('course_id', $course->id)
            ->with(['circle', 'shift.days'])
            ->withCount('activeEnrollments')
            ->get();
    }
}
