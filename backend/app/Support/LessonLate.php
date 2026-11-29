<?php

namespace App\Support;

use App\Models\Lesson;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * ✅ م.12.1 — دقائقُ تأخّر الطالب عن الدرس الجماعي: من `start_time` في يوم الموعد، بعد فترة السماح في إعدادات
 * التفقّد (AttendanceSettings) — كما يُقاس تأخّرُ الحلقة من بداية دوامها (LateMinutes).
 *
 * `null` حين لا مرجع: درسٌ بلا وقت بداية، أو تسجيلٌ في يومٍ غير يوم الموعد (التسجيلُ الرجعي). ونظيرُه في
 * التطبيقات `lessonLateMinutes` في mousqe_core، بالصيغة نفسها.
 */
class LessonLate
{
    public static function minutes(Lesson $lesson, string $sessionDate, CarbonInterface $recordedAt, int $graceMinutes): ?int
    {
        if (blank($lesson->start_time) || ! preg_match('/^(\d{1,2}):(\d{2})$/', (string) $lesson->start_time, $match)) {
            return null;
        }

        if ($recordedAt->toDateString() !== $sessionDate) {
            return null;
        }

        $start = Carbon::parse($sessionDate)->startOfDay()->addHours((int) $match[1])->addMinutes((int) $match[2]);
        $minutes = (int) floor($start->diffInMinutes($recordedAt, absolute: false));

        return max(0, $minutes - $graceMinutes);
    }
}
