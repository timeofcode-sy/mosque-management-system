<?php

namespace App\Queries;

use App\Enums\BadgeScope;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Institute;

/**
 * من يتنافس مع من على شارات الأوائل — م.10.1.
 *
 * طلابُ الدورة بتسجيلاتهم القائمة، ومعهم حلقةُ كلٍّ ومستواها. ولدورةٍ انتهت (شارةُ «فارس
 * الدورة») تسجيلاتُها كما انتهت: القائمةُ يومها ومن أنهاها، لا المنقولُ عنها إلى غيرها.
 */
class BadgeCohortQuery
{
    public const NO_LEVEL = 'أخرى';

    /**
     * @return array<int, array{circle_id: int, circle: string, level: string}>
     */
    public function members(Institute $institute, ?Course $course = null): array
    {
        $course ??= Course::query()->where('institute_id', $institute->id)->current()->first();

        if ($course === null) {
            return [];
        }

        $rows = Enrollment::query()
            ->join('course_circles', 'course_circles.id', '=', 'enrollments.course_circle_id')
            ->join('circles', 'circles.id', '=', 'course_circles.circle_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('course_circles.course_id', $course->id)
            ->whereNull('course_circles.deleted_at')
            ->whereNull('students.deleted_at')
            ->where('students.institute_id', $institute->id)
            ->whereNull('enrollments.deleted_at')
            ->when(
                $course->is_current,
                fn ($query) => $query->where('enrollments.status', EnrollmentStatus::Active->value),
                fn ($query) => $query->where('enrollments.status', '!=', EnrollmentStatus::Transferred->value),
            )
            ->orderBy('enrollments.enrolled_on')
            ->toBase()
            ->get(['enrollments.student_id', 'circles.id as circle_id', 'circles.name as circle', 'circles.level']);

        $members = [];

        // الأحدثُ تسجيلاً يغلب: طالبٌ سُجّل في حلقتين في الدورة يُحسب في آخرهما.
        foreach ($rows as $row) {
            $members[(int) $row->student_id] = [
                'circle_id' => (int) $row->circle_id,
                'circle' => (string) $row->circle,
                'level' => blank($row->level) ? self::NO_LEVEL : (string) $row->level,
            ];
        }

        return $members;
    }

    /**
     * «حلقة الصدّيق» — وأسماءُ الحلقات تبدأ بـ«حلقة» غالباً فلا تتكرّر الكلمة.
     */
    public static function circleLabel(string $name): string
    {
        return str_starts_with($name, 'حلقة') ? $name : 'حلقة '.$name;
    }

    /**
     * يقسم الأعضاء على مجموعات النطاق: مفتاحُ المجموعة واسمُها المعروض (اسمُ الحلقة أو المستوى).
     *
     * @param  array<int, array{circle_id: int, circle: string, level: string}>  $members
     * @return array<string, array{label: string, students: list<int>}>
     */
    public function groups(array $members, BadgeScope $scope, Institute $institute): array
    {
        $groups = [];

        foreach ($members as $studentId => $member) {
            [$key, $label] = match ($scope) {
                BadgeScope::Circle => ['circle:'.$member['circle_id'], self::circleLabel($member['circle'])],
                BadgeScope::Level => ['level:'.$member['level'], 'المستوى '.$member['level']],
                BadgeScope::Institute => ['institute', (string) $institute->name],
            };

            $groups[$key]['label'] = $label;
            $groups[$key]['students'][] = $studentId;
        }

        return $groups;
    }
}
