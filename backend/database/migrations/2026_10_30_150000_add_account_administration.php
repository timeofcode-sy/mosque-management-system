<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * 🔄 1.1.0 — إدارةُ الحسابات بحسب الدور (AccountAdministration):
 *
 * - `users.manages_institutes`: إذنُ المبرمج لمشرف المعاهد أن يدير معاهده (إضافة وتعديل وحذف)، وإلا فهو اطّلاعٌ
 *   فقط. والافتراضيُّ نعم، فلا يفقد مشرفُ معاهدٍ قائم شيئاً بالترقية.
 * - صلاحيةُ `users.view`: المشرفُ يرى المشرفين ومديري معهده ولا يديرهم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('manages_institutes')->default(true)->after('is_active');
        });

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('manages_institutes');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->where('name', 'users.view')->delete();
    }
};
