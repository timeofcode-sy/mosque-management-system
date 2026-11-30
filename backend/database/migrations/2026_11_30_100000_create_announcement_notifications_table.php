<?php

use App\Support\InstituteMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ✅ 2026-11-30 — إشعارُ الإعلان: سجلٌّ واحد لكل إعلانٍ أُشعر به جمهورُه (NotifyAnnouncementAudience)، فلا يُرسل
 * مرّتين — لا عند تعديله، ولا حين يمرّ أمرُ المواعيد على إعلانٍ أُرسل فورَ نشره.
 *
 * في ملف المعهد بجانب `announcements`، ولا يُزامَن: أثرٌ على الخادم لا بيانٌ يحتاجه جهاز.
 */
return new class extends InstituteMigration
{
    public function up(): void
    {
        Schema::create('announcement_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('devices')->default(0);
            $table->unsignedInteger('delivered')->default(0);
            $table->timestamp('notified_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_notifications');
    }
};
