<?php

namespace App\Enums;

/**
 * كيف تُنال الشارة.
 *
 * - **عتبة**: مقياسٌ تراكميّ يبلغ حدّاً فتُمنح مرّةً واحدة في عمر الطالب («أتمّ خمسة أجزاء»).
 * - **أوائل فترة**: الأعلى في مقياسٍ خلال أسبوعٍ أو شهرٍ أو دورة داخل نطاق («الأكثر أدباً في حلقته هذا الأسبوع»).
 * - **انتظام**: شرطٌ يتحقّق في فترةٍ كاملة لكلّ من بلغه، بلا تنافس («الحضور الكامل هذا الشهر»).
 * - **يدوية**: يمنحها الأستاذ أو المشرف بيده («متطوّع»).
 */
enum BadgeKind: string
{
    case Milestone = 'milestone';
    case PeriodLeader = 'period_leader';
    case Streak = 'streak';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Milestone => 'عتبة إنجاز',
            self::PeriodLeader => 'أوائل الفترة',
            self::Streak => 'انتظام',
            self::Manual => 'يدوية',
        };
    }

    public function isAutomatic(): bool
    {
        return $this !== self::Manual;
    }

    public function isPeriodic(): bool
    {
        return $this === self::PeriodLeader || $this === self::Streak;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
