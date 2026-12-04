<?php

namespace App\Actions;

use App\Enums\AttendanceStatus;
use App\Enums\SessionStatus;
use App\Enums\Weekday;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\CircleCumulativeStat;
use App\Models\CircleDailyStat;
use App\Models\CourseCircle;
use App\Models\MemorizationLog;
use App\Queries\AttendanceSessionQuery;
use App\Queries\StudentPointsQuery;
use App\Support\HijriDate;
use App\Support\ShiftSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * تجميع تقرير يوم واحد لحلقة واحدة: القوائم، والنسبة، والترتيب في الدوام.
 *
 * مخرجه واحد تستهلكه ثلاث جهات — الشاشة، وقالب التقرير النصّي، وصفحة الطباعة/الـ PDF —
 * حتى لا تتفرّق الأرقام بين ثلاث حسابات متشابهة.
 */
class BuildCircleDailyReport
{
    public function __construct(
        private readonly StudentPointsQuery $points,
        private readonly AttendanceSessionQuery $sessions,
    ) {}

    /**
     * `recitations` و`points` مفهرسان بمعرّف الطالب: ما سُمِّع في الجلسة، ومجموع نقاط يومه.
     *
     * @return array{
     *     courseCircle: CourseCircle,
     *     session: AttendanceSession|null,
     *     daily: CircleDailyStat|null,
     *     cumulative: CircleCumulativeStat|null,
     *     lists: array<string, array<int, string>>,
     *     recitations: array<int, array<int, string>>,
     *     points: array<int, float>,
     *     variables: array<string, string>
     * }
     */
    public function handle(CourseCircle $courseCircle, string $date): array
    {
        $courseCircle->loadMissing('circle', 'course.institute', 'shift');

        $session = $courseCircle->attendanceSessions()
            ->whereDate('session_date', $date)
            // 🔄 1.6.5 — المفصولُ لا يُعدّ في حضور الحلقة.
            ->with(['attendances' => fn ($query) => $query->countedInCircle()->with('student')])
            ->first();

        $daily = CircleDailyStat::query()
            ->where('course_circle_id', $courseCircle->id)
            ->whereDate('date', $date)
            ->first();

        $cumulative = CircleCumulativeStat::query()
            ->where('course_circle_id', $courseCircle->id)
            ->whereDate('as_of_date', '<=', $date)
            ->orderByDesc('as_of_date')
            ->first();

        $lists = $this->lists($session);

        return [
            'courseCircle' => $courseCircle,
            'session' => $session,
            'daily' => $daily,
            'cumulative' => $cumulative,
            'lists' => $lists,
            'recitations' => $this->recitations($session),
            'points' => $this->pointsOf($courseCircle, $session, $date),
            'variables' => $this->variables($courseCircle, $date, $daily, $cumulative, $lists),
        ];
    }

    /**
     * سطرٌ لكل تسميع: نوعه ومداه — «حفظ: النبأ 1–40».
     *
     * @return array<int, array<int, string>>
     */
    private function recitations(?AttendanceSession $session): array
    {
        if ($session === null) {
            return [];
        }

        return MemorizationLog::query()
            ->where('attendance_session_id', $session->id)
            ->orderBy('id')
            ->with('curriculumItem.curriculum')
            ->get()
            ->groupBy('student_id')
            ->map(fn (Collection $logs) => $logs->map(fn (MemorizationLog $log) => $this->label($log).': '.$log->rangeLabel())->all())
            ->all();
    }

    /**
     * عنوانُ السطر: نوعُ التسميع القرآني (حفظ أو تلاوة)، أو قسمُه إن كان حديثاً أو متناً.
     */
    private function label(MemorizationLog $log): string
    {
        return $log->curriculumItem?->recitationType()?->recitationLabel() ?? $log->type->label();
    }

    /**
     * مجموع نقاط كل طالبٍ في يوم الجلسة — بقاعدة تقرير النقاط نفسها فلا يختلف رقمٌ بين التقريرين.
     *
     * @return array<int, float>
     */
    private function pointsOf(CourseCircle $courseCircle, ?AttendanceSession $session, string $date): array
    {
        if ($session === null) {
            return [];
        }

        return $this->points
            ->forStudents($session->attendances->pluck('student_id')->unique()->values()->all(), $date, $date, $courseCircle->course->institute)
            ->map(fn (array $row) => $row['total'])
            ->all();
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function lists(?AttendanceSession $session): array
    {
        $empty = ['present' => [], 'absent' => [], 'late' => [], 'excused' => []];

        if ($session === null) {
            return $empty;
        }

        /** @var Collection<int, Attendance> $attendances */
        $attendances = $session->attendances;

        foreach (AttendanceStatus::cases() as $status) {
            $empty[$status->value] = $attendances
                ->where('status', $status)
                ->map(fn ($attendance) => $attendance->student->full_name)
                ->sort()
                ->values()
                ->all();
        }

        return $empty;
    }

    /**
     * متغيّرات قوالب التقارير — تُستبدل حرفياً في نصّ القالب.
     *
     * @param  array<string, array<int, string>>  $lists
     * @return array<string, string>
     */
    private function variables(
        CourseCircle $courseCircle,
        string $date,
        ?CircleDailyStat $daily,
        ?CircleCumulativeStat $cumulative,
        array $lists,
    ): array {
        $carbon = Carbon::parse($date);

        return [
            'institute_name' => (string) $courseCircle->course->institute?->name,
            'course_name' => (string) $courseCircle->course->name,
            'circle_name' => (string) $courseCircle->circle->name,
            'shift_name' => (string) $courseCircle->shift->name,
            // وقتُ الدوام **ذلك اليوم** — يتبدّل مع المواقيت في الدوام المربوط بالصلاة.
            'shift_time' => ShiftSchedule::startsOn($courseCircle->shift, $carbon).' – '.ShiftSchedule::endsOn($courseCircle->shift, $carbon),
            'room' => (string) ($courseCircle->room ?: '—'),
            // أساتذةُ **ذلك اليوم**: من أُسند بعده أو انتهى إسنادُه قبله ليس أستاذَ تقريره.
            'teacher_names' => $this->sessions->assignedTeachers($courseCircle, $carbon->toDateString())->pluck('display_name')->join('، ') ?: '—',
            'date' => $carbon->toDateString(),
            'date_hijri' => HijriDate::long($carbon) ?? '—',
            'weekday' => Weekday::from($carbon->dayOfWeek)->label(),
            'present' => (string) ($daily?->present ?? count($lists['present'])),
            'absent' => (string) ($daily?->absent ?? count($lists['absent'])),
            'late' => (string) ($daily?->late ?? count($lists['late'])),
            'excused' => (string) ($daily?->excused ?? count($lists['excused'])),
            'total' => (string) ($daily?->total ?? array_sum(array_map('count', $lists))),
            'rate' => $daily ? rtrim(rtrim(number_format((float) $daily->attendance_rate, 2, '.', ''), '0'), '.').'%' : '—',
            'daily_rank' => (string) ($daily?->daily_rank_in_shift ?? '—'),
            'overall_rank' => (string) ($cumulative?->overall_rank_in_shift ?? '—'),
            'sessions_count' => (string) ($cumulative?->sessions_count ?? 0),
            'overall_rate' => $cumulative ? rtrim(rtrim(number_format((float) $cumulative->attendance_rate, 2, '.', ''), '0'), '.').'%' : '—',
            'present_list' => $lists['present'] === [] ? '—' : implode('، ', $lists['present']),
            'absent_list' => $lists['absent'] === [] ? '—' : implode('، ', $lists['absent']),
            'late_list' => $lists['late'] === [] ? '—' : implode('، ', $lists['late']),
            'excused_list' => $lists['excused'] === [] ? '—' : implode('، ', $lists['excused']),
            'session_status' => $courseCircle->attendanceSessions()->whereDate('session_date', $date)->first(['status'])?->status?->value ?? SessionStatus::Draft->value,
        ];
    }
}
