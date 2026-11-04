<?php

namespace App\Enums;

/**
 * مجال الشارة — تُجمَّع به في خزانة الطالب وتُصفّى به في الكتالوج.
 */
enum BadgeCategory: string
{
    case Quran = 'quran';
    case Hadith = 'hadith';
    case Mutun = 'mutun';
    case Attendance = 'attendance';
    case Behavior = 'behavior';
    case Exams = 'exams';
    case Library = 'library';
    case Service = 'service';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Quran => 'القرآن',
            self::Hadith => 'الحديث',
            self::Mutun => 'المتون',
            self::Attendance => 'الحضور',
            self::Behavior => 'الأدب',
            self::Exams => 'الاختبارات',
            self::Library => 'المكتبة',
            self::Service => 'التطوّع والخدمة',
            self::General => 'عامّة',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
