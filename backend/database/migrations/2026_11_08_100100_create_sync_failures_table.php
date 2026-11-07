<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ما رفضه `sync/push` أو أجّله، على الخادم لا على الجهاز وحده: كان الفشلُ يُعرف من شكوى صاحب الجهاز فقط.
 * وعمودا الطابور في `sync_devices` يقولان ما ينتظر على كل جهاز.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_failures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institute_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('device_uuid')->nullable();
            $table->uuid('op_uuid');
            $table->string('op_type', 64)->nullable();
            $table->boolean('transient')->default(false);
            $table->text('reason');
            $table->timestamp('created_at', 3)->useCurrent();

            $table->index(['institute_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::table('sync_devices', function (Blueprint $table) {
            $table->unsignedInteger('pending_ops')->nullable();
            $table->unsignedInteger('failed_ops')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sync_devices', function (Blueprint $table) {
            $table->dropColumn(['pending_ops', 'failed_ops']);
        });

        Schema::dropIfExists('sync_failures');
    }
};
