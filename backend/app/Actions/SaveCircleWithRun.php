<?php

namespace App\Actions;

use App\Models\Circle;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\Institute;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;

/**
 * الحلقةُ في نموذجٍ واحد (1.1.0): هويّتُها (الاسم · المستوى · التفعيل) وتشغيلُها في الدورة الجارية (الدوام ·
 * القاعة · الطاقة) معاً، في معاملةٍ واحدة — كانا نافذتين ونقطتين، فيُحفظ الاسمُ ويسقط الدوامُ أو العكس.
 *
 * التشغيلُ اختياري: بلا دوامٍ تُحفظ الهويّةُ وحدها (حلقةٌ لا تعمل في هذه الدورة). وحلقةٌ تعمل يُعدَّل تشغيلُها
 * (UpdateCourseCircle)، وغيرُها يُشغَّل (RunCircleInCourse). والطاقةُ تنبيهٌ لا قيد (CourseCircle::capacityNotice).
 */
class SaveCircleWithRun
{
    public function __construct(
        private readonly SaveCircle $saveCircle,
        private readonly RunCircleInCourse $runCircle,
        private readonly UpdateCourseCircle $updateCourseCircle,
    ) {}

    /**
     * @param  array<string, mixed>  $identity  name · level? · color? · sort_order? · is_active? · notes?
     * @param  array{shift: Shift, room?: ?string, capacity?: ?int}|null  $run
     * @param  array<int|string, mixed>  $customFieldValues  🔄 1.1.0 — واصفاتُ الحلقة، مفتاحُها معرّفُ الواصفة أو uuid
     * @return array{circle: Circle, run: CourseCircle|null}
     */
    public function handle(Institute $institute, array $identity, ?Course $course, ?array $run, ?Circle $circle = null, array $customFieldValues = []): array
    {
        return DB::transaction(function () use ($institute, $identity, $course, $run, $circle, $customFieldValues): array {
            $circle = $this->saveCircle->handle($institute, $identity, $circle);

            // الواصفاتُ للحلقة نفسِها (هويّتِها عبر الدورات) لا لتشغيلها.
            app(SyncCustomFieldValues::class)->handle($institute, $circle, 'circle', $customFieldValues);

            if ($run === null || $course === null) {
                return ['circle' => $circle, 'run' => $course === null ? null : $this->runIn($course, $circle)];
            }

            $existing = $this->runIn($course, $circle);

            $courseCircle = $existing === null
                ? $this->runCircle->handle($course, $circle, $run['shift'], $run['room'] ?? null, $run['capacity'] ?? null)
                : $this->updateCourseCircle->handle($existing, $run['shift'], $run['room'] ?? null, $run['capacity'] ?? null);

            return ['circle' => $circle, 'run' => $courseCircle];
        });
    }

    private function runIn(Course $course, Circle $circle): ?CourseCircle
    {
        return CourseCircle::query()
            ->where('course_id', $course->id)
            ->where('circle_id', $circle->id)
            ->first();
    }
}
