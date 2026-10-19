<?php

namespace App\Queries;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseCircleTeacher;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use App\Support\AttendanceRate;
use Illuminate\Support\Collection;

/**
 * متابعةُ تفقّد الأساتذة على مدى تواريخ — كان يُسجَّل في كل جلسة ولا يُرى مجموعاً في مكان.
 *
 * الأستاذُ مُطالَبٌ بجلسات حلقاته التي فُتحت وهو مسنَدٌ إليها؛ فما لم يُسجَّل حضورُه فيها
 * يُعدّ «بلا تسجيل» لا غياباً — قد يكون المشرف نسي، والفرقُ يُقال لا يُخمَّن.
 */
class TeacherAttendanceQuery
{
    /**
     * @return Collection<int, array{teacher: Teacher, circles: Collection<int, string>, sessions: int, present: int, late: int, absent: int, excused: int, unrecorded: int, late_minutes: int, rate: ?float}>
     */
    public function summary(?Course $course, string $from, string $to, ?int $shiftId = null): Collection
    {
        if ($course === null) {
            return new Collection;
        }

        $assignments = $this->assignments($course, $shiftId);
        $sessions = $this->sessions($assignments, $from, $to);

        $records = TeacherAttendance::query()
            ->whereIn('attendance_session_id', $sessions->pluck('id'))
            ->get()
            ->groupBy('teacher_id');

        return $assignments
            ->groupBy('teacher_id')
            ->map(function (Collection $teacherAssignments) use ($sessions, $records): array {
                $teacher = $teacherAssignments->first()->teacher;
                $expected = $sessions->filter(fn (AttendanceSession $session): bool => $teacherAssignments->contains(
                    fn (CourseCircleTeacher $assignment): bool => $this->covers($assignment, $session),
                ));

                $mine = ($records->get($teacher->id) ?? new Collection)
                    ->whereIn('attendance_session_id', $expected->pluck('id'));

                $counts = [
                    'present' => $mine->where('status', AttendanceStatus::Present)->count(),
                    'late' => $mine->where('status', AttendanceStatus::Late)->count(),
                    'absent' => $mine->where('status', AttendanceStatus::Absent)->count(),
                    'excused' => $mine->where('status', AttendanceStatus::Excused)->count(),
                ];
                $recorded = array_sum($counts);

                return [
                    'teacher' => $teacher,
                    'circles' => $teacherAssignments->map(fn (CourseCircleTeacher $assignment): string => $assignment->courseCircle->circle->name)->unique()->values(),
                    'sessions' => $expected->count(),
                    ...$counts,
                    'unrecorded' => $expected->count() - $recorded,
                    'late_minutes' => (int) $mine->sum('late_minutes'),
                    'rate' => $recorded === 0 ? null : AttendanceRate::percent($counts['present'], $counts['late'], $counts['excused'], $recorded),
                ];
            })
            ->sortBy(fn (array $row): string => $row['teacher']->display_name)
            ->values();
    }

    /**
     * سجلُّ أستاذٍ يوماً بيوم: كل جلسةٍ من جلسات حلقاته في المدى وما سُجِّل له فيها.
     *
     * @return Collection<int, array{date: string, circle: string, status: ?AttendanceStatus, late_minutes: ?int, note: ?string}>
     */
    public function log(Teacher $teacher, ?Course $course, string $from, string $to): Collection
    {
        if ($course === null) {
            return new Collection;
        }

        $assignments = $this->assignments($course)->where('teacher_id', $teacher->id);
        $sessions = $this->sessions($assignments, $from, $to)
            ->filter(fn (AttendanceSession $session): bool => $assignments->contains(
                fn (CourseCircleTeacher $assignment): bool => $this->covers($assignment, $session),
            ));

        $records = TeacherAttendance::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('attendance_session_id', $sessions->pluck('id'))
            ->get()
            ->keyBy('attendance_session_id');

        return $sessions
            ->sortByDesc(fn (AttendanceSession $session): string => $session->session_date->toDateString())
            ->map(fn (AttendanceSession $session): array => [
                'date' => $session->session_date->toDateString(),
                'circle' => $session->courseCircle->circle->name,
                'status' => $records->get($session->id)?->status,
                'late_minutes' => $records->get($session->id)?->late_minutes,
                'note' => $records->get($session->id)?->note,
            ])
            ->values();
    }

    /**
     * @return Collection<int, CourseCircleTeacher>
     */
    private function assignments(Course $course, ?int $shiftId = null): Collection
    {
        return CourseCircleTeacher::query()
            ->whereHas('courseCircle', fn ($query) => $query
                ->where('course_id', $course->id)
                ->when($shiftId !== null, fn ($query) => $query->where('shift_id', $shiftId)))
            ->whereHas('teacher')
            ->with('teacher', 'courseCircle.circle')
            ->get();
    }

    /**
     * @param  Collection<int, CourseCircleTeacher>  $assignments
     * @return Collection<int, AttendanceSession>
     */
    private function sessions(Collection $assignments, string $from, string $to): Collection
    {
        return AttendanceSession::query()
            ->whereIn('course_circle_id', $assignments->pluck('course_circle_id')->unique())
            ->whereDate('session_date', '>=', $from)
            ->whereDate('session_date', '<=', $to)
            ->with('courseCircle.circle')
            ->get();
    }

    /** هل كان الإسنادُ قائماً يومَ الجلسة؟ */
    private function covers(CourseCircleTeacher $assignment, AttendanceSession $session): bool
    {
        $date = $session->session_date->toDateString();

        return $assignment->course_circle_id === $session->course_circle_id
            && ($assignment->joined_on === null || $assignment->joined_on->toDateString() <= $date)
            && ($assignment->left_on === null || $assignment->left_on->toDateString() >= $date);
    }
}
