<?php

namespace App\Enums;

/**
 * موضوعُ رسالة «تواصل معنا»: يرتّب الصندوقَ في اللوحة ويوجّه الرسالةَ إلى من يجيب عنها.
 */
enum ContactSubject: string
{
    case Inquiry = 'inquiry';
    case Support = 'support';
    case Demo = 'demo';
    case Partnership = 'partnership';
    case Suggestion = 'suggestion';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Inquiry => 'استفسار عن النظام',
            self::Support => 'دعم فني',
            self::Demo => 'طلب عرض تجريبي',
            self::Partnership => 'شراكة أو تعاون',
            self::Suggestion => 'اقتراح أو ملاحظة',
            self::Other => 'أخرى',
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
