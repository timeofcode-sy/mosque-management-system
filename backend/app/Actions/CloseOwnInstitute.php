<?php

namespace App\Actions;

use App\Enums\InstituteStatus;
use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ✅ م.11.8c — مديرُ المعهد يغلق معهدَه بنفسه: يُؤرشف الآن فلا يدخله أحدٌ من أهله، ويُحذف ملفُّه بعد مهلةٍ
 * (`tenancy.archive_grace_days`) يستطيع الفريقُ في أثنائها أن يعيده كما كان بتفعيله.
 *
 * التأكيدُ بكتابة اسم المعهد كما هو، والقرارُ حدثان في سجلّ المعهد: تغيّرُ الحالة (كقرار الفريق)، وطلبُ الإغلاق
 * بسببه وموعد الحذف — منه يقرأ الحذفُ المؤجّل (م.11.9) متى يحين.
 */
class CloseOwnInstitute
{
    /**
     * @return CarbonImmutable موعدُ الحذف
     */
    public function handle(User $actor, Institute $institute, string $confirmation, ?string $reason = null): CarbonImmutable
    {
        if ($this->normalize($confirmation) !== $this->normalize($institute->name)) {
            throw new RuntimeException('اكتب اسمَ المعهد كما هو تماماً لتأكيد الإغلاق.');
        }

        if (! $institute->isOperational()) {
            throw new RuntimeException('هذا المعهد لا يعمل أصلاً.');
        }

        $reason = filled($reason) ? mb_substr(trim((string) $reason), 0, 500) : null;
        $purgeAfter = now()->addDays(self::graceDays())->startOfDay();
        $from = $institute->status ?? InstituteStatus::Active;

        DB::transaction(function () use ($actor, $institute, $reason, $purgeAfter, $from): void {
            $institute->forceFill(['status' => InstituteStatus::Archived, 'suspended_reason' => null])->save();

            InstituteEvent::create([
                'institute_id' => $institute->id,
                'actor_user_id' => $actor->id,
                'event' => InstituteEvent::STATUS_CHANGED,
                'data' => ['from' => $from->value, 'to' => InstituteStatus::Archived->value, 'reason' => 'أغلقه مديرُه'],
            ]);

            InstituteEvent::create([
                'institute_id' => $institute->id,
                'actor_user_id' => $actor->id,
                'event' => InstituteEvent::CLOSE_REQUESTED,
                'data' => ['reason' => $reason, 'purge_after' => $purgeAfter->toDateString()],
            ]);
        });

        return $purgeAfter;
    }

    public static function graceDays(): int
    {
        return max(1, (int) config('nuzuln.tenancy.archive_grace_days', 30));
    }

    private function normalize(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim($name)) ?? '';
    }
}
