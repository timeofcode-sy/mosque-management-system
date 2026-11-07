<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * مؤشّرُ السحب يصير عدّاداً لكل نطاق بدل `change_log.id`.
 *
 * `id` يصلح مؤشّراً ما دام الكاتبُ واحداً (SQLite). وعلى InnoDB يُمنح المعرّفُ عند الإدراج لا عند
 * الالتزام، فمعاملةٌ أخذت رقماً أصغر قد تلتزم بعد أن قرأ الجهازُ رقماً أكبر، فلا يراها أبداً.
 *
 * الصفوفُ القائمة تأخذ `scope_seq = id`، ويبدأ عدّادُ كل نطاق من أعلى `id` فيه: مؤشّراتُ الأجهزة
 * الميدانية تبقى صحيحة بلا تحديث. والقاعدةُ الجديدة أخذت العمودين من ترحيل إنشاء الجدول، فلا عملَ لها هنا.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sync_sequences')) {
            return;
        }

        Schema::create('sync_sequences', function (Blueprint $table) {
            $table->string('scope_key')->primary();
            $table->unsignedBigInteger('last_seq')->default(0);
            // ما فوقه أرقامٌ متتالية بلا فجوة، وما دونه معرّفاتٌ قديمة: عليه يقوم فحصُ sync:audit.
            $table->unsignedBigInteger('baseline_seq')->default(0);
        });

        Schema::table('change_log', function (Blueprint $table) {
            $table->unsignedBigInteger('scope_seq')->nullable()->after('scope_key');
        });

        DB::table('change_log')->update(['scope_seq' => DB::raw('id')]);

        DB::table('sync_sequences')->insertUsing(
            ['scope_key', 'last_seq', 'baseline_seq'],
            DB::table('change_log')->select('scope_key')->selectRaw('MAX(id), MAX(id)')->groupBy('scope_key'),
        );

        Schema::table('change_log', function (Blueprint $table) {
            $table->unique(['scope_key', 'scope_seq']);
        });
    }

    /** العمودان باقيان: قاعدةٌ بُنيت من الصفر أخذتهما من ترحيل إنشاء الجدول، وهو الذي يُسقطهما. */
    public function down(): void {}
};
