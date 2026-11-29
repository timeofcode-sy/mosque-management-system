<?php

namespace App\Actions;

use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Enums\SessionStatus;
use App\Models\AbsenceExcuse;
use App\Models\LessonAttendance;
use App\Models\LessonSession;
use App\Models\User;
use App\Queries\LessonAudienceQuery;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ✅ م.12.1 — «إنهاء الدرس»: من لم يُسجَّل من جمهور الموعد يُكتب غائباً، أو معذوراً إن غطّى ذلك اليومَ عذرٌ مقبول.
 *
 * يتكرّر بلا أثرٍ زائد: ما سُجّل لا يُمسّ، وما كُتب غياباً من قبل يبقى. والطالبُ الذي يُسجَّل بعده (وصل متأخّراً)
 * تُصحَّح حالتُه بـ TakeLessonAttendance.
 */
class CompleteLessonSession
{
    public function __construct(private readonly LessonAudienceQuery $audience) {}

    public function handle(LessonSession $session, ?User $by = null): LessonSession
    {
        if ($session->status === SessionStatus::Locked) {
            throw new RuntimeException('موعدُ الدرس مقفلٌ أصلاً.');
        }

        $date = $session->session_date->toDateString();

        return DB::transaction(function () use ($session, $by, $date): LessonSession {
            $recorded = $session->attendances()->pluck('student_id')->all();
            $missing = array_values(array_diff($this->audience->studentIds($session->lesson, $date), $recorded));

            $excused = $missing === [] ? [] : AbsenceExcuse::query()
                ->covering($date)
                ->whereIn('student_id', $missing)
                ->pluck('student_id')
                ->all();

            foreach ($missing as $studentId) {
                LessonAttendance::create([
                    'lesson_session_id' => $session->id,
                    'student_id' => $studentId,
                    'status' => in_array($studentId, $excused, true) ? AttendanceStatus::Excused : AttendanceStatus::Absent,
                    'method' => AttendanceMethod::Completion,
                    'recorded_by' => $by?->id,
                    'recorded_at' => now(),
                ]);
            }

            if ($session->status !== SessionStatus::Completed) {
                $session->update(['status' => SessionStatus::Completed, 'completed_at' => now()]);
            }

            return $session->refresh();
        });
    }
}
