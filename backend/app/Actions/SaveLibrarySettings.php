<?php

namespace App\Actions;

use App\Models\Institute;
use App\Support\BadgeSettings;
use App\Support\LibrarySettings;

/**
 * يحفظ إعداداتِ المكتبة والشارات في `institutes.settings` — م.10.2.
 *
 * يُستبدل المفتاحان وحدهما (`library` و`badges`) ويبقى ما سواهما كما هو، كما يفعل InstituteForm
 * بمفاتيحه. وأوّلُ تفعيلٍ للمكتبة يبذر تصنيفاتِ البداية فلا يجد أمينُها مكتبةً بلا رفوف.
 *
 * و`institutes` صفٌّ يُزامَن، فيصل التغييرُ الأجهزةَ مع `/bootstrap` التالي.
 */
class SaveLibrarySettings
{
    public function __construct(private readonly SaveLibraryShelf $shelves) {}

    /**
     * @param  array<string, mixed>  $library  مفاتيحُ LibrarySettings (جزئيةً: ما لم يُرسل يبقى)
     * @param  array<string, mixed>|null  $badges  مفاتيحُ BadgeSettings
     */
    public function handle(Institute $institute, array $library, ?array $badges = null): Institute
    {
        $settings = (array) $institute->settings;

        $merged = array_replace_recursive(LibrarySettings::for($institute)->toArray(), $library);

        // خريطةُ أوائل المستويات تُستبدل كاملةً لا تُدمج: مستوى حُذف عددُه يعود إلى الافتراضي.
        if (array_key_exists('top_per_level', (array) ($library['leaderboard'] ?? []))) {
            $merged['leaderboard']['top_per_level'] = array_filter(
                array_map('intval', (array) $library['leaderboard']['top_per_level']),
                fn (int $top): bool => $top > 0,
            );
        }

        $settings['library'] = LibrarySettings::fromArray($merged)->toArray();
        $settings['library']['leaderboard']['top_per_level'] = (array) $settings['library']['leaderboard']['top_per_level'];

        if ($badges !== null) {
            $settings['badges'] = BadgeSettings::fromArray([...BadgeSettings::for($institute)->toArray(), ...$badges])->toArray();
        }

        $institute->forceFill(['settings' => $settings])->save();

        if ($settings['library']['enabled']) {
            $this->shelves->ensureDefaults($institute);
        }

        return $institute;
    }
}
