<?php

use App\Support\CentralMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ✅ م.11.5 — ما يحتاجه المعهدُ في نموذج SaaS: حالتُه بيد الفريق، ومصدرُه ومؤسِّسُه، ومكانُه وجمهورُه، وحدودُه
 * وميزاتُه، وتتبّعُ تسجيله ونشاطه. وسجلُّ تدقيقٍ لكل تغييرٍ فيها.
 *
 * `status` غيرُ `is_active`: الثاني يبدّله مديرُ المعهد نفسُه من «بيانات المعهد» (إدراجٌ وترتيب)، والأوّل قرارُ الفريق
 * وحده — المعهدُ الموقوفُ لا يدخله أحدٌ من أهله.
 */
return new class extends CentralMigration
{
    public function up(): void
    {
        Schema::table('institutes', function (Blueprint $table) {
            $table->string('status', 16)->default('active');
            $table->text('suspended_reason')->nullable();
            $table->string('source', 16)->default('admin');
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->string('governorate', 32)->nullable();
            $table->string('area', 150)->nullable();
            $table->string('audience', 32)->nullable();
            $table->json('limits')->nullable();
            $table->json('features')->nullable();
            $table->timestamp('signed_up_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->string('signup_ip', 45)->nullable();

            $table->index('status');
        });

        Schema::create('institute_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institute_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('event', 32);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['institute_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institute_events');

        Schema::table('institutes', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn([
                'status', 'suspended_reason', 'source', 'owner_user_id', 'governorate', 'area', 'audience',
                'limits', 'features', 'signed_up_at', 'last_activity_at', 'signup_ip',
            ]);
        });
    }
};
