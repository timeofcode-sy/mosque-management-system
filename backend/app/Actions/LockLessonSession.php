<?php

namespace App\Actions;

use App\Enums\SessionStatus;
use App\Models\LessonSession;
use RuntimeException;

/**
 * ✅ م.12.1 — قفلُ موعد درسٍ مكتمل: بعده لا تعديل. يحرسه `lessons.manage`.
 */
class LockLessonSession
{
    public function handle(LessonSession $session): LessonSession
    {
        if ($session->status === SessionStatus::Locked) {
            return $session;
        }

        if ($session->status !== SessionStatus::Completed) {
            throw new RuntimeException('أنهِ الدرسَ قبل قفله.');
        }

        $session->update(['status' => SessionStatus::Locked]);

        return $session->refresh();
    }
}
