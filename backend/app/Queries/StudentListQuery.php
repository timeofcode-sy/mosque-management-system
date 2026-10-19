<?php

namespace App\Queries;

use App\Enums\AttendanceStatus;
use App\Enums\CurriculumType;
use App\Enums\CustomFieldType;
use App\Enums\EnrollmentStatus;
use App\Enums\ProgressStatus;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseCircle;
use App\Models\CustomField;
use App\Models\Institute;
use App\Models\PersonalTrait;
use App\Models\Student;
use App\Support\ArabicSearch;
use App\Support\AttendanceRate;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * قائمة الطلاب: بحثٌ عربيٌّ متسامح (App\Support\ArabicSearch) مرتَّبٌ بالأقرب، وتصفيةٌ بمعلومات الطالب
 * نفسه: الحالة والحلقة (أو بلا حلقة)، والجنس والصف وسنة الولادة، والأب المتوفى، والعنوان، والواصفات
 * (كالسكن)، وعدد الأجزاء المحفوظة — ومعها الصفةُ الشخصية، وبنودُ الحديث والمتون المحفوظة، ونقاطُ الدورة
 * الجارية ونسبةُ الحضور بحدٍّ أدنى وأعلى.
 *
 * ما تحسمه القاعدة يُحسم فيها؛ والبحثُ والعنوانُ والواصفاتُ تُحسم بعد التحميل لأن مطابقتها عربيةٌ
 * متسامحة لا LIKE — وطلابُ معهدٍ واحد مئاتٌ لا ملايين.
 */
class StudentListQuery
{
    public const NO_CIRCLE = 'none';

    /**
     * @param  array<string, mixed>  $filters  status · circle · gender · grade · born_from · born_to · father · address · juz_min · juz_max · hadith_min · mutun_min · trait · points_min · points_max · points_from · points_to · rate_min · rate_max · fields[معرّف الواصفة]
     * @return array{page: LengthAwarePaginator<int, Student>, approximate: bool, total: int}
     */
    public function search(?Institute $institute, string $search = '', array $filters = [], int $perPage = 20, ?int $page = null): array
    {
        $students = $this->filtered($institute, $filters);
        $approximate = false;

        if (ArabicSearch::words($search) !== []) {
            $scored = $students->map(fn (Student $student) => [
                'student' => $student,
                ...ArabicSearch::match($search, $this->searchable($student)),
            ]);

            $exact = $scored->where('complete', true);

            // لا تطابقَ تامّاً: أقربُ النتائج، ويُقال ذلك في الصفحة.
            if ($exact->isEmpty()) {
                $exact = $scored->where('score', '>', 0.3);
                $approximate = $exact->isNotEmpty();
            }

            $students = $exact
                ->sortBy([['score', 'desc'], [fn (array $a, array $b) => $this->name($a['student']) <=> $this->name($b['student'])]])
                ->pluck('student')
                ->values();
        }

        $page ??= Paginator::resolveCurrentPage();

        return [
            'page' => new LengthAwarePaginator(
                $students->forPage($page, $perPage)->values(),
                $students->count(),
                $perPage,
                $page,
                ['path' => Paginator::resolveCurrentPath()],
            ),
            'approximate' => $approximate,
            'total' => $students->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Student>
     */
    private function filtered(?Institute $institute, array $filters): Collection
    {
        $circle = (string) ($filters['circle'] ?? '');

        $students = Student::query()
            ->where('institute_id', $institute?->id)
            ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('status', $filters['status']))
            ->when(filled($filters['gender'] ?? null), fn ($query) => $query->where('gender', $filters['gender']))
            ->when(filled($filters['grade'] ?? null), fn ($query) => $query->where('grade_level', $filters['grade']))
            ->when(filled($filters['born_from'] ?? null), fn ($query) => $query->whereDate('birth_date', '>=', "{$filters['born_from']}-01-01"))
            ->when(filled($filters['born_to'] ?? null), fn ($query) => $query->whereDate('birth_date', '<=', "{$filters['born_to']}-12-31"))
            ->when($circle === self::NO_CIRCLE, fn ($query) => $query->whereDoesntHave('enrollments', fn ($inner) => $inner
                ->where('status', EnrollmentStatus::Active)))
            ->when($circle !== '' && $circle !== self::NO_CIRCLE, fn ($query) => $query->whereHas('enrollments', fn ($inner) => $inner
                ->where('status', EnrollmentStatus::Active)
                ->where('course_circle_id', $circle)))
            ->when(filled($filters['trait'] ?? null), fn ($query) => $query->whereHas('personalTraits', fn ($inner) => $inner
                ->where('traits.id', (int) $filters['trait'])))
            ->with([
                'guardians',
                'customFieldValues',
                'enrollments' => fn ($query) => $query->where('status', EnrollmentStatus::Active)->with('courseCircle.circle'),
            ])
            ->withCount([
                'curriculumProgress as memorized_juz' => fn ($query) => $query
                    ->whereIn('status', [ProgressStatus::Memorized, ProgressStatus::Mastered])
                    ->whereHas('curriculumItem', fn ($item) => $item->where('code', 'like', 'juz-%')),
                'curriculumProgress as memorized_hadith' => fn ($query) => $query
                    ->whereIn('status', [ProgressStatus::Memorized, ProgressStatus::Mastered])
                    ->whereHas('curriculumItem.curriculum', fn ($curriculum) => $curriculum->where('type', CurriculumType::Hadith)),
                'curriculumProgress as memorized_mutun' => fn ($query) => $query
                    ->whereIn('status', [ProgressStatus::Memorized, ProgressStatus::Mastered])
                    ->whereHas('curriculumItem.curriculum', fn ($curriculum) => $curriculum->where('type', CurriculumType::Mutun)),
            ])
            ->orderBy('family_name')
            ->orderBy('first_name')
            ->get();

        $father = (string) ($filters['father'] ?? '');
        $address = ArabicSearch::normalize($filters['address'] ?? '');
        $juzMin = (int) ($filters['juz_min'] ?? 0);
        $juzMax = self::bound($filters['juz_max'] ?? null);
        $hadithMin = (int) ($filters['hadith_min'] ?? 0);
        $mutunMin = (int) ($filters['mutun_min'] ?? 0);
        $fields = array_filter((array) ($filters['fields'] ?? []), fn ($value) => filled($value));

        $pointsMin = self::bound($filters['points_min'] ?? null);
        $pointsMax = self::bound($filters['points_max'] ?? null);
        $rateMin = self::bound($filters['rate_min'] ?? null);
        $rateMax = self::bound($filters['rate_max'] ?? null);

        // النقاطُ ونسبةُ الحضور تُحسبان لمن بقي بعد تصفية القاعدة، وحين تُطلبان وحدهما.
        $points = $pointsMin === null && $pointsMax === null ? null : app(StudentPointsQuery::class)->forStudents(
            $students->modelKeys(),
            (string) ($filters['points_from'] ?? '1970-01-01'),
            (string) ($filters['points_to'] ?? now()->toDateString()),
            $institute,
        );
        $rates = $rateMin === null && $rateMax === null ? null : $this->rates($students->modelKeys());

        $students = $students->filter(function (Student $student) use ($juzMax, $hadithMin, $mutunMin, $points, $pointsMin, $pointsMax, $rates, $rateMin, $rateMax): bool {
            if ($juzMax !== null && $student->memorized_juz > $juzMax) {
                return false;
            }

            if ($hadithMin > 0 && $student->memorized_hadith < $hadithMin) {
                return false;
            }

            if ($mutunMin > 0 && $student->memorized_mutun < $mutunMin) {
                return false;
            }

            if ($points !== null) {
                $total = (float) ($points->get($student->id)['total'] ?? 0);

                if (($pointsMin !== null && $total < $pointsMin) || ($pointsMax !== null && $total > $pointsMax)) {
                    return false;
                }
            }

            if ($rates !== null) {
                // طالبٌ لم يُقَس حضورُه لا يدخل في «نسبةٍ بين كذا وكذا».
                $rate = $rates->get($student->id);

                if ($rate === null || ($rateMin !== null && $rate < $rateMin) || ($rateMax !== null && $rate > $rateMax)) {
                    return false;
                }
            }

            return true;
        });

        return $students->filter(function (Student $student) use ($father, $address, $juzMin, $fields): bool {
            $dad = $student->father();

            if ($father === 'deceased' && ($dad === null || $dad->is_alive)) {
                return false;
            }

            if ($father === 'alive' && $dad !== null && ! $dad->is_alive) {
                return false;
            }

            if ($address !== '' && ! str_contains(ArabicSearch::normalize("{$student->current_address} {$student->permanent_address}"), $address)) {
                return false;
            }

            if ($juzMin > 0 && $student->memorized_juz < $juzMin) {
                return false;
            }

            foreach ($fields as $fieldId => $wanted) {
                $value = $student->customFieldValues->firstWhere('custom_field_id', (int) $fieldId)?->value;
                $values = array_map(fn ($item) => ArabicSearch::normalize((string) $item), (array) $value);

                if (! in_array(ArabicSearch::normalize((string) $wanted), $values, true)) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    /** حدٌّ رقمي اختياري: فارغٌ أو غيرُ رقمٍ يعني «بلا حد». */
    private static function bound(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * نسبةُ حضور كلِّ طالب بالمعادلة الواحدة (AttendanceRate) — استعلامٌ مجمَّعٌ واحد لا استعلامٌ لكل طالب.
     *
     * @param  array<int, int>  $studentIds
     * @return Collection<int, float>
     */
    private function rates(array $studentIds): Collection
    {
        return Attendance::query()
            ->whereIn('student_id', $studentIds)
            ->selectRaw('student_id, status, count(*) as aggregate')
            ->groupBy('student_id', 'status')
            ->get()
            ->groupBy('student_id')
            ->map(function (Collection $rows): ?float {
                $count = fn (AttendanceStatus $status): int => (int) ($rows->firstWhere('status', $status)?->aggregate ?? 0);
                $total = (int) $rows->sum('aggregate');
                $excused = $count(AttendanceStatus::Excused);

                return $total - $excused <= 0 ? null : AttendanceRate::percent($count(AttendanceStatus::Present), $count(AttendanceStatus::Late), $excused, $total);
            })
            ->filter(fn (?float $rate) => $rate !== null);
    }

    /**
     * ما يُبحث فيه: الاسم الثلاثي، ورقم المعرف، وجوال الطالب، واسما الوالدين وجوالاهما.
     *
     * @return list<string>
     */
    private function searchable(Student $student): array
    {
        return [
            $student->first_name, $student->father_name, $student->family_name,
            (string) $student->registration_no, (string) $student->phone,
            ...$student->guardians->flatMap(fn ($guardian) => [$guardian->full_name, (string) $guardian->phone])->all(),
        ];
    }

    private function name(Student $student): string
    {
        return ArabicSearch::normalize($student->full_name);
    }

    /**
     * حلقات الدورة الجارية — مصدر قائمة التصفية.
     *
     * @return Collection<int, CourseCircle>
     */
    public function filterableCircles(?Course $course): Collection
    {
        return $course?->courseCircles()->with('circle')->get() ?? new Collection;
    }

    /**
     * خيارات التصفية المتقدّمة من بيانات المعهد نفسه: الصفوف وسنوات الولادة الموجودة، والواصفات
     * ذات الخيارات (السكن…) بخياراتها.
     *
     * @return array{grades: list<string>, years: list<int>, fields: Collection<int, CustomField>, traits: Collection<int, PersonalTrait>}
     */
    public function filterOptions(?Institute $institute): array
    {
        $students = Student::query()->where('institute_id', $institute?->id);

        return [
            'grades' => (clone $students)->whereNotNull('grade_level')->where('grade_level', '!=', '')
                ->distinct()->orderBy('grade_level')->pluck('grade_level')->all(),
            'years' => (clone $students)->whereNotNull('birth_date')->pluck('birth_date')
                ->map(fn ($date) => (int) $date->format('Y'))->unique()->sortDesc()->values()->all(),
            'fields' => CustomField::query()
                ->where('institute_id', $institute?->id)
                ->where('entity', 'student')
                ->where('is_active', true)
                ->whereIn('type', [CustomFieldType::Select, CustomFieldType::MultiSelect])
                ->orderBy('sort_order')
                ->get(),
            'traits' => PersonalTrait::query()
                ->where(fn ($query) => $query->whereNull('institute_id')->orWhere('institute_id', $institute?->id))
                ->where('is_active', true)
                ->orderByRaw('institute_id is not null')
                ->orderBy('sort_order')
                ->get(),
        ];
    }
}
