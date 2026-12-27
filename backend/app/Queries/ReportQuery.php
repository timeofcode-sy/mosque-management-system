<?php

namespace App\Queries;

use App\Enums\EnrollmentStatus;
use App\Enums\NotePolarity;
use App\Enums\RecitationGrade;
use App\Models\Attendance;
use App\Models\CircleDailyStat;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Models\MemorizationLog;
use App\Support\AttendanceRate;
use App\Support\DateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * 🔄 1.1.0 — التقريرُ المخصّص: محرّكٌ واحد للّوحة وبرنامج الإدارة (`GET /admin/reports`).
 *
 * معاييرُه: الكيان (طالب · حلقة) × النوع (الحضور · النقاط · الأدب · التسميع) × المدى (`DateRange`) × الترتيب
 * (تصاعدي · تنازلي) × التجميع (المعهد كلّه · كل حلقة على حدة)، ومرشّحا الدوام والحلقة. ويعيد **الصفوفَ كلَّها**
 * بأعمدةِ نوعه — لا رأسَ القائمة وذيلَها كشاشة الإحصائيات — فيُطبع كما يُعرض.
 *
 * والطلابُ طلابُ الدورة الجارية النشطون، وكلٌّ في حلقته اليوم: المنقولُ يُعدّ في حلقته الجديدة، وما سجّله في
 * القديمة قبل نقله يبقى له لا لها.
 */
class ReportQuery
{
    public const ENTITY_STUDENTS = 'students';

    public const ENTITY_CIRCLES = 'circles';

    public const TYPE_ATTENDANCE = 'attendance';

    public const TYPE_POINTS = 'points';

    public const TYPE_MANNERS = 'manners';

    public const TYPE_RECITATION = 'recitation';

    public const GROUP_INSTITUTE = 'institute';

    public const GROUP_CIRCLE = 'circle';

    public function __construct(private readonly StudentPointsQuery $points) {}

    /**
     * @return array<string, string>
     */
    public static function entities(): array
    {
        return [self::ENTITY_STUDENTS => 'الطلاب', self::ENTITY_CIRCLES => 'الحلقات'];
    }

    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            self::TYPE_ATTENDANCE => 'الحضور',
            self::TYPE_POINTS => 'النقاط',
            self::TYPE_MANNERS => 'الأدب',
            self::TYPE_RECITATION => 'التسميع',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function groupings(): array
    {
        return [self::GROUP_INSTITUTE => 'المعهد كلّه', self::GROUP_CIRCLE => 'كل حلقة على حدة'];
    }

    /**
     * @return array<string, string>
     */
    public static function sorts(): array
    {
        return ['desc' => 'تنازلي', 'asc' => 'تصاعدي'];
    }

    /**
     * أعمدةُ كل نوع بترتيبها، وآخرُها عمودُ الترتيب.
     *
     * @return array<int, array{key: string, label: string, unit?: string}>
     */
    public static function columns(string $type): array
    {
        return match ($type) {
            self::TYPE_POINTS => [
                ['key' => 'quran', 'label' => 'القرآن'],
                ['key' => 'hadith', 'label' => 'الحديث'],
                ['key' => 'mutun', 'label' => 'المتون'],
                ['key' => 'attendance', 'label' => 'الحضور'],
                ['key' => 'manual', 'label' => 'يدوية'],
                // م.10.2 — المصدرُ السادس.
                ['key' => 'library', 'label' => 'المكتبة'],
                ['key' => 'total', 'label' => 'المجموع'],
            ],
            self::TYPE_MANNERS => [
                ['key' => 'positive', 'label' => 'إيجابية'],
                ['key' => 'negative', 'label' => 'سلبية'],
                ['key' => 'net', 'label' => 'الصافي'],
            ],
            self::TYPE_RECITATION => [
                ['key' => 'records', 'label' => 'مرّات التسميع'],
                ['key' => RecitationGrade::Excellent->value, 'label' => RecitationGrade::Excellent->label()],
                ['key' => RecitationGrade::VeryGood->value, 'label' => RecitationGrade::VeryGood->label()],
                ['key' => RecitationGrade::Good->value, 'label' => RecitationGrade::Good->label()],
                ['key' => 'lines', 'label' => 'الأسطر الجديدة'],
            ],
            default => [
                ['key' => 'present', 'label' => 'حاضر'],
                ['key' => 'late', 'label' => 'متأخّر'],
                ['key' => 'excused', 'label' => 'بعذر'],
                ['key' => 'absent', 'label' => 'غائب'],
                ['key' => 'rate', 'label' => 'نسبة الحضور', 'unit' => '%'],
            ],
        };
    }

    /**
     * @param  array{entity?: string, type?: string, sort?: string, group?: string, shift_id?: ?int, course_circle_id?: ?int, only?: array<int, int>|null}  $criteria
     * @return array{
     *     entity: string, type: string, sort: string, group: string,
     *     from: string, to: string, range: string,
     *     columns: array<int, array{key: string, label: string, unit?: string}>,
     *     sort_key: string,
     *     groups: array<int, array{title: string, shift: ?string, rows: array<int, array{name: string, circle: ?string, shift: ?string, values: array<string, float|int>}>}>
     * }
     */
    public function run(?Course $course, DateRange $range, array $criteria): array
    {
        $entity = in_array($criteria['entity'] ?? null, array_keys(self::entities()), true) ? $criteria['entity'] : self::ENTITY_STUDENTS;
        $type = in_array($criteria['type'] ?? null, array_keys(self::types()), true) ? $criteria['type'] : self::TYPE_ATTENDANCE;
        $sort = ($criteria['sort'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        // الحلقاتُ صفوفٌ لا مجموعات: تقريرُ الحلقات يجمع المعهدَ كلَّه وحده.
        $group = $entity === self::ENTITY_STUDENTS && ($criteria['group'] ?? null) === self::GROUP_CIRCLE
            ? self::GROUP_CIRCLE
            : self::GROUP_INSTITUTE;

        $columns = self::columns($type);
        $sortKey = $columns[array_key_last($columns)]['key'];

        $result = [
            'entity' => $entity, 'type' => $type, 'sort' => $sort, 'group' => $group,
            'from' => $range->from, 'to' => $range->to, 'range' => $range->key,
            'columns' => $columns, 'sort_key' => $sortKey, 'groups' => [],
        ];

        if ($course === null) {
            return $result;
        }

        $courseCircles = $course->courseCircles()
            ->with('circle', 'shift')
            ->when($criteria['shift_id'] ?? null, fn ($query, $shiftId) => $query->where('shift_id', $shiftId))
            ->when($criteria['course_circle_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
            // حلقاتُ الأستاذ وحدها (TeacherCircles::ids).
            ->when(($criteria['only'] ?? null) !== null, fn ($query) => $query->whereKey($criteria['only']))
            ->get()
            ->keyBy('id');

        if ($courseCircles->isEmpty()) {
            return $result;
        }

        $rows = $entity === self::ENTITY_CIRCLES
            ? $this->circleRows($type, $courseCircles, $range)
            : $this->studentRows($type, $courseCircles, $range, $course);

        $sorted = fn (Collection $rows): array => $rows
            ->sortBy([
                fn (array $a, array $b) => $sort === 'asc'
                    ? $a['values'][$sortKey] <=> $b['values'][$sortKey]
                    : $b['values'][$sortKey] <=> $a['values'][$sortKey],
                fn (array $a, array $b) => strcmp($a['name'], $b['name']),
            ])
            ->values()
            ->all();

        if ($group === self::GROUP_CIRCLE) {
            // حلقةً حلقة بترتيب الدوام ثم الاسم، كما في ترتيب الحلقات.
            $result['groups'] = $courseCircles
                ->sortBy(fn (CourseCircle $courseCircle) => [(int) $courseCircle->shift?->sort_order, $courseCircle->circle->name])
                ->map(fn (CourseCircle $courseCircle) => [
                    'title' => $courseCircle->circle->name,
                    'shift' => $courseCircle->shift?->name,
                    'rows' => $sorted($rows->where('course_circle_id', $courseCircle->id)),
                ])
                ->filter(fn (array $group) => $group['rows'] !== [])
                ->values()
                ->all();
        } else {
            $result['groups'] = [[
                'title' => self::groupings()[self::GROUP_INSTITUTE],
                'shift' => null,
                'rows' => $sorted($rows),
            ]];
        }

        // معرّفُ الحلقة الداخلي لا يخرج في الحمولة.
        foreach ($result['groups'] as &$section) {
            $section['rows'] = array_map(fn (array $row) => collect($row)->except('course_circle_id')->all(), $section['rows']);
        }

        return $result;
    }

    // ------------------------------------------------------------------ الطلاب

    /**
     * @param  Collection<int, CourseCircle>  $courseCircles
     * @return Collection<int, array{name: string, circle: string, shift: ?string, course_circle_id: int, values: array<string, float|int>}>
     */
    private function studentRows(string $type, Collection $courseCircles, DateRange $range, Course $course): Collection
    {
        $enrollments = Enrollment::query()
            ->where('status', EnrollmentStatus::Active)
            ->whereIn('course_circle_id', $courseCircles->keys())
            ->with('student:id,first_name,father_name,family_name')
            ->get()
            ->filter(fn (Enrollment $enrollment) => $enrollment->student !== null)
            ->unique('student_id');

        if ($enrollments->isEmpty()) {
            return new Collection;
        }

        $ids = $enrollments->pluck('student_id')->all();

        $values = match ($type) {
            self::TYPE_POINTS => $this->points->forStudents($ids, $range->from, $range->to, $course->institute)->all(),
            self::TYPE_MANNERS => $this->manners($this->attendanceRows($range)->whereIn('attendances.student_id', $ids), 'attendances.student_id'),
            self::TYPE_RECITATION => $this->recitation(MemorizationLog::query()->whereIn('student_id', $ids), 'student_id', $range),
            default => $this->attendance($this->attendanceRows($range)->whereIn('attendances.student_id', $ids), 'attendances.student_id'),
        };

        $empty = $this->emptyValues($type);

        return $enrollments->map(function (Enrollment $enrollment) use ($values, $empty, $courseCircles, $type): array {
            $courseCircle = $courseCircles->get($enrollment->course_circle_id);

            return [
                'name' => $enrollment->student->full_name,
                'circle' => $courseCircle?->circle->name,
                'shift' => $courseCircle?->shift?->name,
                'course_circle_id' => $enrollment->course_circle_id,
                'values' => $this->normalize($type, [...$empty, ...($values[$enrollment->student_id] ?? [])]),
            ];
        })->values();
    }

    // ------------------------------------------------------------------ الحلقات

    /**
     * @param  Collection<int, CourseCircle>  $courseCircles
     * @return Collection<int, array{name: string, circle: string, shift: ?string, course_circle_id: int, values: array<string, float|int>}>
     */
    private function circleRows(string $type, Collection $courseCircles, DateRange $range): Collection
    {
        $ids = $courseCircles->keys()->all();

        $values = match ($type) {
            self::TYPE_POINTS => $courseCircles->mapWithKeys(function (CourseCircle $courseCircle) use ($range): array {
                $rows = $this->points->forCircle($courseCircle, $range->from, $range->to);

                return [$courseCircle->id => collect(StudentPointsQuery::EMPTY)
                    ->map(fn ($zero, string $key) => (float) $rows->sum($key))
                    ->all()];
            })->all(),
            self::TYPE_MANNERS => $this->manners($this->attendanceRows($range)->whereIn('attendance_sessions.course_circle_id', $ids), 'attendance_sessions.course_circle_id'),
            self::TYPE_RECITATION => $this->recitation(MemorizationLog::query()->whereIn('course_circle_id', $ids), 'course_circle_id', $range),
            default => $this->circleAttendance($ids, $range),
        };

        $empty = $this->emptyValues($type);

        return $courseCircles->map(fn (CourseCircle $courseCircle) => [
            'name' => $courseCircle->circle->name,
            'circle' => $courseCircle->circle->name,
            'shift' => $courseCircle->shift?->name,
            'course_circle_id' => $courseCircle->id,
            'values' => $this->normalize($type, [...$empty, ...($values[$courseCircle->id] ?? [])]),
        ])->values();
    }

    // ------------------------------------------------------------------ المقاييس

    /**
     * أعدادُ الحالات لكل مفتاح، والنسبةُ بقاعدة `AttendanceRate` (الغائبُ بعذر خارج المقام).
     *
     * @param  Builder<Attendance>  $query
     * @return array<int, array<string, float|int>>
     */
    private function attendance(Builder $query, string $key): array
    {
        $rows = $query
            ->groupBy($key, 'attendances.status')
            ->selectRaw("{$key} as grouping_key, attendances.status, count(*) as aggregate")
            ->toBase()
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->grouping_key][(string) $row->status] = (int) $row->aggregate;
        }

        return array_map(fn (array $byStatus) => $this->withRate([
            'present' => $byStatus['present'] ?? 0,
            'late' => $byStatus['late'] ?? 0,
            'excused' => $byStatus['excused'] ?? 0,
            'absent' => $byStatus['absent'] ?? 0,
        ]), $counts);
    }

    /**
     * حضورُ الحلقة من `circle_daily_stats` المجمّعة سلفاً، كما في الإحصائيات.
     *
     * @param  array<int, int>  $courseCircleIds
     * @return array<int, array<string, float|int>>
     */
    private function circleAttendance(array $courseCircleIds, DateRange $range): array
    {
        return CircleDailyStat::query()
            ->whereIn('course_circle_id', $courseCircleIds)
            ->whereBetween('date', [$range->from, $range->to])
            ->get()
            ->groupBy('course_circle_id')
            ->map(fn (Collection $stats) => $this->withRate([
                'present' => (int) $stats->sum('present'),
                'late' => (int) $stats->sum('late'),
                'excused' => (int) $stats->sum('excused'),
                'absent' => (int) $stats->sum('absent'),
            ]))
            ->all();
    }

    /**
     * @param  array{present: int, late: int, excused: int, absent: int}  $counts
     * @return array<string, float|int>
     */
    private function withRate(array $counts): array
    {
        return [...$counts, 'rate' => AttendanceRate::percent(
            $counts['present'], $counts['late'], $counts['excused'], array_sum($counts),
        )];
    }

    /**
     * @param  Builder<Attendance>  $query
     * @return array<int, array<string, int>>
     */
    private function manners(Builder $query, string $key): array
    {
        $rows = $query
            ->whereNotNull('attendances.note_polarity')
            ->groupBy($key, 'attendances.note_polarity')
            ->selectRaw("{$key} as grouping_key, attendances.note_polarity, count(*) as aggregate")
            ->toBase()
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $bucket = $row->note_polarity === NotePolarity::Negative->value ? 'negative' : 'positive';
            $result[(int) $row->grouping_key][$bucket] = ($result[(int) $row->grouping_key][$bucket] ?? 0) + (int) $row->aggregate;
        }

        return array_map(fn (array $counts) => [
            'positive' => $counts['positive'] ?? 0,
            'negative' => $counts['negative'] ?? 0,
            'net' => ($counts['positive'] ?? 0) - ($counts['negative'] ?? 0),
        ], $result);
    }

    /**
     * @param  Builder<MemorizationLog>  $query
     * @return array<int, array<string, float|int>>
     */
    private function recitation(Builder $query, string $key, DateRange $range): array
    {
        $rows = $query
            ->whereBetween('date', [$range->from, $range->to])
            ->groupBy($key, 'grade')
            ->selectRaw("{$key} as grouping_key, grade, count(*) as records, COALESCE(SUM(new_lines), 0) as new_lines")
            ->toBase()
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $id = (int) $row->grouping_key;
            $result[$id] ??= $this->emptyValues(self::TYPE_RECITATION);
            $result[$id]['records'] += (int) $row->records;
            $result[$id]['lines'] += (float) $row->new_lines;

            if ($row->grade !== null && array_key_exists((string) $row->grade, $result[$id])) {
                $result[$id][(string) $row->grade] += (int) $row->records;
            }
        }

        return $result;
    }

    /**
     * @return Builder<Attendance>
     */
    private function attendanceRows(DateRange $range): Builder
    {
        return Attendance::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendances.attendance_session_id')
            ->whereNull('attendances.deleted_at')
            ->whereNull('attendance_sessions.deleted_at')
            ->whereBetween('attendance_sessions.session_date', [$range->from, $range->to]);
    }

    /**
     * @return array<string, float|int>
     */
    private function emptyValues(string $type): array
    {
        return collect(self::columns($type))->mapWithKeys(fn (array $column) => [$column['key'] => 0])->all();
    }

    /**
     * أعمدةُ النوع وحدها وبترتيبها، والكسورُ بخانتين.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, float|int>
     */
    private function normalize(string $type, array $values): array
    {
        return collect(self::columns($type))
            ->mapWithKeys(function (array $column) use ($values): array {
                $value = $values[$column['key']] ?? 0;

                return [$column['key'] => is_float($value) ? round($value, 2) : (int) $value];
            })
            ->all();
    }
}
