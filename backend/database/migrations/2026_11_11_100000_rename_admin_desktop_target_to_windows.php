<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 🔄 1.3.0 — تطبيقٌ واحد لكل الصفات على أندرويد وويندوز: هدفُ ويندوز اسمُه `windows` لا `admin_desktop`.
 *
 * إصداراتُ ويندوز السابقة وأجهزتُها تُنقل إلى الاسم الجديد، فتبقى في بطاقته وتُقارَن بإصداراته. ونسخُ
 * الإدارة القديمة تسأل بالاسم القديم فيُجاب عنها بالجديد (AppUpdateController).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['app_releases', 'app_installs'] as $table) {
            DB::table($table)->where('target', 'admin_desktop')->update(['target' => 'windows']);
        }
    }

    public function down(): void
    {
        foreach (['app_releases', 'app_installs'] as $table) {
            DB::table($table)->where('target', 'windows')->update(['target' => 'admin_desktop']);
        }
    }
};
