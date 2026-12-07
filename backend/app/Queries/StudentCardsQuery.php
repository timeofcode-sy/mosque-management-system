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
                ->with('courseCircle.circle'), 'guardians']);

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

                $cleanText = static function (?string $value): ?string {
                    $value = trim((string) $value);
                    $value = preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', ' ', $value) ?: '';

                    if ($value === '' || preg_match('/^[+٠١٢٣٤٥٦٧٨٩0-9\-().\s]+$/u', $value) !== 1) {
                        return null;
                    }

                    $digits = preg_replace('/[^0-9٠-٩]/u', '', $value);
                    if ($digits === null || mb_strlen($digits) < 7) {
                        return null;
                    }

                    return strtr($value, '٠١٢٣٤٥٦٧٨٩', '0123456789');
                };

                $father = $student->father();
                $mother = $student->mother();
                $birthYear = $student->birth_date?->year;
                $studentPhone = $cleanText($student->phone);
                $fatherPhone = $cleanText($father?->phone);
                $motherPhone = $cleanText($mother?->phone);

                $phoneLabel = 'رقم الهاتف';
                $phone = $fatherPhone ?: $motherPhone ?: $studentPhone;

                if ($birthYear !== null && $birthYear >= 2008) {
                    $phone = $studentPhone ?: $fatherPhone ?: $motherPhone;
                    $phoneLabel = $studentPhone ? 'رقم الطالب الشخصي' : ($fatherPhone ? 'رقم هاتف الأب' : ($motherPhone ? 'رقم هاتف الأم' : 'رقم الهاتف'));
                } else {
                    $phone = $fatherPhone ?: $motherPhone ?: $studentPhone;
                    $phoneLabel = $fatherPhone ? 'رقم هاتف الأب' : ($motherPhone ? 'رقم هاتف الأم' : ($studentPhone ? 'رقم الطالب الشخصي' : 'رقم الهاتف'));
                }

                $circleName = $enrollment?->courseCircle?->circle?->name;
                $circleName = trim((string) $circleName);
                if ($circleName === '' || preg_match('/^[+*._\-\s]+$/u', $circleName)) {
                    $circleName = null;
                }

                return [
                    'student' => $student,
                    'circle' => $circleName,
                    'circle_id' => $enrollment?->courseCircle?->circle_id,
                    'phone' => $phone,
                    'phone_label' => $phoneLabel,
                    'birth_year' => $birthYear,
                ];
            })
            ->sortBy(fn (array $row): string => ($row['circle'] ?? 'ي').'|'.$row['student']->full_name)
            ->values();
    }
}
