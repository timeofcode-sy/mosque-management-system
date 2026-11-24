<?php

use App\Support\CentralMigration;
use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * ✅ م.11.8 — صلاحياتُ المدير على بيانات معهده: `institute.import` (ميزة «الاستيراد من Excel») و`institute.export`
 * و`institute.close`. الأدوارُ الشاملة تأخذها بالنجمة، فالبذرةُ تُعاد لتلحقها بالقائم.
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
