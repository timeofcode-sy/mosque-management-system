<?php

namespace App\Actions;

use App\Models\Badge;
use App\Models\Institute;
use App\Support\DefaultBadges;

/**
 * يملأ كتالوجَ معهدٍ بالشارات الافتراضية — م.10.1.
 *
 * يُضيف ما لم يُبذر بعد (بـ`key`، ومعه المحذوف حذفاً ليّناً) ولا يمسّ ما بُذر: معهدٌ غيّر عتبةً
 * أو أوقف شارةً أو حذفها لا تُعاد إليه بعد كلّ ترقية.
 */
class SeedDefaultBadges
{
    /**
     * @return int عددُ الشارات المضافة
     */
    public function handle(Institute $institute): int
    {
        $seeded = Badge::withTrashed()
            ->where('institute_id', $institute->id)
            ->whereNotNull('key')
            ->pluck('key')
            ->flip();

        $added = 0;

        foreach (DefaultBadges::all() as $badge) {
            if ($seeded->has($badge['key'])) {
                continue;
            }

            Badge::create([...$badge, 'institute_id' => $institute->id, 'is_active' => true]);
            $added++;
        }

        return $added;
    }

    /**
     * يبذر معهداً لم يُبذر قطّ — ويترك من له كتالوجٌ (ولو حذفه كلَّه) على حاله.
     */
    public function ensure(Institute $institute): void
    {
        if (Badge::withTrashed()->where('institute_id', $institute->id)->doesntExist()) {
            $this->handle($institute);
        }
    }
}
