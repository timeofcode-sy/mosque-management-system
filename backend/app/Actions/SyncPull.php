<?php

namespace App\Actions;

use App\Models\ChangeLog;
use App\Models\SyncDevice;
use App\Models\User;
use App\Support\ApiScope;
use App\Support\InstituteSyncEpoch;
use App\Support\SyncSequence;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * يعيد تغييرات change_log ضمن نطاق المستخدم منذ آخر معرّف سحبه، ويحدّث مؤشّر جهازه.
 *
 * النطاق الآن معهدٌ كامل (scope_key = institute:{uuid}) لكل الأدوار؛ تضييقه إلى حلقات
 * الأستاذ وحده مؤجَّل لِما بعد المرحلة 4 حين تُقاس فعلياً كلفة سحب معهدٍ كامل على جهاز أستاذ.
 */
class SyncPull
{
    private const int PAGE_SIZE = 500;

    /** مؤشّرُ الجهاز لا يُكتب إلا إن تقدّم أو مضت هذه الدقائق: السحبُ الدوريّ قراءةٌ، فلا يأخذ قفلَ كتابة. */
    private const int DEVICE_TOUCH_MINUTES = 10;

    /**
     * ما لا تعرضه شاشةٌ على جهاز الأستاذ، فلا يصل جهازاً لا يملك صاحبُه إدارةَ الطلاب.
     *
     * @var array<string, list<string>>
     */
    private const array MANAGERS_ONLY = [
        'students' => ['national_id'],
        'guardians' => ['national_id'],
    ];

    /**
     * @return array{server_seq: int, changes: Collection<int, ChangeLog>, sync_epoch: int, resync: bool}
     */
    public function handle(User $user, int $since, string $app, ?string $deviceUuid = null): array
    {
        $institute = ApiScope::for($user)->institute();
        $scopeKey = 'institute:'.$institute->uuid;

        $changes = ChangeLog::query()
            ->where('scope_key', $scopeKey)
            ->where('scope_seq', '>', $since)
            ->orderBy('scope_seq')
            ->limit(self::PAGE_SIZE)
            ->get();

        $serverSeq = $changes->max('scope_seq') ?? $since;

        if (! $user->can('students.manage')) {
            $this->withholdFromTeachers($changes);
        }

        if ($deviceUuid !== null) {
            $this->touchDevice($deviceUuid, $user, $app, $serverSeq);
        }

        return [
            'server_seq' => $serverSeq,
            'changes' => $changes,
            // ✅ م.11.4 — حقبةُ المعهد: العامّةُ وإزاحتُه، فاستعادةُ ملفّه وحده تعيد بناءَ أجهزته وحدها.
            'sync_epoch' => InstituteSyncEpoch::for($institute),
            // مؤشّرٌ أبعدُ من العدّاد يعني أن الخادمَ رجع إلى نسخةٍ أقدم ممّا رآه الجهاز.
            'resync' => $changes->isEmpty() && $since > SyncSequence::current($scopeKey),
        ];
    }

    /**
     * @param  Collection<int, ChangeLog>  $changes
     */
    private function withholdFromTeachers(Collection $changes): void
    {
        foreach ($changes as $change) {
            $hidden = self::MANAGERS_ONLY[$change->table_name] ?? null;

            if ($hidden !== null && is_array($change->payload)) {
                $change->payload = Arr::except($change->payload, $hidden);
            }
        }
    }

    private function touchDevice(string $deviceUuid, User $user, string $app, int $serverSeq): void
    {
        $device = SyncDevice::query()->where('device_uuid', $deviceUuid)->first();

        $unchanged = $device !== null
            && $device->user_id === $user->id
            && $device->app === $app
            && $device->last_pulled_seq === $serverSeq
            && $device->last_pulled_at?->gt(now()->subMinutes(self::DEVICE_TOUCH_MINUTES));

        if ($unchanged) {
            return;
        }

        SyncDevice::updateOrCreate(
            ['device_uuid' => $deviceUuid],
            ['user_id' => $user->id, 'app' => $app, 'last_pulled_seq' => $serverSeq, 'last_pulled_at' => now()],
        );
    }
}
