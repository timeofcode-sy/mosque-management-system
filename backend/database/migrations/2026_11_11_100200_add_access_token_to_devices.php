<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🔄 1.3.0 — توكنُ الدخول الذي سجّل الإشعار: الخروجُ يحذف صفَّه فيتوقّف إشعارُ ذلك الجهاز وحده. كان الخروجُ
 * يُبطل التوكنَ ويُبقي الإشعار، فيبقى هاتفُ العائلة يتلقّى إشعاراتِ أبٍ خرج منه.
 *
 * فارغٌ لما سُجّل قبل 1.3.0، ويمتلئ حين يعيد الجهازُ تسجيلَه بعد التحديث (RegisterDevice).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->unsignedBigInteger('personal_access_token_id')->nullable()->after('user_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropIndex(['personal_access_token_id']);
            $table->dropColumn('personal_access_token_id');
        });
    }
};
