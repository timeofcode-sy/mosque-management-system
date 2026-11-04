<?php

namespace App\Support;

use App\Enums\BadgePeriod;
use App\Enums\Weekday;
use App\Models\Course;
use App\Models\Institute;
use Illuminate\Support\Carbon;

/**
 * فترةُ شارةٍ دوريّة: من أيّ يومٍ إلى أيّ يوم — م.10.1.
 *
 * - **الأسبوع** سبعةُ أيام تنتهي بـ`week_ends_on` من إعدادات المعهد.
 * - **الشهر** الشهر الميلادي.
 * - **الدورة** من `starts_on` إلى `ends_on`، ولا فترةَ لدورةٍ بلا تاريخ نهاية.
 */
final class BadgeWindow
{
    public function __construct(
        public readonly BadgePeriod $period,
        public readonly Carbon $start,
        public readonly Carbon $end,
    ) {}

    /**
     * الفترة التي تحوي اليوم المعطى — «هذا الأسبوع» لشاشة التقدّم.
     */
    public static function containing(BadgePeriod $period, Carbon $day, Institute $institute): ?self
    {
        $day = $day->copy()->startOfDay();

        return match ($period) {
            BadgePeriod::Week => self::weekEndingOnOrAfter($day, BadgeSettings::for($institute)->weekEndsOn()),
            BadgePeriod::Month => new self($period, $day->copy()->startOfMonth(), $day->copy()->endOfMonth()->startOfDay()),
            BadgePeriod::Course => self::ofCourse(
                Course::query()->where('institute_id', $institute->id)->current()->first(),
            ),
        };
    }

    /**
     * آخرُ فترةٍ انتهت قبل اليوم المعطى — ما يمنحه الأمر المجدول.
     *
     * والإغلاقُ «قبل اليوم» لا «أمس» بالضبط: إن فات الخادمَ يومٌ (توقّفٌ، أو cron معطّل) مُنحت
     * الفترةُ في اليوم التالي، والقيدُ الفريد يحرس من التكرار.
     */
    public static function lastClosedBefore(BadgePeriod $period, Carbon $today, Institute $institute): ?self
    {
        $today = $today->copy()->startOfDay();

        return match ($period) {
            BadgePeriod::Week => self::weekEndingOnOrAfter(
                $today->copy()->subDays(7),
                BadgeSettings::for($institute)->weekEndsOn(),
            ),
            BadgePeriod::Month => new self(
                $period,
                $today->copy()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay(),
            ),
            BadgePeriod::Course => self::ofCourse(
                Course::query()
                    ->where('institute_id', $institute->id)
                    ->whereNotNull('ends_on')
                    ->where('ends_on', '<', $today->toDateString())
                    ->orderByDesc('ends_on')
                    ->first(),
            ),
        };
    }

    public function from(): string
    {
        return $this->start->toDateString();
    }

    public function to(): string
    {
        return $this->end->toDateString();
    }

    public function hasEndedBefore(Carbon $day): bool
    {
        return $this->end->lt($day->copy()->startOfDay());
    }

    /**
     * أوّلُ أسبوعٍ ينتهي في اليوم المعطى أو بعده — «الأسبوع الذي يحوي اليوم».
     */
    private static function weekEndingOnOrAfter(Carbon $day, Weekday $endsOn): self
    {
        $end = $day->copy()->addDays(($endsOn->value - $day->dayOfWeek + 7) % 7);

        return new self(BadgePeriod::Week, $end->copy()->subDays(6), $end);
    }

    private static function ofCourse(?Course $course): ?self
    {
        if ($course?->starts_on === null || $course->ends_on === null) {
            return null;
        }

        return new self(BadgePeriod::Course, $course->starts_on->copy()->startOfDay(), $course->ends_on->copy()->startOfDay());
    }
}
