<?php

namespace App\Enums;

/**
 * أين وصل طلبُ تسجيل المسجد: وصل ولم يُنظر فيه، ثم تواصلنا مع صاحبه، ثم قُبل أو اعتُذر عنه.
 */
enum RegistrationStatus: string
{
    case Pending = 'pending';
    case Contacted = 'contacted';
    case Accepted = 'accepted';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'جديد',
            self::Contacted => 'تمّ التواصل',
            self::Accepted => 'مقبول',
            self::Declined => 'معتذَر عنه',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Contacted => 'blue',
            self::Accepted => 'green',
            self::Declined => 'zinc',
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
