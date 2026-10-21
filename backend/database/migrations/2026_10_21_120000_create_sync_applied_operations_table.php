<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * عمليّاتُ الأجهزة التي طُبّقت وخرج قيدُها من change_log بالضغط (mousqe:archive-change-log).
 *
 * `sync/push` يعرف العمليةَ المطبَّقة من op_uuid في change_log فيتخطّاها إن أعادها الجهاز؛ فإذا حُذف
 * قيدُها القديم بقي معرّفُها ههنا، فلا تُطبَّق عمليةٌ مرّتين ولو أعادها جهازٌ بعد شهر.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_applied_operations', function (Blueprint $table) {
            $table->uuid('op_uuid')->primary();
            $table->timestamp('applied_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_applied_operations');
    }
};
