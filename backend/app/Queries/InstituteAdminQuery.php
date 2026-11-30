<?php

namespace App\Queries;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\CircleDailyStat;
use App\Models\Course;
use App\Models\Institute;
use App\Models\LibraryChallengeCompletion;
use App\Models\LibraryLoan;
use App\Models\MemorizationLog;
use App\Models\StudentCurriculumProgress;
use App\Models\StudentPoint;
use App\Support\AttendanceRate;
use App\Support\DateRange;
use App\Support\InstituteDatabase;
use App\Support\LibrarySettings;
use App\Support\PointsSettings;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * قائمة المعاهد ولوحة مقارنتها — للمشرف الأعلى والمبرمج.
 *
 * ⚠️ كل استعلامات هذا الصنف **تتجاوز نطاق المعهد الحالي عمداً**، وهو الوحيد في
 * المشروع الذي يفعل ذلك. المشروع لا يستعمل global scopes (كل استعلام يفلتر
 * institute_id بيده)، فلا شيء يمنع التجاوز تقنياً — ولذلك بالضبط يلزم التنبيه:
 * لا يُنسخ هذا النمط إلى استعلام يجب أن يبقى محصوراً بمعهد واحد.
 *
 * ولذلك أيضاً تُبنى المجاميع باستعلامات مجمّعة تغطّي كل المعاهد دفعةً واحدة، لا
 * بحلقة على المعاهد: خمسة استعلامات مهما بلغ عددها.
 */
class InstituteAdminQuery
{
    /**
     * @return LengthAwarePaginator<int, Institute>
     */
    public function list(string $search = '', int $perPage = 20): LengthAwarePaginator
    {
        $query = Institute::query()
            ->when($search !== '', fn ($query) => $query->where(
                fn ($inner) => $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('short_name', 'like', "%{$search}%"),
            ))
            ->orderByDesc('is_active')
            ->orderBy('name');

        if (! InstituteDatabase::isPerInstitute()) {
            return $query->withCount(['circles', 'students', 'teachers'])->with(['courses' => $this->currentCourse(...)])->paginate($perPage);
        }

        // ✅ 2026-11-30 — في `per_institute` كانت الأعدادُ والدورةُ الجارية تُقرأ من المركزية فتظهر أصفاراً لكل معهد:
        // يُعدّ كلُّ معهدٍ في ملفّه، والصفحةُ عشرون معهداً على الأكثر.
        $page = $query->paginate($perPage);
        $page->setCollection($page->getCollection()->map(fn (Institute $institute): Institute => $this->countedInItsFile(
            $institute,
            fn (Institute $counted): Institute => $counted->load(['courses' => $this->currentCourse(...)]),
        )));

        return $page;
    }

    /**
     * @param  Builder<Course>|HasMany<Course, Institute>  $query
     */
    private function currentCourse($query): void
    {
        $query->where('is_current', true);
    }

    /**
     * المعهدُ بأعداد حلقاته وطلابه وأساتذته من ملفّه — وبأصفارٍ إن لم يكن له ملفٌّ بعد، فلا تسقط الصفحة.
     *
     * @param  (Closure(Institute): Institute)|null  $then  ما يُقرأ معه من ملفّه نفسه
     */
    private function countedInItsFile(Institute $institute, ?Closure $then = null): Institute
    {
        $databases = app(InstituteDatabase::class);

        if (! is_file($databases->path($institute))) {
            return $institute
                ->forceFill(['circles_count' => 0, 'students_count' => 0, 'teachers_count' => 0])
                ->setRelation('courses', (new Course)->newCollection());
        }

        return $databases->run($institute, function () use ($institute, $then): Institute {
            $counted = Institute::query()->whereKey($institute->id)->withCount(['circles', 'students', 'teachers'])->sole();

            return $then === null ? $counted : $then($counted);
        });
    }

    /**
     * لوحة المقارنة: صفٌّ لكل معهد ومجاميعُ فوقها.
     *
     * @param  array<int, int>|null  $instituteIds  المعاهد المعروضة — كلُّها إن كان null (المشرف الأعلى)
     * @return array{
     *     rows: Collection<int, array{institute: Institute, students: int, circles: int, teachers: int, sessions: int, rate: float, points: float}>,
     *     totals: array{institutes: int, students: int, circles: int, teachers: int, rate: float}
     * }
     */
    public function overview(DateRange $range, ?array $instituteIds = null): array
    {
        if (InstituteDatabase::isPerInstitute()) {
            [$institutes, $attendance, $points] = $this->acrossFiles($range, $instituteIds);
        } else {
            $institutes = Institute::query()
                ->when($instituteIds !== null, fn ($query) => $query->whereIn('id', $instituteIds))
                ->withCount(['circles', 'students', 'teachers'])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get();

            // المجاميعُ تُقرأ لكل المعاهد ثم تُقصَر على المعروضة، فلا يتسرّب إلى «متوسّط الحضور» معهدٌ لا يراه صاحبُ اللوحة.
            $attendance = array_intersect_key($this->attendanceByInstitute($range), $institutes->keyBy('id')->all());
            $points = $this->pointsByInstitute($institutes, $range);
        }

        $rows = $institutes->map(function (Institute $institute) use ($attendance, $points): array {
            $counts = $attendance[$institute->id] ?? ['present' => 0, 'late' => 0, 'excused' => 0, 'total' => 0, 'sessions' => 0];

            return [
                'institute' => $institute,
                'students' => (int) $institute->students_count,
                'circles' => (int) $institute->circles_count,
                'teachers' => (int) $institute->teachers_count,
                'sessions' => (int) $counts['sessions'],
                'rate' => AttendanceRate::of($counts),
                'points' => round((float) ($points[$institute->id] ?? 0.0), 2),
            ];
        });

        return [
            'rows' => $rows,
            'totals' => [
                'institutes' => $institutes->where('is_active', true)->count(),
                'students' => (int) $institutes->sum('students_count'),
                'circles' => (int) $institutes->sum('circles_count'),
                'teachers' => (int) $institutes->sum('teachers_count'),
                'rate' => AttendanceRate::of([
                    'present' => (int) collect($attendance)->sum('present'),
                    'late' => (int) collect($attendance)->sum('late'),
                    'excused' => (int) collect($attendance)->sum('excused'),
                    'total' => (int) collect($attendance)->sum('total'),
                ]),
            ],
        ];
    }

    /**
     * ✅ م.11.2c — في `per_institute` لا يجمع استعلامٌ واحد المعاهدَ: لكلٍّ ملفُّه، فيُعدّ كلُّ معهدٍ في ملفّه بالاستعلامات
     * نفسها. ومعهدٌ بلا ملفٍّ يظهر بأصفار لا يُسقط الصفحة.
     *
     * @param  array<int, int>|null  $instituteIds
     * @return array{0: Collection<int, Institute>, 1: array<int, array<string, int>>, 2: array<int, float>}
     */
    private function acrossFiles(DateRange $range, ?array $instituteIds): array
    {
        $attendance = [];
        $points = [];

        $institutes = Institute::query()
            ->when($instituteIds !== null, fn ($query) => $query->whereIn('id', $instituteIds))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(function (Institute $institute) use ($range, &$attendance, &$points): Institute {
                return $this->countedInItsFile($institute, function (Institute $counted) use ($range, &$attendance, &$points): Institute {
                    $attendance += array_intersect_key($this->attendanceByInstitute($range), [$counted->id => true]);
                    $points += $this->pointsByInstitute($counted->newCollection([$counted]), $range);

                    return $counted;
                });
            });

        return [$institutes, $attendance, $points];
    }

    /**
     * نسبة الحضور لكل معهد من الإحصاء اليومي المجمّع مسبقاً — استعلام واحد لكل المعاهد.
     *
     * @return array<int, array{present: int, late: int, excused: int, total: int, sessions: int}>
     */
    private function attendanceByInstitute(DateRange $range): array
    {
        $rows = CircleDailyStat::query()
            ->join('course_circles', 'course_circles.id', '=', 'circle_daily_stats.course_circle_id')
            ->join('courses', 'courses.id', '=', 'course_circles.course_id')
            ->whereBetween('circle_daily_stats.date', [$range->from, $range->to])
            ->groupBy('courses.institute_id')
            ->selectRaw('courses.institute_id, SUM(circle_daily_stats.present) as present, SUM(circle_daily_stats.late) as late, SUM(circle_daily_stats.excused) as excused, SUM(circle_daily_stats.total) as total, COUNT(*) as sessions')
            ->toBase()
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->institute_id] = [
                'present' => (int) $row->present,
                'late' => (int) $row->late,
                'excused' => (int) $row->excused,
                'total' => (int) $row->total,
                'sessions' => (int) $row->sessions,
            ];
        }

        return $counts;
    }

    /**
     * مجموع نقاط كل معهد ضمن المدى: التسميع + بنود المناهج + التقديرية + الحضور المشتقّ.
     *
     * أربعة استعلامات مجمّعة مهما بلغ عدد المعاهد — ونقاط الحضور وحدها تحتاج إعدادات
     * كل معهد، فهي تُطبَّق على صفوف مجمّعة بـ (معهد، حالة) لا صفاً صفاً.
     *
     * @param  Collection<int, Institute>  $institutes
     * @return array<int, float>
     */
    private function pointsByInstitute(Collection $institutes, DateRange $range): array
    {
        $points = [];

        $add = function (array $rows) use (&$points): void {
            foreach ($rows as $instituteId => $value) {
                $points[(int) $instituteId] = ($points[(int) $instituteId] ?? 0.0) + (float) $value;
            }
        };

        $add(MemorizationLog::query()
            ->join('students', 'students.id', '=', 'memorization_logs.student_id')
            ->whereNull('memorization_logs.deleted_at')
            ->whereBetween('memorization_logs.date', [$range->from, $range->to])
            ->groupBy('students.institute_id')
            ->selectRaw('students.institute_id, SUM(memorization_logs.points) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'institute_id')
            ->all());

        $add(StudentCurriculumProgress::query()
            ->join('students', 'students.id', '=', 'student_curriculum_progress.student_id')
            ->whereNull('student_curriculum_progress.deleted_at')
            ->whereBetween('student_curriculum_progress.achieved_on', [$range->from, $range->to])
            ->groupBy('students.institute_id')
            ->selectRaw('students.institute_id, SUM(student_curriculum_progress.points) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'institute_id')
            ->all());

        $add(StudentPoint::query()
            ->join('students', 'students.id', '=', 'student_points.student_id')
            ->whereBetween('student_points.awarded_on', [$range->from, $range->to])
            ->groupBy('students.institute_id')
            ->selectRaw('students.institute_id, SUM(student_points.points) as aggregate')
            ->toBase()
            ->pluck('aggregate', 'institute_id')
            ->all());

        // م.10.2 — المصدرُ السادس: نقاطُ الإرجاع ومكافآتُ التحدّيات، لمعهدٍ يحسبها في المجموع.
        $countsLibrary = $institutes
            ->filter(fn (Institute $institute): bool => LibrarySettings::for($institute)->countInTotal())
            ->modelKeys();

        if ($countsLibrary !== []) {
            $add(LibraryLoan::query()
                ->join('students', 'students.id', '=', 'library_loans.student_id')
                ->whereIn('students.institute_id', $countsLibrary)
                ->whereNotNull('library_loans.returned_on')
                ->whereBetween('library_loans.returned_on', [$range->from, $range->to])
                ->groupBy('students.institute_id')
                ->selectRaw('students.institute_id, SUM(library_loans.points) as aggregate')
                ->toBase()
                ->pluck('aggregate', 'institute_id')
                ->all());

            $add(LibraryChallengeCompletion::query()
                ->join('students', 'students.id', '=', 'library_challenge_completions.student_id')
                ->whereIn('students.institute_id', $countsLibrary)
                ->whereBetween('library_challenge_completions.completed_on', [$range->from, $range->to])
                ->groupBy('students.institute_id')
                ->selectRaw('students.institute_id, SUM(library_challenge_completions.points) as aggregate')
                ->toBase()
                ->pluck('aggregate', 'institute_id')
                ->all());
        }

        $settings = $institutes->mapWithKeys(fn (Institute $institute) => [$institute->id => PointsSettings::for($institute)]);

        $attendanceRows = Attendance::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendances.attendance_session_id')
            ->join('students', 'students.id', '=', 'attendances.student_id')
            ->whereNull('attendances.deleted_at')
            ->whereBetween('attendance_sessions.session_date', [$range->from, $range->to])
            ->groupBy('students.institute_id', 'attendances.status')
            ->selectRaw('students.institute_id, attendances.status, COUNT(*) as aggregate')
            ->toBase()
            ->get();

        foreach ($attendanceRows as $row) {
            $status = AttendanceStatus::tryFrom((string) $row->status);
            $instituteSettings = $settings->get((int) $row->institute_id);

            if ($status === null || $instituteSettings === null) {
                continue;
            }

            $points[(int) $row->institute_id] = ($points[(int) $row->institute_id] ?? 0.0)
                + $instituteSettings->attendance($status) * (int) $row->aggregate;
        }

        return $points;
    }
}
