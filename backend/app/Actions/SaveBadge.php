<?php

namespace App\Actions;

use App\Models\Badge;
use App\Models\Institute;
use App\Support\BadgeForm;

/**
 * إنشاءُ شارةٍ في كتالوج المعهد أو تحريرُها — م.10.1. اللوحةُ و`/admin/badges` معاً.
 *
 * والقيمُ متحقَّقٌ منها بـBadgeForm::rules قبل الوصول هنا. وتحريرُ شارةٍ لا يمسّ ما مُنح منها:
 * الأوسمةُ مجمَّدة، وإنما يحكم التغييرُ ما يُمنح بعده.
 */
class SaveBadge
{
    /**
     * @param  array<string, mixed>  $validated
     */
    public function handle(Institute $institute, array $validated, ?Badge $badge = null): Badge
    {
        $badge ??= new Badge(['institute_id' => $institute->id]);

        // استمارةٌ لا ترسل الترتيب لا تنقل الشارةَ إلى رأس مجالها.
        $validated['sort_order'] ??= $badge->sort_order;

        $badge->fill(BadgeForm::attributes($validated))->save();

        return $badge;
    }
}
