<?php

namespace App\Support;

use App\Enums\ReadingLevel;
use App\Models\LibraryBook;

/**
 * نقاطُ إرجاع كتاب — م.10.2، الصيغةُ المركّبة التي اختارها المالك:
 *
 *     أساسُ التصنيف × معاملُ المستوى + min(⌊الصفحات ÷ صفحاتِ النقطة⌋، السقف) + (في الموعد ؟ نقاطُ الالتزام : 0)
 *
 * و«إرجاعٌ دون تقييم» صفرٌ كلُّه، ولو أُرجع في موعده: الالتزامُ مكافأةٌ على قراءةٍ لا على إعادة كتاب.
 * ويحسبها هذا الصنف وحده — الإرجاعُ والتصحيحُ والمعاينةُ الحيّة في نافذة الإرجاع.
 */
final class LibraryPoints
{
    /**
     * @return array{base: float, multiplier: float, level: float, pages: float, on_time: float, total: float}
     */
    public static function for(LibraryBook $book, ReadingLevel $level, bool $onTime, LibrarySettings $settings): array
    {
        if (! $level->counts()) {
            return ['base' => 0.0, 'multiplier' => 0.0, 'level' => 0.0, 'pages' => 0.0, 'on_time' => 0.0, 'total' => 0.0];
        }

        $base = (float) ($book->shelf?->base_points ?? 0);
        $multiplier = $settings->levelMultiplier($level);
        $pages = (float) min(intdiv(max(0, (int) $book->pages), $settings->pagesPerPoint()), $settings->pagesCap());
        $punctuality = $onTime ? $settings->onTimePoints() : 0.0;
        $levelPoints = round($base * $multiplier, 2);

        return [
            'base' => $base,
            'multiplier' => $multiplier,
            'level' => $levelPoints,
            'pages' => $pages,
            'on_time' => $punctuality,
            'total' => round($levelPoints + $pages + $punctuality, 2),
        ];
    }
}
