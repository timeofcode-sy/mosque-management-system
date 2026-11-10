<?php

namespace App\Enums;

/**
 * ما يُحدَّث: كلُّ حالةٍ ملفٌّ واحد يخرج من `scripts/export-apps.ps1` باسمِها نفسِه
 * (`nuzuln-<target>-<version>-b<build>.apk`)، فيُقرأ الهدفُ من اسم الملف عند رفعه.
 *
 * والهدفُ لا التطبيقُ وحده: لكلِّ منصّةٍ ملفُّها وطريقةُ تثبيتها، فلا يصحّ أن يُعرض ملفُّ ويندوز على هاتف.
 *
 * 🔄 1.3.0 — تطبيقٌ واحد لكل الصفات على أندرويد وويندوز: `windows` خلَفُ `admin_desktop` (بُدّلت صفوفُه
 * في الترحيل، ونسخُ الإدارة القديمة تسأل به فيُجاب عنها بـ`windows` — AppUpdateController)، و`admin_android`
 * باقٍ لسجلّاته القديمة وحدها: لا يُرفع له إصدارٌ جديد، وأصحابُه نُقلوا إلى «نزلاً» من المتجر.
 */
enum AppTarget: string
{
    case Mobile = 'mobile';
    case Windows = 'windows';
    case AdminAndroid = 'admin_android';

    /** اسمُ هدف ويندوز قبل 1.3.0 — يُقبل من برنامج الإدارة القديم ليحدّث نفسه إلى التطبيق الواحد. */
    public const LEGACY_WINDOWS = 'admin_desktop';

    public function label(): string
    {
        return match ($this) {
            self::Mobile => 'نزلاً · أندرويد',
            self::Windows => 'نزلاً · ويندوز',
            self::AdminAndroid => 'الإدارة · أندرويد (متوقّف)',
        };
    }

    /**
     * من يحمل هذا الهدف — سطرٌ تحت اسمه في شاشة التحديثات.
     */
    public function audience(): string
    {
        return match ($this) {
            self::Mobile => 'كلُّ الصفات على الهاتف: الأستاذ وولي الأمر والطالب والإدارة',
            self::Windows => 'كلُّ الصفات على الحاسوب',
            self::AdminAndroid => 'تطبيقُ الإدارة القديم — توقّف في 1.3.0',
        };
    }

    /** هدفٌ لا يُرفع له إصدارٌ جديد ولا تُعرض بطاقتُه. */
    public function isRetired(): bool
    {
        return $this === self::AdminAndroid;
    }

    public function platform(): string
    {
        return $this === self::Windows ? 'windows' : 'android';
    }

    /**
     * امتدادُ الملف الذي يُرفع لهذا الهدف: حزمةُ أندرويد، أو مجلّدُ ويندوز مضغوطاً.
     */
    public function extension(): string
    {
        return $this === self::Windows ? 'zip' : 'apk';
    }

    public function mimeType(): string
    {
        return $this === self::Windows ? 'application/zip' : 'application/vnd.android.package-archive';
    }

    /**
     * أيقونةُ Flux (heroicons) في بطاقة الهدف.
     */
    public function icon(): string
    {
        return $this === self::Windows ? 'computer-desktop' : 'device-phone-mobile';
    }

    /**
     * الأهدافُ العاملة: بطاقاتُ الشاشة ونموذجُ الإصدار الجديد.
     *
     * @return array<int, self>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $case) => ! $case->isRetired()));
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::active())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
