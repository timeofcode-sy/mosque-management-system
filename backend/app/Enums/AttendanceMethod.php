<?php

namespace App\Enums;

/**
 * ✅ م.12.1 — كيف سُجّل حضورُ الطالب في الدرس: بمسح بطاقته، أو بالبحث عن اسمه، أو من القائمة، أو بإنهاء الدرس
 * (من لم يُسجَّل يصير غائباً).
 */
enum AttendanceMethod: string
{
    case Scan = 'scan';
    case Search = 'search';
    case List = 'list';
    case Completion = 'completion';

    public function label(): string
    {
        return match ($this) {
            self::Scan => 'مسح البطاقة',
            self::Search => 'البحث بالاسم',
            self::List => 'من القائمة',
            self::Completion => 'عند إنهاء الدرس',
        };
    }
}
