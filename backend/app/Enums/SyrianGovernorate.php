<?php

namespace App\Enums;

/**
 * المحافظاتُ السورية الأربعَ عشرة — قائمةُ «المحافظة» في استمارة تسجيل المسجد.
 *
 * الترتيبُ هو ترتيبُ القائمة: العاصمةُ وريفُها أوّلاً، ثم الشمال فالوسط فالساحل فالجنوب فالشرق.
 */
enum SyrianGovernorate: string
{
    case Damascus = 'damascus';
    case RifDimashq = 'rif_dimashq';
    case Aleppo = 'aleppo';
    case Idlib = 'idlib';
    case Homs = 'homs';
    case Hama = 'hama';
    case Latakia = 'latakia';
    case Tartus = 'tartus';
    case Daraa = 'daraa';
    case Suwayda = 'suwayda';
    case Quneitra = 'quneitra';
    case DeirEzZor = 'deir_ez_zor';
    case Raqqa = 'raqqa';
    case Hasakah = 'hasakah';

    public function label(): string
    {
        return match ($this) {
            self::Damascus => 'دمشق',
            self::RifDimashq => 'ريف دمشق',
            self::Aleppo => 'حلب',
            self::Idlib => 'إدلب',
            self::Homs => 'حمص',
            self::Hama => 'حماة',
            self::Latakia => 'اللاذقية',
            self::Tartus => 'طرطوس',
            self::Daraa => 'درعا',
            self::Suwayda => 'السويداء',
            self::Quneitra => 'القنيطرة',
            self::DeirEzZor => 'دير الزور',
            self::Raqqa => 'الرقة',
            self::Hasakah => 'الحسكة',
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
