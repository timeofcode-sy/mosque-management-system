<?php

use App\Support\CentralMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ✅ م.11.6 — كلُّ تسجيلٍ ذاتي سجلٌّ في «طلبات التسجيل» مربوطٌ بمعهده، فتبقى الشاشةُ سجلَّ المعاهد الجديدة للفريق.
 * و`possible_duplicate` علامةٌ لا منع: الرقمُ نفسُه أو اسمُ المسجد نفسُه في المنطقة نفسها سبقه.
 */
return new class extends CentralMigration
{
    public function up(): void
    {
        Schema::table('mosque_registrations', function (Blueprint $table) {
            $table->unsignedBigInteger('institute_id')->nullable();
            $table->boolean('possible_duplicate')->default(false);

            $table->index('institute_id');
        });
    }

    public function down(): void
    {
        Schema::table('mosque_registrations', function (Blueprint $table) {
            $table->dropIndex(['institute_id']);
            $table->dropColumn(['institute_id', 'possible_duplicate']);
        });
    }
};
