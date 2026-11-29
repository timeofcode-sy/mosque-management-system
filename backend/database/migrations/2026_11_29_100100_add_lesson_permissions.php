<?php

use App\Support\CentralMigration;
use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * ✅ م.12.1 — صلاحياتُ الدروس الجماعية: `lessons.manage` (المدير)، و`lessons.attendance` (المدير والمشرف،
 * والأستاذُ بمفتاحٍ في بطاقته)، و`student_cards.print` (المدير والمشرف). الأدوارُ الشاملة تأخذها بالنجمة.
 */
return new class extends CentralMigration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
