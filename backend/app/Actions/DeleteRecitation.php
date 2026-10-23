<?php

namespace App\Actions;

use App\Enums\SessionStatus;
use App\Models\MemorizationLog;
use App\Models\User;
use RuntimeException;

/**
 * حذف تسميع مسجَّل — بنفس حراسة القفل التي تحمي التفقّد، ثم إعادة حساب نسب الأجزاء.
 *
 * وحذفُ تسميع حديثٍ أو متنٍ تعديلٌ عليه، فلا يحذفه إلا من يملك صلاحية قسمه (SaveRecitation).
 */
class DeleteRecitation
{
    public function __construct(private readonly RefreshJuzProgress $juzProgress) {}

    public function handle(MemorizationLog $log, ?User $actor = null): void
    {
        if ($log->attendanceSession?->status === SessionStatus::Locked) {
            throw new RuntimeException('الجلسة مقفلة ولا تقبل التعديل.');
        }

        $type = $log->curriculumItem?->recitationType();

        if ($actor !== null && $type !== null && ! $actor->mayRecite($type)) {
            throw new RuntimeException('لا تملك صلاحية تسميع '.$type->recitationLabel().'.');
        }

        $log->delete();

        if ($log->student !== null) {
            $this->juzProgress->handle($log->student);
        }
    }
}
