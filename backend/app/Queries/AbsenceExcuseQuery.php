<?php

namespace App\Queries;

use App\Enums\ExcuseStatus;
use App\Models\AbsenceExcuse;
use App\Models\Institute;
use App\Models\Student;
use App\Support\ArabicSearch;
use App\Support\TeacherCircles;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * قراءات شاشة أعذار الغياب.
 */
class AbsenceExcuseQuery
{
    /**
     * @param  array<int, int>|null  $only  حلقاتُ الأستاذ وحدها (TeacherCircles::ids)
     * @return LengthAwarePaginator<int, AbsenceExcuse>
     */
    public function paginate(?Institute $institute, string $status = '', string $search = '', int $perPage = 15, ?array $only = null): LengthAwarePaginator
    {
        $query = AbsenceExcuse::query()
            ->with('student', 'submittedBy', 'reviewedBy')
            ->whereHas('student', fn ($builder) => TeacherCircles::constrain($builder->where('institute_id', $institute?->id), $only));

        if ($status !== '') {
            $query->where('status', $status);
        }

        if (ArabicSearch::words($search) !== []) {
            $students = ArabicSearch::constrain(
                Student::query()->where('institute_id', $institute?->id),
                $search,
                ['first_name', 'father_name', 'family_name', 'registration_no'],
            );

            $query->whereIn('student_id', $students->select('id'));
        }

        return $query
            ->orderByRaw('case when status = ? then 0 else 1 end', [ExcuseStatus::Pending->value])
            ->orderByDesc('from_date')
            ->paginate($perPage);
    }

    /**
     * @param  array<int, int>|null  $only
     */
    public function pendingCount(?Institute $institute, ?array $only = null): int
    {
        if ($institute === null) {
            return 0;
        }

        return AbsenceExcuse::query()
            ->where('status', ExcuseStatus::Pending)
            ->whereHas('student', fn ($builder) => TeacherCircles::constrain($builder->where('institute_id', $institute->id), $only))
            ->count();
    }

    /**
     * طلاب المعهد لقائمة اختيار الطالب في نموذج الإذن.
     *
     * @param  array<int, int>|null  $only
     * @return Collection<int, Student>
     */
    public function selectableStudents(?Institute $institute, ?array $only = null): Collection
    {
        if ($institute === null) {
            return new Collection;
        }

        return TeacherCircles::constrain(Student::query()->where('institute_id', $institute->id), $only)
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'father_name', 'family_name', 'registration_no']);
    }
}
