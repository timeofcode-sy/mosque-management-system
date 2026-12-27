<?php

namespace App\Support;

use App\Actions\AwardStudentBadge;
use App\Enums\EnrollmentStatus;
use App\Models\CourseCircle;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * حدُّ الأستاذ على القراءة والكتابة في اللوحة ونقاط التقارير: حلقاتُه القائمة وطلابُها وحدهم.
 *
 * كانت الدفعاتُ محروسةً في SyncPush وحدها، فيقرأ الأستاذُ من الموقع حلقاتِ زملائه ويتفقّدها. والحكمُ هنا هو
 * نفسُه هناك (AwardStudentBadge::isTeacherOnly): المشرفُ ومن فوقه بلا حدّ وإن كان أستاذاً أيضاً.
 */
class TeacherCircles
{
    /**
     * معرّفاتُ حلقات الأستاذ القائمة — و`null` لمن لا حدَّ عليه.
     *
     * @return array<int, int>|null
     */
    public static function ids(?User $user = null): ?array
    {
        $user ??= Auth::user();

        if ($user === null || ! AwardStudentBadge::isTeacherOnly($user)) {
            return null;
        }

        return $user->teacher->courseCircles()
            ->wherePivotNull('left_on')
            ->pluck('course_circles.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * يحصر استعلامَ الطلاب بالمسجَّلين الآن في هذه الحلقات — و`null` لا يحصر شيئاً.
     *
     * @param  Builder<Student>  $students
     * @param  array<int, int>|null  $courseCircleIds
     * @return Builder<Student>
     */
    public static function constrain(Builder $students, ?array $courseCircleIds): Builder
    {
        return $courseCircleIds === null ? $students : $students->whereHas('enrollments', fn (Builder $query) => $query
            ->where('status', EnrollmentStatus::Active)
            ->whereIn('course_circle_id', $courseCircleIds));
    }

    /**
     * 403 لحلقةٍ ليست من حلقات الأستاذ.
     */
    public static function ensureCircle(CourseCircle $courseCircle): void
    {
        $ids = self::ids();

        abort_unless($ids === null || in_array($courseCircle->id, $ids, true), 403, 'هذه الحلقةُ ليست من حلقاتك.');
    }

    /**
     * 403 لطالبٍ ليس في حلقات الأستاذ.
     */
    public static function ensureStudent(Student $student): void
    {
        $user = Auth::user();

        abort_unless(
            $user === null || ! AwardStudentBadge::isTeacherOnly($user) || AwardStudentBadge::teaches($user, $student),
            403,
            'هذا الطالبُ ليس في حلقاتك.',
        );
    }
}
