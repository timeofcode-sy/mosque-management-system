<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * 🔄 1.3.0 — وليُّ الأمر والطالب خارجَ تيّار المزامنة: `sync/pull` يبثّ سجلَّ المعهد كلِّه، ونقاطُهما تقرأ ما
 * يخصّهما وحده. الكتالوجُ يُعاد كما تفعل ترحيلاتُ الأدوار السابقة (syncPermissions)، فتسقط `sync.pull` منهما
 * على الخادم القائم ([RolesAndPermissionsSeeder]).
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId(null);

        foreach (['guardian', 'student'] as $role) {
            Role::findByName($role, 'web')->givePermissionTo('sync.pull');
        }

        $registrar->forgetCachedPermissions();
    }
};
