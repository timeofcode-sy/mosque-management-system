<?php

namespace App\Enums;

enum StudentStatus: string
{
    case Active = 'active';
    case Dismissed = 'dismissed';
    case Withdrawn = 'withdrawn';

    /**
     * قيمٌ سابقة لم تعد حالاتٍ — وتطبيقُ الإدارة قبل 1.0.3 ما زال يرسلها، و`left` لم تكن حالةً
     * في الخادم أصلاً فكان الطالبُ المحفوظ بها يُسقط كلَّ صفحةٍ تقرؤه (500).
     *
     * @var array<string, self>
     */
    public const LEGACY = [
        'suspended' => self::Dismissed,
        'graduated' => self::Withdrawn,
        'left' => self::Withdrawn,
    ];

    public function label(): string
    {
        return match ($this) {
            self::Active => 'نشط',
            self::Dismissed => 'مفصول',
            self::Withdrawn => 'منسحب',
        };
    }

    /**
     * الحالةُ من نصٍّ واردٍ من جهاز: القيمةُ الحالية كما هي، والسابقةُ بمقابلها، وما سواهما null.
     */
    public static function fromInput(mixed $value): ?self
    {
        if (! is_string($value)) {
            return null;
        }

        return self::tryFrom($value) ?? self::LEGACY[$value] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
