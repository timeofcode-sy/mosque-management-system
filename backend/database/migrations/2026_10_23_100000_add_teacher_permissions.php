<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * صلاحياتُ الأستاذ الفردية: إجراءُ الاختبارات، وتسميعُ الحديث، وتسميعُ المتون (Teacher::PERMISSIONS).
 *
 * الصلاحياتُ الثلاث يملكها المشرف فما فوق بأدوارهم. أما الأستاذ فيُؤذن له بكلٍّ منها من بطاقته
 * (العمودان أدناه)، لا بدوره كلّه: المعهدُ يختار من أساتذته من يُسمِّع المتون ومن يَسبر.
 *
 * الاختبارات مفتوحةٌ للأستاذ منذ م.7، فيبقى إذنُها قائماً لكل أستاذ (الافتراضيّ true) حتى
 * يسحبه المعهد ممن شاء. والحديثُ والمتون جديدان، فلا يملكهما أستاذٌ حتى يُؤذن له.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->boolean('can_conduct_exams')->default(true)->after('status');
            $table->boolean('can_recite_hadith')->default(false)->after('can_conduct_exams');
            $table->boolean('can_recite_mutun')->default(false)->after('can_recite_hadith');
        });

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['can_conduct_exams', 'can_recite_hadith', 'can_recite_mutun']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->whereIn('name', ['exams.conduct', 'recitations.hadith', 'recitations.mutun'])->delete();
    }
};
