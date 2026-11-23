<?php

namespace App\Support;

use App\Models\Institute;
use App\Models\Setting;

/**
 * ✅ م.11.4 — `sync_epoch` لكل معهد: الحقبةُ العامّة (`SYNC_EPOCH`) مضافاً إليها إزاحةُ المعهد.
 *
 * الجهازُ يعيد بناء مخزنه حين تتغيّر الحقبةُ التي رآها (sync_engine::_rebuildIfServerWentBack). فاستعادةُ ملف معهدٍ
 * واحد من نسخةٍ قديمة ترفع إزاحتَه وحده: تعيد أجهزتُه البناء وتُبقي طوابيرها، ولا يمسّ ذلك جهازاً في معهدٍ آخر.
 *
 * والإزاحةُ صفٌّ في `settings` داخل ملف المعهد نفسه — تسافر معه وتُستعاد معه، فتُرفع فوق أعلى القيمتين.
 */
class InstituteSyncEpoch
{
    public const string KEY = 'sync.epoch';

    public static function for(Institute $institute): int
    {
        return (int) config('nuzuln.sync.epoch') + self::offset($institute);
    }

    /**
     * الإزاحةُ في الملف المفتوح.
     */
    public static function offset(Institute $institute): int
    {
        $setting = Setting::query()
            ->where('institute_id', $institute->id)
            ->where('key', self::KEY)
            ->first();

        return (int) ($setting?->value['offset'] ?? 0);
    }

    /**
     * يرفع الإزاحةَ فوق [atLeast] — في الملف المفتوح.
     */
    public static function raiseAbove(Institute $institute, int $atLeast): int
    {
        $offset = max(self::offset($institute), $atLeast) + 1;

        Setting::query()->updateOrCreate(
            ['institute_id' => $institute->id, 'key' => self::KEY],
            ['value' => ['offset' => $offset]],
        );

        return $offset;
    }
}
