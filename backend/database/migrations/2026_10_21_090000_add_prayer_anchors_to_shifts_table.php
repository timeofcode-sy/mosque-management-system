<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * طرفا الدوام قد يُربطان بالصلاة: «من العصر إلى المغرب»، «بعد إقامة العشاء بربع ساعة ولمدة ساعة».
 *
 * - `starts_anchor`: صلاةٌ (PrayerAnchor) أو null لساعةٍ ثابتة في `starts_at`.
 * - `ends_anchor`: صلاةٌ، أو `duration` (النهايةُ = البداية + `ends_offset` دقيقة)، أو null لساعةٍ ثابتة.
 * - `*_offset`: دقائقُ بعد الصلاة (وسالبةٌ قبلها).
 *
 * و`starts_at`/`ends_at` باقيان غيرَ فارغين: للدوام المربوط يحملان وقتَ يوم الحفظ — تقريبٌ يقرؤه تطبيقٌ لم
 * يُحدَّث بعد، والوقتُ الصحيح لكل يوم يُحسب من القاعدة (ShiftSchedule).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->string('starts_anchor', 16)->nullable()->after('ends_at');
            $table->smallInteger('starts_offset')->default(0)->after('starts_anchor');
            $table->string('ends_anchor', 16)->nullable()->after('starts_offset');
            $table->smallInteger('ends_offset')->default(0)->after('ends_anchor');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['starts_anchor', 'starts_offset', 'ends_anchor', 'ends_offset']);
        });
    }
};
