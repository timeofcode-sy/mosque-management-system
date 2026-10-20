<?php

namespace App\Support;

use App\Enums\PrayerAnchor;
use App\Models\Shift;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * وقتا الدوام ليومٍ بعينه: ساعةٌ ثابتة، أو صلاةٌ ذلك اليوم مع إزاحة، أو (للنهاية) مدّةٌ بعد البداية.
 *
 * مواقيتُ الصلاة تتبدّل كل يوم، فالدوامُ المربوط بها يتبدّل معها — ومعه مرجعُ دقائق التأخير (LateMinutes).
 *
 * ⚠️ نظيرُه في العميل `ShiftSchedule` في packages/mousqe_core بالقاعدة نفسِها.
 */
class ShiftSchedule
{
    /** نهايةٌ هي «البداية + `ends_offset` دقيقة». */
    public const DURATION = 'duration';

    /**
     * بدايةُ الدوام ذلك اليوم بصيغة `HH:MM`.
     */
    public static function startsOn(Shift $shift, DateTimeInterface|string $date): string
    {
        return PrayerTimes::clock(self::startMinutes($shift, $date));
    }

    /**
     * نهايةُ الدوام ذلك اليوم بصيغة `HH:MM`.
     */
    public static function endsOn(Shift $shift, DateTimeInterface|string $date): string
    {
        return PrayerTimes::clock(self::endMinutes($shift, $date));
    }

    /**
     * بدايةُ الدوام بدقائق منذ منتصف الليل.
     */
    public static function startMinutes(Shift $shift, DateTimeInterface|string $date): int
    {
        $anchor = $shift->starts_anchor;

        return $anchor instanceof PrayerAnchor
            ? self::prayers($shift)->minutesOf($anchor, $date) + (int) $shift->starts_offset
            : self::clockMinutes((string) $shift->starts_at);
    }

    /**
     * نهايةُ الدوام بدقائق منذ منتصف الليل.
     */
    public static function endMinutes(Shift $shift, DateTimeInterface|string $date): int
    {
        $anchor = (string) $shift->ends_anchor;

        return match (true) {
            $anchor === self::DURATION => self::startMinutes($shift, $date) + (int) $shift->ends_offset,
            PrayerAnchor::tryFrom($anchor) !== null => self::prayers($shift)->minutesOf(PrayerAnchor::from($anchor), $date) + (int) $shift->ends_offset,
            default => self::clockMinutes((string) $shift->ends_at),
        };
    }

    /**
     * هل يتبدّل الدوامُ بتبدّل المواقيت؟ — فيُعرض «وقتُ اليوم» بجانب قاعدته.
     */
    public static function followsPrayer(Shift $shift): bool
    {
        return $shift->starts_anchor instanceof PrayerAnchor || PrayerAnchor::tryFrom((string) $shift->ends_anchor) !== null;
    }

    /**
     * القاعدةُ بالعربية: «بعد العشاء بـ15 دقيقة ← لمدة 60 دقيقة»، «08:00 ← 13:00».
     */
    public static function describe(Shift $shift): string
    {
        $start = $shift->starts_anchor instanceof PrayerAnchor
            ? self::relative($shift->starts_anchor->label(), (int) $shift->starts_offset)
            : substr((string) $shift->starts_at, 0, 5);

        $endAnchor = (string) $shift->ends_anchor;

        $end = match (true) {
            $endAnchor === self::DURATION => 'لمدة '.(int) $shift->ends_offset.' دقيقة',
            PrayerAnchor::tryFrom($endAnchor) !== null => self::relative(PrayerAnchor::from($endAnchor)->label(), (int) $shift->ends_offset),
            default => substr((string) $shift->ends_at, 0, 5),
        };

        return $start.' ← '.$end;
    }

    /**
     * يكتب في `starts_at`/`ends_at` وقتَ [$date] لدوامٍ مربوطٍ بالصلاة — تقريبٌ يقرؤه من لم يُحدَّث بعد.
     */
    public static function stampTimes(Shift $shift, DateTimeInterface|string|null $date = null): void
    {
        $date ??= Carbon::today();

        $shift->starts_at = self::startsOn($shift, $date);
        $shift->ends_at = self::endsOn($shift, $date);
    }

    private static function relative(string $prayer, int $offset): string
    {
        return match (true) {
            $offset === 0 => $prayer,
            $offset > 0 => "بعد {$prayer} بـ{$offset} دقيقة",
            default => 'قبل '.$prayer.' بـ'.abs($offset).' دقيقة',
        };
    }

    private static function prayers(Shift $shift): PrayerTimes
    {
        return PrayerTimes::for($shift->course?->institute);
    }

    private static function clockMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', array_pad(explode(':', $time), 2, 0));

        return $hours * 60 + $minutes;
    }
}
