<?php

namespace App\Enums;

/**
 * ما تقيسه الشارة الآلية. كلُّ مقياس يُحسب في App\Queries\BadgeMetricQuery لطلابٍ كثيرين
 * دفعةً واحدة ضمن مدى تواريخ — ويعيد استعمال ما يحسبه النظام أصلاً لا حساباً موازياً.
 */
enum BadgeMetric: string
{
    case HifzLines = 'hifz_lines';
    case TilawahLines = 'tilawah_lines';
    case Recitations = 'recitations';
    case JuzMemorized = 'juz_memorized';
    case JuzExams = 'juz_exams';
    case HadithMemorized = 'hadith_memorized';
    case MutunMemorized = 'mutun_memorized';
    case Adab = 'adab';
    case TotalPoints = 'total_points';
    case AttendanceRate = 'attendance_rate';
    case Punctuality = 'punctuality';
    case AttendanceStreak = 'attendance_streak';
    case LibraryBooks = 'library_books';
    case LibraryPages = 'library_pages';
    case LibrarySummaries = 'library_summaries';
    case LibraryActivities = 'library_activities';
    case LibraryShelves = 'library_shelves';
    case LibraryPoints = 'library_points';
    case ChallengesCompleted = 'challenges_completed';

    public function label(): string
    {
        return match ($this) {
            self::HifzLines => 'أسطر الحفظ الجديد',
            self::TilawahLines => 'أسطر التلاوة',
            self::Recitations => 'عدد التسميعات',
            self::JuzMemorized => 'الأجزاء المحفوظة',
            self::JuzExams => 'اختبارات الأجزاء',
            self::HadithMemorized => 'الأحاديث المحفوظة',
            self::MutunMemorized => 'بنود المتون المحفوظة',
            self::Adab => 'الأدب (الثناء − التنبيه)',
            self::TotalPoints => 'مجموع النقاط',
            self::AttendanceRate => 'نسبة الحضور %',
            self::Punctuality => 'نسبة الحضور في الوقت %',
            self::AttendanceStreak => 'أطول حضور متتالٍ',
            self::LibraryBooks => 'الكتب المقروءة',
            self::LibraryPages => 'الصفحات المقروءة',
            self::LibrarySummaries => 'التلخيصات',
            self::LibraryActivities => 'المسرحيات والأنشطة',
            self::LibraryShelves => 'تصنيفات الكتب المقروءة',
            self::LibraryPoints => 'نقاط المكتبة',
            self::ChallengesCompleted => 'تحدّيات القراءة',
        };
    }

    /**
     * وحدة القيمة في نصّ المنح: «42 سطراً»، «3 أجزاء».
     */
    public function unit(): string
    {
        return match ($this) {
            self::HifzLines, self::TilawahLines => 'سطراً',
            self::Recitations => 'تسميعاً',
            self::JuzMemorized => 'جزءاً',
            self::JuzExams => 'اختباراً',
            self::HadithMemorized => 'حديثاً',
            self::MutunMemorized => 'بنداً',
            self::Adab => 'ثناءً',
            self::TotalPoints, self::LibraryPoints => 'نقطة',
            self::AttendanceRate, self::Punctuality => '%',
            self::AttendanceStreak => 'جلسة',
            self::LibraryBooks => 'كتاباً',
            self::LibraryPages => 'صفحة',
            self::LibrarySummaries => 'تلخيصاً',
            self::LibraryActivities => 'نشاطاً',
            self::LibraryShelves => 'تصنيفاً',
            self::ChallengesCompleted => 'تحدّياً',
        };
    }

    /**
     * القيمةُ كما تُعرض: الأسطرُ والأعدادُ صحيحة («15 سطراً» لا «15.23»)، والنقاطُ والنِّسَب بمنزلةٍ عشرية.
     */
    public function rounded(float $value): float
    {
        return match ($this) {
            self::TotalPoints, self::LibraryPoints, self::AttendanceRate, self::Punctuality => round($value, 1),
            default => round($value),
        };
    }

    public function category(): BadgeCategory
    {
        return match ($this) {
            self::HifzLines, self::TilawahLines, self::Recitations, self::JuzMemorized => BadgeCategory::Quran,
            self::JuzExams => BadgeCategory::Exams,
            self::HadithMemorized => BadgeCategory::Hadith,
            self::MutunMemorized => BadgeCategory::Mutun,
            self::Adab => BadgeCategory::Behavior,
            self::TotalPoints => BadgeCategory::General,
            self::AttendanceRate, self::Punctuality, self::AttendanceStreak => BadgeCategory::Attendance,
            default => BadgeCategory::Library,
        };
    }

    /**
     * النِّسَب تصلح للانتظام وحده: لا عتبةَ تراكمية لنسبة، ولا تنافسَ فيها بلا حدٍّ أدنى للجلسات.
     */
    public function isRate(): bool
    {
        return $this === self::AttendanceRate || $this === self::Punctuality;
    }

    public function isLibrary(): bool
    {
        return $this->category() === BadgeCategory::Library;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
