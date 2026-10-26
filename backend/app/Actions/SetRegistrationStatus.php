<?php

namespace App\Actions;

use App\Enums\RegistrationStatus;
use App\Models\MosqueRegistration;
use App\Models\User;

/**
 * يقيّد أين وصل طلبُ تسجيل المسجد، ومن قيّده — من «طلبات التسجيل» في اللوحة وفي برنامج الإدارة.
 *
 * والعودةُ إلى «جديد» تمحو المراجِعَ ووقتَه: الطلبُ يعود كأنه لم يُنظر فيه.
 */
class SetRegistrationStatus
{
    public function handle(MosqueRegistration $registration, RegistrationStatus $status, ?User $reviewer): MosqueRegistration
    {
        $isPending = $status === RegistrationStatus::Pending;

        $registration->update([
            'status' => $status,
            'reviewed_by' => $isPending ? null : $reviewer?->id,
            'reviewed_at' => $isPending ? null : now(),
        ]);

        return $registration;
    }
}
