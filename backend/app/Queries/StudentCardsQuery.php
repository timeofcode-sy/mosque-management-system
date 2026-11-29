<?php

namespace App\Queries;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * ✅ م.12.2 — طلابُ بطاقات QR: النشطون في المعهد بحلقتهم الجارية، مرتّبين بالحلقة ثم بالاسم فتُقصّ البطاقاتُ
 * وتُوزَّع حلقةً حلقة. يقرؤها صفحةُ البطاقات وصفحةُ طباعتها في اللوحة.
 */
class StudentCardsQuery
{
    /**
     * @param  list<int>|null  $studentIds  طلابٌ بأعيانهم، أو null لكلّ من يطابق الحلقة
     * @return Collection<int, array{student: Student, circle: string|null, circle_id: int|null}>
     */
    public function rows(Institute $institute, ?int $circleId = null, ?array $studentIds = null): Collection
    {
        $query = Student::query()
            ->where('institute_id', $institute->id)
            ->where('status', StudentStatus::Active)
            ->with(['enrollments' => fn ($enrollments) => $enrollments
                ->where('status', EnrollmentStatus::Active)
                ->with('courseCircle.circle')]);

        if ($studentIds !== null) {
            $query->whereKey($studentIds);
        }

        if ($circleId !== null) {
            $query->whereHas('enrollments', fn ($enrollments) => $enrollments
                ->where('status', EnrollmentStatus::Active)
                ->whereHas('courseCircle', fn ($courseCircle) => $courseCircle->where('circle_id', $circleId)));
        }

        return $query->get()
            ->map(function (Student $student): array {
                /** @var Enrollment|null $enrollment */
                $enrollment = $student->enrollments->sortByDesc('enrolled_on')->first();

                return [
                    'student' => $student,
                    'circle' => $enrollment?->courseCircle?->circle?->name,
                    'circle_id' => $enrollment?->courseCircle?->circle_id,
                ];
            })
            ->sortBy(fn (array $row): string => ($row['circle'] ?? 'ي').'|'.$row['student']->full_name)
            ->values();
    }
}
