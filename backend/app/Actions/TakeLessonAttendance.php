<?php

namespace App\Actions;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\SessionStatus;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\User;
use App\Support\AttendanceSettings;
use App\Support\LessonLate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ✅ م.12.1 — كتابةُ حضور طلابٍ في موعد درسٍ جماعي.
 *
 * يُقبل أيُّ طالبٍ في المعهد: من خارج الجمهور يحضر «ضيفاً». والموعدُ المكتمل يقبل التصحيح (طالبٌ وصل بعد «إنهاء
 * الدرس» فصار حاضراً متأخّراً)، والمقفلُ لا يقبل شيئاً. والحالةُ قرارُ من يسجّل؛ ودقائقُ التأخّر تُحسب هنا إن
 * لم تُرسَل، من وقت الدرس وفترة السماح (LessonLate) — فيستوي الرقمُ من اللوحة والتطبيق والمزامنة.
 */
class TakeLessonAttendance
{
    /**
     * @param  array<int, array{status?: string, late_minutes?: int|string|null, method?: string|null, note?: string|null, recorded_at?: string|null}>  $rows  مفهرسة بمعرّف الطالب
     */
    public function handle(LessonSession $session, array $rows, ?User $recordedBy = null): LessonSession
    {
        if ($session->status === SessionStatus::Locked) {
            throw new RuntimeException('موعدُ الدرس مقفل ولا يقبل التعديل.');
        }

        $lesson = $session->lesson;
        $date = $session->session_date->toDateString();
        $grace = AttendanceSettings::for($lesson->institute)->lateGraceMinutes();

        return DB::transaction(function () use ($session, $rows, $recordedBy, $lesson, $date, $grace): LessonSession {
            foreach ($rows as $studentId => $row) {
                $status = AttendanceStatus::tryFrom((string) ($row['status'] ?? ''));

                if ($status === null) {
                    continue;
                }

                $recordedAt = blank($row['recorded_at'] ?? null) ? now() : Carbon::parse($row['recorded_at']);

                $lateMinutes = null;

                if ($status === AttendanceStatus::Late) {
                    $lateMinutes = blank($row['late_minutes'] ?? null)
                        ? (LessonLate::minutes($lesson, $date, $recordedAt, $grace) ?? 0)
                        : max(0, (int) $row['late_minutes']);
                }

                LessonAttendance::updateOrCreate(
                    ['lesson_session_id' => $session->id, 'student_id' => (int) $studentId],
                    [
                        'status' => $status,
                        'late_minutes' => $lateMinutes,
                        'method' => AttendanceMethod::tryFrom((string) ($row['method'] ?? '')) ?? AttendanceMethod::List,
                        'note' => $status->isAbsence() || blank($row['note'] ?? null) ? null : $row['note'],
                        'recorded_by' => $recordedBy?->id,
                        'recorded_at' => $recordedAt,
                    ],
                );
            }

            return $session->refresh();
        });
    }
}
