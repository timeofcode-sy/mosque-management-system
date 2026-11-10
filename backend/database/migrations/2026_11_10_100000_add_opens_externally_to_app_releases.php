<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إصدارٌ رابطُه **يُفتح خارج التطبيق** (صفحتُه في Google Play مثلاً) لا ملفٌّ يُنزَّل ويُثبَّت من
     * داخله. الرابطُ نفسُه في `external_url`، وهذا العمود يقول كيف يُستعمل.
     */
    public function up(): void
    {
        Schema::table('app_releases', function (Blueprint $table) {
            $table->boolean('opens_externally')->default(false)->after('external_url');
        });
    }

    public function down(): void
    {
        Schema::table('app_releases', function (Blueprint $table) {
            $table->dropColumn('opens_externally');
        });
    }
};
