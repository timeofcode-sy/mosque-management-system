<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `mosque_registrations`: طلباتُ «سجّل مسجدك» من الموقع العام، يقرؤها المشرف الأعلى والمبرمج
     * في «طلبات التسجيل» ويتواصلان مع صاحبها على واتساب.
     *
     * ليس جدولاً يُزامَن ولا يخصّ معهداً: الطلبُ يسبق المعهدَ، وقد يصير معهداً إن قُبل.
     */
    public function up(): void
    {
        Schema::create('mosque_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('mosque_name');
            $table->string('manager_name');
            $table->string('whatsapp', 32);
            $table->string('governorate', 24);
            $table->string('area');
            $table->string('audience', 16);
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mosque_registrations');
    }
};
