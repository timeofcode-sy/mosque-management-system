<?php

namespace App\Actions;

use App\Enums\BadgeKind;
use App\Enums\EnrollmentStatus;
use App\Models\Badge;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\UnauthorizedException;
use RuntimeException;

/**
 * منحُ وسامٍ يدويّ لطالب — م.10.1. من اللوحة وتطبيق الإدارة مباشرةً، ومن تطبيق الأستاذ عبر
 * طابور المزامنة (`badge.award`) بمعرّفٍ يولّده الجهاز.
 *
 * والحراسةُ هنا لا في الواجهة: الأستاذُ يمنح طلابَ حلقاته القائمة وحدهم، وما أذن به المعهد
 * للأستاذ من الشارات (`teacher_can_award`). والمشرفُ ومن فوقه لأي طالبٍ في المعهد.
 */
class AwardStudentBadge
{
    public function __construct(private readonly NotifyBadgeAward $notify) {}

    /**
     * @param  array{uuid?: string|null, note?: string|null, awarded_on?: string|null}  $data
     */
    public function handle(Student $student, Badge $badge, User $actor, array $data = []): StudentBadge
    {
        if ($badge->institute_id !== $student->institute_id) {
            throw new RuntimeException('الشارة من معهدٍ آخر.');
        }

        if ($badge->kind !== BadgeKind::Manual) {
            throw new RuntimeException('هذه الشارة تُمنح آلياً ولا تُمنح باليد.');
        }

        if (! $badge->is_active) {
            throw new RuntimeException('هذه الشارة موقوفة في المعهد.');
        }

        if (! $actor->can('badges.award')) {
            throw new UnauthorizedException('لا تملك صلاحية منح الشارات.');
        }

        if (self::isTeacherOnly($actor)) {
            if (! $badge->teacher_can_award) {
                throw new UnauthorizedException('هذه الشارة يمنحها المشرف لا الأستاذ.');
            }

            if (! self::teaches($actor, $student)) {
                throw new UnauthorizedException('يمنح الأستاذُ طلابَ حلقاته وحدهم.');
            }
        }

        $awardedOn = $data['awarded_on'] ?? Carbon::today()->toDateString();
        [$award, $isNew] = $this->resolve($student, $data['uuid'] ?? null);

        if ($award->exists && $award->student_id !== $student->id) {
            throw new RuntimeException('معرّف الوسام لطالبٍ آخر.');
        }

        $duplicate = StudentBadge::query()
            ->where('badge_id', $badge->id)
            ->where('student_id', $student->id)
            ->whereDate('period_start', $awardedOn)
            ->when($award->exists, fn ($query) => $query->whereKeyNot($award->getKey()))
            ->exists();

        if ($duplicate) {
            throw new RuntimeException("نال الطالب وسامَ «{$badge->name}» في هذا اليوم.");
        }

        $award->fill([
            'badge_id' => $badge->id,
            'student_id' => $student->id,
            'period_start' => $awardedOn,
            'period_end' => null,
            'note' => blank($data['note'] ?? null) ? null : $data['note'],
            'awarded_on' => $awardedOn,
        ]);

        // المانحُ يُثبَّت لحظة المنح: من صحّح الملاحظة لاحقاً لا يرث نسبتها إليه.
        if (! $award->exists) {
            $award->awarded_by = $actor->id;
        }

        $award->save();

        if ($isNew) {
            $this->notify->handle($award);
        }

        return $award;
    }

    /**
     * الأستاذُ الذي لا يملك غيرَ دوره: تقيّده حلقاتُه. والمشرفُ قد يكون أستاذاً أيضاً، فيمنح بالمشرف.
     */
    public static function isTeacherOnly(User $actor): bool
    {
        return $actor->teacher !== null && ! $actor->can('students.manage');
    }

    /**
     * طالبٌ مسجَّلٌ تسجيلاً قائماً في حلقةٍ يدرّسها الأستاذ الآن.
     */
    public static function teaches(User $actor, Student $student): bool
    {
        $teacher = $actor->teacher;

        if ($teacher === null) {
            return false;
        }

        $courseCircleIds = $teacher->courseCircles()->wherePivotNull('left_on')->pluck('course_circles.id');

        return Enrollment::query()
            ->where('student_id', $student->id)
            ->where('status', EnrollmentStatus::Active)
            ->whereIn('course_circle_id', $courseCircleIds)
            ->exists();
    }

    /**
     * المنحُ الذي يقصده الحفظ ومعه «أهو جديد؟»: القائمُ بمعرّفه (والمسحوبُ يُعاد فيُعدّ جديداً)،
     * أو منحٌ جديدٌ يحمل معرّف الجهاز. وإعادةُ إرسال المعرّف نفسه تصحيحٌ لا منحٌ ثانٍ.
     *
     * @return array{0: StudentBadge, 1: bool}
     */
    private function resolve(Student $student, ?string $uuid): array
    {
        if (blank($uuid)) {
            return [new StudentBadge, true];
        }

        $award = StudentBadge::withTrashed()->where('uuid', $uuid)->first();

        // 🔒 المعرّفُ يأتي من الجهاز: معرّفٌ لسجلّ طالبٍ آخر — ولو في معهدٍ آخر — لا يُكتب فوقه.
        if ($award !== null && $award->student_id !== $student->id) {
            throw new RuntimeException('هذا المعرّف لسجلِّ طالبٍ آخر.');
        }

        if ($award !== null) {
            $restored = $award->trashed();

            if ($restored) {
                $award->restore();
            }

            return [$award, $restored];
        }

        $fresh = new StudentBadge;
        $fresh->uuid = $uuid;

        return [$fresh, true];
    }
}
