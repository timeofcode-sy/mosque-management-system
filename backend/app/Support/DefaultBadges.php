<?php

namespace App\Support;

use App\Enums\BadgeCategory;
use App\Enums\BadgeKind;
use App\Enums\BadgeMetric;
use App\Enums\BadgePeriod;
use App\Enums\BadgeScope;
use App\Enums\BadgeTier;

/**
 * الكتالوجُ الذي يبدأ به كلُّ معهد — م.10.1.
 *
 * `key` ثابتٌ لا يتغيّر بتعديل الاسم: به تعرف إعادةُ البذر ما بُذر فلا تكرّره ولا تمسّ ما عدّله
 * المعهد. وشاراتُ المكتبة تبقى فعّالةً ولو لم تُفعَّل المكتبة: مقاييسُها صفرٌ بلا إعارات فلا تُمنح.
 */
final class DefaultBadges
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        $sort = 0;

        return array_map(function (array $badge) use (&$sort): array {
            $sort += 10;

            $merged = [
                'description' => null,
                'tier' => BadgeTier::Bronze,
                'metric' => null,
                'threshold' => null,
                'period' => null,
                'scope' => null,
                'top_n' => 1,
                'min_value' => null,
                'min_sessions' => null,
                'teacher_can_award' => false,
                'sort_order' => $sort,
                ...$badge,
            ];

            $merged['category'] ??= $merged['metric']?->category() ?? BadgeCategory::General;

            return $merged;
        }, [
            // أوائل الأسبوع — في كل حلقة.
            self::leader('week-hifz', 'الأكثر حفظاً', 'mushaf', BadgeMetric::HifzLines, BadgePeriod::Week, BadgeScope::Circle, minValue: 1),
            self::leader('week-tilawah', 'الأكثر تلاوة', 'voice', BadgeMetric::TilawahLines, BadgePeriod::Week, BadgeScope::Circle, minValue: 1),
            self::leader('week-adab', 'الأكثر أدباً', 'heart', BadgeMetric::Adab, BadgePeriod::Week, BadgeScope::Circle, minValue: 1),
            self::leader('week-star', 'نجم الحلقة', 'star', BadgeMetric::TotalPoints, BadgePeriod::Week, BadgeScope::Circle, minValue: 1, tier: BadgeTier::Silver),

            // أوائل الشهر والدورة — في مستوى الحلقات.
            self::leader('month-knight', 'فارس الشهر', 'trophy', BadgeMetric::TotalPoints, BadgePeriod::Month, BadgeScope::Level, minValue: 1, topN: 3, tier: BadgeTier::Silver),
            self::leader('month-reader', 'قارئ الشهر', 'book', BadgeMetric::LibraryPoints, BadgePeriod::Month, BadgeScope::Level, minValue: 1, tier: BadgeTier::Silver),
            self::leader('course-knight', 'فارس الدورة', 'crown', BadgeMetric::TotalPoints, BadgePeriod::Course, BadgeScope::Level, minValue: 1, topN: 3, tier: BadgeTier::Gold),
            self::leader('course-hafiz', 'حافظ الدورة', 'crown', BadgeMetric::HifzLines, BadgePeriod::Course, BadgeScope::Level, minValue: 1, tier: BadgeTier::Gold),

            // الانتظام — لكلّ من بلغه.
            [
                'key' => 'month-full-attendance', 'name' => 'الحضور الكامل', 'icon' => 'calendar',
                'kind' => BadgeKind::Streak, 'metric' => BadgeMetric::AttendanceRate, 'threshold' => 100,
                'period' => BadgePeriod::Month, 'min_sessions' => 4, 'tier' => BadgeTier::Silver,
                'description' => 'حضر كلَّ جلسات الشهر.',
            ],
            [
                'key' => 'month-punctual', 'name' => 'المنضبط', 'icon' => 'clock',
                'kind' => BadgeKind::Streak, 'metric' => BadgeMetric::Punctuality, 'threshold' => 100,
                'period' => BadgePeriod::Month, 'min_sessions' => 4,
                'description' => 'حضر كلَّ جلسات الشهر في وقتها دون تأخير.',
            ],
            self::milestone('streak-30', '30 جلسة متتالية', 'flame', BadgeMetric::AttendanceStreak, 30, BadgeTier::Gold),

            // عتبات القرآن.
            self::milestone('juz-1', 'أتمّ جزءاً', 'mushaf', BadgeMetric::JuzMemorized, 1),
            self::milestone('juz-5', 'خمسة أجزاء', 'mushaf', BadgeMetric::JuzMemorized, 5, BadgeTier::Silver),
            self::milestone('juz-10', 'عشرة أجزاء', 'mushaf', BadgeMetric::JuzMemorized, 10, BadgeTier::Silver),
            self::milestone('juz-15', 'نصف القرآن', 'mushaf', BadgeMetric::JuzMemorized, 15, BadgeTier::Gold),
            self::milestone('juz-30', 'الختمة', 'crown', BadgeMetric::JuzMemorized, 30, BadgeTier::Gold),
            self::milestone('exam-1', 'اجتاز أوّل اختبار جزء', 'certificate', BadgeMetric::JuzExams, 1),

            // الحديث والمتون.
            self::milestone('hadith-40', 'الأربعون', 'certificate', BadgeMetric::HadithMemorized, 40, BadgeTier::Silver),
            self::milestone('hadith-100', 'مئة حديث', 'certificate', BadgeMetric::HadithMemorized, 100, BadgeTier::Gold),
            self::milestone('mutun-50', 'خمسون بنداً من المتون', 'certificate', BadgeMetric::MutunMemorized, 50, BadgeTier::Silver),

            // المكتبة.
            self::milestone('books-1', 'أوّل كتاب', 'book', BadgeMetric::LibraryBooks, 1),
            self::milestone('books-5', 'خمسة كتب', 'book', BadgeMetric::LibraryBooks, 5),
            self::milestone('books-10', 'عشرة كتب', 'bookshelf', BadgeMetric::LibraryBooks, 10, BadgeTier::Silver),
            self::milestone('books-25', 'خمسة وعشرون كتاباً', 'bookshelf', BadgeMetric::LibraryBooks, 25, BadgeTier::Gold),
            self::milestone('pages-1000', 'ألف صفحة', 'book', BadgeMetric::LibraryPages, 1000, BadgeTier::Silver),
            self::milestone('shelves-3', 'قارئ متنوّع', 'sparkle', BadgeMetric::LibraryShelves, 3),
            self::milestone('summaries-5', 'الملخِّص', 'lightbulb', BadgeMetric::LibrarySummaries, 5, BadgeTier::Silver),
            self::milestone('activity-1', 'المسرحيّ', 'sparkle', BadgeMetric::LibraryActivities, 1),
            self::milestone('challenge-1', 'بطل تحدٍّ', 'trophy', BadgeMetric::ChallengesCompleted, 1, BadgeTier::Silver),

            // يدوية — يمنحها الأستاذ لطلاب حلقته والمشرفُ لأي طالب.
            self::manual('volunteer', 'متطوّع', 'hand', BadgeCategory::Service),
            self::manual('good-manners', 'خُلُقٌ حسن', 'heart', BadgeCategory::Behavior),
            self::manual('initiative', 'صاحب مبادرة', 'lightbulb', BadgeCategory::Service),
            self::manual('teacher-aid', 'عون الأستاذ', 'hand', BadgeCategory::Service),
            self::manual('beautiful-voice', 'صوتٌ حسن', 'voice', BadgeCategory::Quran),
            self::manual('competition', 'مشارك في مسابقة', 'trophy', BadgeCategory::General, teacher: false),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function leader(
        string $key,
        string $name,
        string $icon,
        BadgeMetric $metric,
        BadgePeriod $period,
        BadgeScope $scope,
        float $minValue,
        int $topN = 1,
        BadgeTier $tier = BadgeTier::Bronze,
    ): array {
        return [
            'key' => $key, 'name' => $name, 'icon' => $icon, 'tier' => $tier,
            'kind' => BadgeKind::PeriodLeader, 'metric' => $metric, 'period' => $period, 'scope' => $scope,
            'top_n' => $topN, 'min_value' => $minValue,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function milestone(string $key, string $name, string $icon, BadgeMetric $metric, float $threshold, BadgeTier $tier = BadgeTier::Bronze): array
    {
        return [
            'key' => $key, 'name' => $name, 'icon' => $icon, 'tier' => $tier,
            'kind' => BadgeKind::Milestone, 'metric' => $metric, 'threshold' => $threshold,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function manual(string $key, string $name, string $icon, BadgeCategory $category, bool $teacher = true): array
    {
        return [
            'key' => $key, 'name' => $name, 'icon' => $icon, 'category' => $category,
            'kind' => BadgeKind::Manual, 'teacher_can_award' => $teacher,
        ];
    }
}
