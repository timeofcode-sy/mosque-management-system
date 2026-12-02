<?php

use App\Support\InstituteMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🔄 1.5.1 — درسُ المعهد كلِّه يضمّ الطلابَ بلا حلقةٍ أيضاً (`include_unassigned`): كان جمهورُه طلابَ الحلقات وحدهم،
 * فيحضر من لا حلقةَ له «ضيفاً» لا يُعدّ في «لم يُسجَّل» ولا يُكتب غائباً عند «إنهاء الدرس». ويبقى للمعهد أن يطفئه.
 */
return new class extends InstituteMigration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->boolean('include_unassigned')->default(true)->after('audience');
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn('include_unassigned');
        });
    }
};
