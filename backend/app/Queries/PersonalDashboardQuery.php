<?php

namespace App\Queries;

use App\Enums\EnrollmentStatus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\Student;
use App\Models\Teacher;
use App\Support\AttendanceRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * الصفحةُ الرئيسية لمن ليس من إدارة المعهد: الطالبُ يرى نفسَه، ووليُّ الأمر أبناءَه، والأستاذُ
 * حلقاتِه — لا أرقامَ المعهد كلِّه. والأرقامُ من الاستعلامات نفسِها التي تقرؤها التطبيقات.
 */
class PersonalDashboardQuery
{
    public function __construct(
        private readonly StudentStandingQuery $standing,
        private readonly StudentProfileQuery $profile,
        private readonly JuzProgressQuery $juz,
    ) {}

    /**
     * @return array{student: Student, circle: ?string, rank: ?int, peers: int, rate: ?float, points: float, attendance: array<string, mixed>, memorized: array<int, int>, current: ?int}
     */
    public function student(Student $student): array
    {
        $standing = $this->standing->for($student);
        $juz = $this->juz->forStudents([$student->id])[$student->id] ?? ['memorized' => [], 'current' => null];

        return [
            'student' => $student,
            'circle' => $standing['circle_name'],
            'rank' => $standing['rank'],
            'peers' => $standing['peers'],
            'rate' => $standing['rate'],
            'points' => $standing['points'],
            'attendance' => $this->profile->attendanceSummary($student),
            'memorized' => $juz['memorized'],
            'current' => $juz['current'],
        ];
    }

    /**
     * حلقاتُ الأستاذ في الدورة الجارية: طلابُها، وجلسةُ اليوم، ونسبةُ حضورها التراكمية.
     *
     * @return Collection<int, array{courseCircle: CourseCircle, students: int, today: ?string, rate: ?float}>
     */
    public function teacherCircles(Teacher $teacher, ?Course $course): Collection
    {
        if ($course === null) {
            return new Collection;
        }

        $today = Carbon::today()->toDateString();

        return CourseCircle::query()
            ->where('course_id', $course->id)
            ->whereHas('courseCircleTeachers', fn ($query) => $query->where('teacher_id', $teacher->id)->whereNull('left_on'))
            ->with('circle', 'shift.days')
            ->withCount(['enrollments as students' => fn ($query) => $query->where('status', EnrollmentStatus::Active)])
            ->get()
            ->sortBy(fn (CourseCircle $courseCircle) => $courseCircle->circle->sort_order)
            ->map(function (CourseCircle $courseCircle) use ($today): array {
                $sessions = AttendanceSession::query()->where('course_circle_id', $courseCircle->id);
                $counts = $courseCircle->attendanceSessions()
                    ->join('attendances', 'attendances.attendance_session_id', '=', 'attendance_sessions.id')
                    // 🔄 1.6.5 — المفصولُ لا يُعدّ في حضور الحلقة.
                    ->whereNotIn('attendances.student_id', Attendance::dismissedStudentIds())
                    ->selectRaw('attendances.status, count(*) as aggregate')
                    ->groupBy('attendances.status')
                    ->pluck('aggregate', 'status');
                $total = (int) $counts->sum();

                return [
                    'courseCircle' => $courseCircle,
                    'students' => (int) $courseCircle->students,
                    // value() على Eloquent يعيد الحالةَ Enum: الصفحةُ تقرأ نصَّها (draft · completed …).
                    'today' => $sessions->whereDate('session_date', $today)->first(['status'])?->status?->value,
                    'rate' => $total === 0 ? null : AttendanceRate::percent(
                        (int) ($counts['present'] ?? 0),
                        (int) ($counts['late'] ?? 0),
                        (int) ($counts['excused'] ?? 0),
                        $total,
                    ),
                ];
            })
            ->values();
    }
}
