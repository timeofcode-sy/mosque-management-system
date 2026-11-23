<?php

use App\Support\CentralMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ✅ م.11.4 — سجلُّ النسخ الاحتياطية المرسلة: أين نسخةُ كل معهد (رسالةُ Telegram)، وبصمتُها، وعلامةُ التغيّر
 * التي يُعرف بها أنّ الملفَّ لم يتغيّر بعدها فلا يُنسخ ثانية.
 *
 * مركزيٌّ لأنه عن الملفّات لا فيها: استعادةُ ملفِّ معهدٍ من نسخةٍ قديمة لا تمحو سجلَّ ما أُرسل بعدها.
 */
return new class extends CentralMigration
{
    public function up(): void
    {
        Schema::create('backup_uploads', function (Blueprint $table) {
            $table->id();
            // null = القاعدةُ المركزية أو القاعدةُ الواحدة (single).
            $table->unsignedBigInteger('institute_id')->nullable();
            $table->string('archive');
            $table->string('sha256', 64);
            $table->unsignedBigInteger('bytes');
            $table->unsignedInteger('parts')->default(1);
            $table->json('message_ids')->nullable();
            // أعلى معرّفٍ في change_log الملفّ لحظةَ النسخ — لا يُعاد نسخُ ملفٍّ لم يزد عليه.
            $table->unsignedBigInteger('marker')->nullable();
            // sent: وصل Telegram · local: لا Telegram مضبوط · failed: لم يصل والنسخةُ المحلّية باقية.
            $table->string('status', 16);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['institute_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_uploads');
    }
};
