<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Models\User;
use App\Support\InstituteFeatures;
use App\Support\InstituteLimits;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ✅ م.11.5d — يعدّل الفريقُ حدودَ المعهد وميزاتِه، ويُسجَّل كلُّ تغييرٍ ومن أجراه (institute_events).
 *
 * للفريق وحده كإيقاف المعهد. الحدُّ الفارغ «بلا حد»، والميزةُ تُحفظ بحالتها صراحةً.
 */
class UpdateInstitutePlan
{
    /**
     * @param  array<string, mixed>  $limits  مفتاحٌ من InstituteLimits::KEYS ⇐ عددٌ أو فارغ
     * @param  array<string, mixed>  $features  مفتاحٌ من InstituteFeatures::catalog() ⇐ مفعّلةٌ أم لا
     */
    public function handle(User $actor, Institute $institute, array $limits, array $features): void
    {
        if (! $actor->hasGlobalRole()) {
            throw new RuntimeException('حدودُ المعهد وميزاتُه قرارُ فريق نزلاً وحده.');
        }

        $newLimits = [];

        foreach (InstituteLimits::KEYS as $key) {
            $value = $limits[$key] ?? null;
            $newLimits[$key] = $value === null || $value === '' ? null : max(0, (int) $value);
        }

        $newFeatures = [];

        foreach (array_keys(InstituteFeatures::catalog()) as $feature) {
            $newFeatures[$feature] = (bool) ($features[$feature] ?? true);
        }

        $oldLimits = array_merge(array_fill_keys(InstituteLimits::KEYS, null), $institute->limits ?? []);
        $oldFeatures = array_map(fn (string $feature): bool => InstituteFeatures::enabled($institute, $feature), array_combine(array_keys($newFeatures), array_keys($newFeatures)));

        if ($oldLimits == $newLimits && $oldFeatures == $newFeatures) {
            return;
        }

        DB::transaction(function () use ($actor, $institute, $newLimits, $newFeatures, $oldLimits, $oldFeatures): void {
            $institute->forceFill(['limits' => $newLimits, 'features' => $newFeatures])->save();

            if ($oldLimits != $newLimits) {
                $this->record($actor, $institute, InstituteEvent::LIMITS_CHANGED, $oldLimits, $newLimits);
            }

            if ($oldFeatures != $newFeatures) {
                $this->record($actor, $institute, InstituteEvent::FEATURES_CHANGED, $oldFeatures, $newFeatures);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     */
    private function record(User $actor, Institute $institute, string $event, array $from, array $to): void
    {
        InstituteEvent::create([
            'institute_id' => $institute->id,
            'actor_user_id' => $actor->id,
            'event' => $event,
            'data' => ['from' => $from, 'to' => $to],
        ]);
    }
}
