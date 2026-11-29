<?php

namespace App\Queries;

use App\Enums\AttendanceStatus;
use App\Models\LessonAttendance;
use App\Models\Student;
use App\Support\LessonSettings;

/**
 * ✅ م.12.1 — سجلُّ الطالب في الدروس الجماعية لوليّ أمره وله: كلُّ موعدٍ سُجّل له فيه شيء، بحالته ونقاطه، وملخّصُ
 * حالاته. يقرؤه `/student/me/lessons` و`/guardian/children/{student}/lessons`.
 */
class StudentLessonsQuery
{
    /**
     * @return array{summary: array<string, int>, points: float, records: list<array<string, mixed>>}
     */
    public function for(Student $student, int $limit = 60): array
    {
        $settings = LessonSettings::for($student->institute);

        $rows = LessonAttendance::query()
            ->where('student_id', $student->id)
            ->whereHas('session')
            ->with(['session.lesson.category'])
            ->get()
            ->sortByDesc(fn (LessonAttendance $row) => $row->session->session_date->toDateString().' '.$row->id)
            ->values();

        $summary = collect(AttendanceStatus::cases())
            ->mapWithKeys(fn (AttendanceStatus $status) => [$status->value => $rows->where('status', $status)->count()])
            ->all();

        $points = round($rows->sum(fn (LessonAttendance $row) => $settings->pointsFor($row->session->lesson, $row->status)), 2);

        return [
            'summary' => $summary,
            'points' => $points,
            'records' => $rows->take($limit)->map(fn (LessonAttendance $row): array => [
                'uuid' => $row->uuid,
                'date' => $row->session->session_date->toDateString(),
                'lesson' => $row->session->lesson?->title,
                'category' => $row->session->lesson?->category?->name,
                'presenter' => $row->session->lesson?->presenter_name,
                'status' => $row->status->value,
                'late_minutes' => $row->late_minutes,
                'points' => $settings->pointsFor($row->session->lesson, $row->status),
            ])->all(),
        ];
    }
}
