<?php

namespace App\Enums;

/**
 * نوعا التسميع: حفظٌ وتلاوة — ولكلٍّ منهما نقاطُ صفحته في إعدادات المعهد.
 *
 * 🔄 كانت «المراجعة» نوعاً ثالثاً، فوُحِّد النظام على نوعين في الموقع والتطبيقات معاً، وصارت
 * المراجعاتُ المسجَّلة تلاوةً (ترحيل 2026_10_20). ويُقبل `murajaa` من تطبيقٍ لم يُحدَّث بعد تلاوةً.
 */
enum MemorizationType: string
{
    case Hifz = 'hifz';
    case Tilawah = 'tilawah';

    /**
     * النوعُ من قيمةٍ وصلت من نموذجٍ أو جهاز — والمراجعةُ القديمة تلاوة، والمجهولُ حفظ.
     */
    public static function fromInput(?string $value): self
    {
        return $value === 'murajaa' ? self::Tilawah : (self::tryFrom((string) $value) ?? self::Hifz);
    }

    public function label(): string
    {
        return match ($this) {
            self::Hifz => 'حفظ',
            self::Tilawah => 'تلاوة',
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
