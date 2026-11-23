<?php

namespace App\Actions;

use App\Enums\InstituteStatus;
use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ✅ م.11.5 — يوقف الفريقُ معهداً أو يفعّله أو يؤرشفه، ويُسجَّل القرارُ ومن اتخذه (institute_events).
 *
 * للفريق وحده (الدورُ العابر: المبرمجُ والمشرفُ الأعلى): مديرُ المعهد لا يوقف معهدَه ولا معهدَ غيره، وزرُّ «المعهد فعّال»
 * في «بيانات المعهد» شيءٌ آخر (is_active). والإيقافُ بسببٍ مكتوب: يقرؤه أهلُ المعهد عند الدخول.
 */
class SetInstituteStatus
{
    public function handle(User $actor, Institute $institute, InstituteStatus $status, ?string $reason = null): void
    {
        if (! $actor->hasGlobalRole()) {
            throw new RuntimeException('حالةُ المعهد قرارُ فريق نزلاً وحده.');
        }

        $reason = filled($reason) ? trim((string) $reason) : null;

        if ($status === InstituteStatus::Suspended && $reason === null) {
            throw new RuntimeException('اكتب سببَ الإيقاف: يقرؤه أهلُ المعهد حين يُردّون.');
        }

        $from = $institute->status ?? InstituteStatus::Active;

        if ($from === $status && $institute->suspended_reason === ($status === InstituteStatus::Active ? null : $reason)) {
            return;
        }

        DB::transaction(function () use ($actor, $institute, $status, $reason, $from): void {
            $institute->forceFill([
                'status' => $status,
                'suspended_reason' => $status === InstituteStatus::Active ? null : $reason,
            ])->save();

            InstituteEvent::create([
                'institute_id' => $institute->id,
                'actor_user_id' => $actor->id,
                'event' => InstituteEvent::STATUS_CHANGED,
                'data' => ['from' => $from->value, 'to' => $status->value, 'reason' => $reason],
            ]);
        });
    }
}
