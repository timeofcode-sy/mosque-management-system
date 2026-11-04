<?php

namespace App\Actions;

use App\Contracts\PushNotifier;
use App\Models\Device;
use App\Models\StudentBadge;
use App\Notifications\PushMessage;
use App\Support\BadgeSettings;

/**
 * إشعارُ الطالب ووليّ أمره بوسامٍ ناله — م.10.1.
 *
 * أثرٌ جانبيّ لا يُسقط المنح إن لم يصل (PushNotifier لا يرمي)، ويُطفئه المعهد من إعداداته.
 */
class NotifyBadgeAward
{
    public function __construct(
        private readonly PushNotifier $notifier,
        private readonly NotifyGuardians $guardians,
    ) {}

    public function handle(StudentBadge $award): void
    {
        $award->loadMissing('badge', 'student.institute');
        $student = $award->student;

        if ($student === null || ! BadgeSettings::for($student->institute)->notify()) {
            return;
        }

        $message = PushMessage::badgeAwarded(
            (string) $student->first_name,
            (string) $award->badge?->name,
            $award->scope_label,
            $award->badge?->period?->phrase(),
            $award->uuid,
        );

        if ($student->user_id !== null) {
            $tokens = Device::query()
                ->where('user_id', $student->user_id)
                ->where('app', 'student')
                ->whereNotNull('fcm_token')
                ->pluck('fcm_token')
                ->all();

            if ($tokens !== []) {
                $this->notifier->send($tokens, $message);
            }
        }

        $this->guardians->handle($student, $message);
    }
}
