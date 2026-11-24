<?php

namespace App\Enums;

/**
 * ✅ م.11.5 — حالةُ المعهد بيد الفريق: يعمل، أو أوقفه الفريقُ (إساءةٌ أو طلبُ صاحبه)، أو أُرشف تمهيداً لحذفه.
 *
 * غيرُ `is_active` الذي يبدّله مديرُ المعهد نفسُه: الموقوفُ والمؤرشفُ لا يدخلهما أحدٌ من أهلهما، والفريقُ يدخلهما.
 */
enum InstituteStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'يعمل',
            self::Suspended => 'موقوف',
            self::Archived => 'مؤرشف',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'lime',
            self::Suspended => 'red',
            self::Archived => 'zinc',
        };
    }

    /**
     * ما يُقال لصاحب حسابٍ في معهدٍ لا يعمل — في الدخول وفي كل طلبٍ بعده.
     */
    public function blockedMessage(?string $reason = null): string
    {
        // ✅ م.11.7 — تطبيقاتُ 1.3 تقرأ كلَّ 403 فيها «مقفل» قفلاً للحساب فتمسح مخزنَها وطابورَها (api_client.dart).
        // والسببُ نصٌّ حرٌّ يكتبه الفريق، فلا تصلها الكلمةُ منه أبداً.
        $reason = $reason === null ? null : str_replace('مقفل', 'موقوف', $reason);

        return match ($this) {
            self::Active => '',
            self::Suspended => 'أُوقف هذا المعهد'.(filled($reason) ? ": {$reason}" : '').'. تواصل مع فريق نزلاً.',
            self::Archived => 'هذا المعهد مؤرشف ولا يُدخَل إليه. تواصل مع فريق نزلاً.',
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
