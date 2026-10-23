<?php

namespace App\Enums;

enum CurriculumType: string
{
    case Quran = 'quran';
    case Hadith = 'hadith';
    case Mutun = 'mutun';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Quran => 'القرآن الكريم',
            self::Hadith => 'الحديث الشريف',
            self::Mutun => 'المتون العلمية',
            self::Custom => 'منهج مخصّص',
        };
    }

    /**
     * أقسامُ صفحة التسميع بترتيبها فيها — والقرآن أوّلها ومختارُها دائماً.
     *
     * @return array<int, self>
     */
    public static function recitable(): array
    {
        return [self::Quran, self::Hadith, self::Mutun];
    }

    /**
     * اسمُ القسم على زرّه في صفحة التسميع.
     */
    public function recitationLabel(): string
    {
        return match ($this) {
            self::Quran => 'القرآن',
            self::Hadith => 'الحديث',
            self::Mutun => 'المتون',
            self::Custom => 'مخصّص',
        };
    }

    /**
     * وحدةُ المدى في القسم: يُسمَّع الحديثُ بأرقام أحاديثه، والمتنُ بأرقام أبياته.
     */
    public function unitLabel(): string
    {
        return match ($this) {
            self::Hadith => 'حديث',
            self::Mutun => 'بيت',
            default => 'آية',
        };
    }

    /**
     * مفتاحُ عدّاد البند في `curriculum_items.meta` — منه حدُّ المدى ومضروبُ النقاط.
     */
    public function unitMetaKey(): ?string
    {
        return match ($this) {
            self::Hadith => 'hadiths',
            self::Mutun => 'abyat',
            default => null,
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
