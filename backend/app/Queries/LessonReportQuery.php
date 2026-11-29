<?php

namespace App\Queries;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use Illuminate\Support\Collection;

/**
 * ✅ م.12.2 — تقريرُ حضور الدروس الجماعية: لدرسٍ بعينه، أو لتصنيفٍ بدروسه، أو للدروس كلّها، في مدّة.
 *
 * - **المواعيد:** لكلّ موعدٍ عددُ كلّ حالة.
 * - **الطلاب:** لكلّ طالبٍ سُجّل له شيء: عددُ كلّ حالة، ومجموعُ ما سُجّل، ونسبةُ حضوره (الحاضرُ والمتأخّرُ من المجموع)،
 *   بحلقته الجارية — مرتّبين بالحلقة ثم بالاسم.
 *
 * يقرؤه صفحةُ التقارير في اللوحة وصفحةُ طباعتها. ونظيرُه في التطبيق يُحسب من المخزن المحلي.
 */
class LessonReportQuery
{
    /**
     * @return array{sessions: Collection<int, array<string, mixed>>, students: Collection<int, array<string, mixed>>, totals: array<string, int>}
     */
    public function build(Institute $institute, string $from, string $to, ?int $lessonId = null, ?int $categoryId = null): array
    {
        $sessions = LessonSession::query()
            ->whereBetween('session_date', [$from, $to])
            ->whereHas('lesson', function ($lesson) use ($institute, $lessonId, $categoryId): void {
                $lesson->where('institute_id', $institute->id)
                    ->when($lessonId !== null, fn ($query) => $query->whereKey($lessonId))
                    ->when($categoryId !== null, fn ($query) => $query->where('lesson_category_id', $categoryId));
            })
            ->with('lesson')
            ->orderBy('session_date')
            ->get();

        $attendances = LessonAttendance::query()
            ->whereIn('lesson_session_id', $sessions->modelKeys())
            ->with('student')
            ->get();

        $bySession = $attendances->groupBy('lesson_session_id');

        $sessionRows = $sessions->map(fn (LessonSession $session): array => [
            'date' => $session->session_date->toDateString(),
            'lesson' => $session->lesson?->title,
            'status' => $session->status->label(),
            ...self::counts($bySession->get($session->id, collect())),
        ]);

        $circles = $this->currentCircles($attendances->pluck('student_id')->unique()->all());

        $studentRows = $attendances
            ->filter(fn (LessonAttendance $row) => $row->student !== null)
            ->groupBy('student_id')
            ->map(function (Collection $rows, int $studentId) use ($circles): array {
                $counts = self::counts($rows);
                $total = array_sum($counts);

                return [
                    'student_id' => $studentId,
                    'name' => $rows->first()->student->full_name,
                    'circle' => $circles[$studentId] ?? 'بلا حلقة',
                    ...$counts,
                    'total' => $total,
                    'rate' => $total === 0 ? 0 : (int) round(100 * ($counts['present'] + $counts['late']) / $total),
                ];
            })
            ->sortBy(fn (array $row) => $row['circle'].'|'.$row['name'])
            ->values();

        return [
            'sessions' => $sessionRows,
            'students' => $studentRows,
            'totals' => [...self::counts($attendances), 'sessions' => $sessions->count(), 'students' => $studentRows->count()],
        ];
    }

    /**
     * @param  Collection<int, LessonAttendance>  $rows
     * @return array{present: int, late: int, excused: int, absent: int}
     */
    private static function counts(Collection $rows): array
    {
        return [
            'present' => $rows->where('status', AttendanceStatus::Present)->count(),
            'late' => $rows->where('status', AttendanceStatus::Late)->count(),
            'excused' => $rows->where('status', AttendanceStatus::Excused)->count(),
            'absent' => $rows->where('status', AttendanceStatus::Absent)->count(),
        ];
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, string>
     */
    private function currentCircles(array $studentIds): array
    {
        return Enrollment::query()
            ->whereIn('student_id', $studentIds)
            ->where('status', EnrollmentStatus::Active)
            ->with('courseCircle.circle')
            ->get()
            ->mapWithKeys(fn (Enrollment $enrollment) => [$enrollment->student_id => $enrollment->courseCircle?->circle?->name ?? 'بلا حلقة'])
            ->all();
    }
}
