<?php

namespace App\Actions;

use App\Enums\SessionStatus;
use App\Models\Lesson;
use App\Models\LessonSession;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * ✅ م.12.1 — فتحُ موعدٍ من مواعيد الدرس الجماعي، أو استرجاعُ القائم.
 *
 * بلا زرعِ صفوف: حضورُ الدرس يُسجَّل لمن حضر (مسحاً أو بحثاً أو من القائمة)، و«إنهاء الدرس» يكتب الغيابَ لمن لم
 * يُسجَّل من الجمهور (CompleteLessonSession). و$uuid يولّده الجهازُ أوف-لاين ويُستعمل عند الإنشاء وحده؛ والجلسةُ
 * القائمة يصلها الجهاز بمفتاحها الطبيعي (lesson_id, session_date) — كـ OpenAttendanceSession.
 */
class OpenLessonSession
{
    public function handle(Lesson $lesson, ?string $date = null, ?User $openedBy = null, ?string $uuid = null): LessonSession
    {
        $date = Carbon::parse($date ?? Carbon::today()->toDateString())->toDateString();

        $session = LessonSession::query()->firstOrNew(['lesson_id' => $lesson->id, 'session_date' => $date]);

        if (! $session->exists) {
            $session->forceFill(array_filter([
                'uuid' => $uuid,
                'status' => SessionStatus::Draft,
                'opened_by' => $openedBy?->id,
            ], fn ($value) => $value !== null))->save();
        }

        return $session;
    }
}
