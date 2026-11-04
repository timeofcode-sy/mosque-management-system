<?php

namespace App\Enums;

/**
 * مستوى الإنجاز عند إرجاع كتاب — م.10.2. منه يُحسب معاملُ نقاط المكتبة.
 *
 * «إرجاعٌ دون تقييم» صفرُ نقاط: الكتابُ رجع ولم يُسأل عنه الطالب، فلا يُعدّ كتاباً مقروءاً.
 */
enum ReadingLevel: string
{
    case Returned = 'returned';
    case Read = 'read';
    case Summary = 'summary';
    case Activity = 'activity';

    public function label(): string
    {
        return match ($this) {
            self::Returned => 'إرجاع دون تقييم',
            self::Read => 'قراءة وفهم',
            self::Summary => 'تلخيص',
            self::Activity => 'مسرحية أو نشاط',
        };
    }

    /**
     * أكان الكتابُ مقروءاً حقاً؟ — ما يدخل «الكتب المقروءة» ورفَّ الطالب وتحدّياته.
     */
    public function counts(): bool
    {
        return $this !== self::Returned;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
