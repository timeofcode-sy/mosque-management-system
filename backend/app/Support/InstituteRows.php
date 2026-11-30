<?php

namespace App\Support;

use App\Models\Institute;
use RuntimeException;

/**
 * ✅ م.11.3 — أيُّ صفوفِ القاعدة الواحدة لمعهدٍ بعينه: شرطُ WHERE لكل جدول معهد، يُنفَّذ على المصدر (MySQL أو SQLite).
 *
 * عليه يقوم `institutes:split`: نقلاً (يُنسخ ما يطابق الشرط إلى ملف المعهد) وتحقّقاً (يُطابَق المنسوخ بالشرط نفسه).
 * فجدولُ معهدٍ جديد لا شرطَ له يوقف التقسيم — InstituteRowsTest يفرض أن يُضاف هنا من أوّل يوم.
 *
 * ثلاثةُ أنواع:
 *   - معهدُه في عموده (`institute_id`)، أو عبر أبٍ له ذلك العمود (حضورٌ ← جلسة ← حلقةُ دورة ← دورة).
 *   - العامُّ (`institute_id IS NULL`: الصفاتُ والمناهجُ وبنودُها والإعداداتُ العامّة) يُنسخ إلى كل ملف.
 *   - `sync_applied_operations` بلا معهد أصلاً: معرّفاتُ عملياتٍ طُبّقت، تُنسخ كلُّها إلى كل ملف فلا تُطبَّق عمليةٌ مرّتين.
 */
class InstituteRows
{
    /**
     * @return array<string, string> الجدولُ ⇐ شرطُ WHERE
     */
    public static function conditions(Institute $institute): array
    {
        $id = (int) $institute->id;

        if ($id <= 0 || ! preg_match('/^[0-9a-f-]{36}$/i', (string) $institute->uuid)) {
            throw new RuntimeException('معهدٌ بلا معرّفٍ أو uuid صالح.');
        }

        $scope = "'institute:{$institute->uuid}'";
        $own = "institute_id = {$id}";
        $shared = "(institute_id = {$id} OR institute_id IS NULL)";
        $students = "student_id IN (SELECT id FROM students WHERE {$own})";
        $courses = "SELECT id FROM courses WHERE {$own}";
        $courseCircles = "SELECT id FROM course_circles WHERE course_id IN ({$courses})";
        $sessions = "SELECT id FROM attendance_sessions WHERE course_circle_id IN ({$courseCircles})";
        $lessons = "SELECT id FROM lessons WHERE {$own}";

        return [
            'absence_excuses' => $students,
            'announcement_notifications' => "announcement_id IN (SELECT id FROM announcements WHERE {$own})",
            'announcements' => $own,
            'attendance_sessions' => "course_circle_id IN ({$courseCircles})",
            'attendances' => "attendance_session_id IN ({$sessions})",
            'badges' => $own,
            'change_log' => "scope_key = {$scope}",
            'circle_cumulative_stats' => "course_circle_id IN ({$courseCircles})",
            'circle_daily_stats' => "course_circle_id IN ({$courseCircles})",
            'circles' => $own,
            'course_circle_teachers' => "course_circle_id IN ({$courseCircles})",
            'course_circles' => "course_id IN ({$courses})",
            'courses' => $own,
            'curricula' => $shared,
            'curriculum_items' => "curriculum_id IN (SELECT id FROM curricula WHERE {$shared})",
            'custom_field_values' => "custom_field_id IN (SELECT id FROM custom_fields WHERE {$own})",
            'custom_fields' => $own,
            'enrollments' => $students,
            'evaluations' => $students,
            'guardian_student' => $students,
            'guardians' => $own,
            'juz_exams' => $students,
            'lesson_attendances' => $students,
            'lesson_categories' => $own,
            'lesson_circles' => "lesson_id IN ({$lessons})",
            'lesson_sessions' => "lesson_id IN ({$lessons})",
            'lessons' => $own,
            'library_books' => $own,
            'library_challenge_completions' => $students,
            'library_challenges' => $own,
            'library_loans' => $students,
            'library_shelves' => $own,
            'memorization_logs' => $students,
            'report_exports' => $own,
            'settings' => $shared,
            'shift_days' => "shift_id IN (SELECT id FROM shifts WHERE course_id IN ({$courses}))",
            'shifts' => "course_id IN ({$courses})",
            'student_badges' => $students,
            'student_curriculum_progress' => $students,
            'student_points' => $students,
            'student_trait' => $students,
            'student_transfers' => $students,
            'students' => $own,
            'sync_applied_operations' => '1 = 1',
            'sync_conflicts' => $own,
            // الجهازُ لصاحب دورٍ في المعهد. وجهازُ المبرمج (دورٌ عابر) لا يُنقل: سجلُّ إحصاءٍ يُبنى من جديد مع أوّل سحب.
            'sync_devices' => "user_id IN (SELECT model_id FROM model_has_roles WHERE {$own})",
            'sync_failures' => $own,
            'sync_sequences' => "scope_key = {$scope}",
            'taggables' => "tag_id IN (SELECT id FROM tags WHERE {$own})",
            'tags' => $own,
            'teacher_attendances' => "teacher_id IN (SELECT id FROM teachers WHERE {$own})",
            'teachers' => $own,
            'traits' => $shared,
        ];
    }

    /**
     * جداولُ المعهد التي لها شرط — مرتّبةٌ كما في conditions().
     *
     * @return list<string>
     */
    public static function tables(): array
    {
        $placeholder = (new Institute)->forceFill(['id' => 1, 'uuid' => '00000000-0000-0000-0000-000000000000']);

        return array_keys(self::conditions($placeholder));
    }

    /**
     * جداولُ تُنسخ إلى كل ملف — فلا يُعدّ تكرارُها بين الملفّات ازدواجاً ولا غيابُها عن معهدٍ يتيماً.
     *
     * @var list<string>
     */
    public const array COPIED_TO_EVERY_FILE = ['sync_applied_operations'];
}
