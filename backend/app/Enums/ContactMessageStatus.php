<?php

namespace App\Enums;

/**
 * أين وصلت رسالةُ «تواصل معنا»: وصلت ولم تُقرأ، ثم قُرئت، ثم رُدّ على صاحبها.
 */
enum ContactMessageStatus: string
{
    case New = 'new';
    case Read = 'read';
    case Replied = 'replied';

    public function label(): string
    {
        return match ($this) {
            self::New => 'جديدة',
            self::Read => 'مقروءة',
            self::Replied => 'تمّ الرد',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'amber',
            self::Read => 'blue',
            self::Replied => 'green',
        };
    }
}
