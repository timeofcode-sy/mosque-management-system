<?php

use App\Actions\SeedDefaultBadges;
use App\Models\Institute;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * م.10.1 — نظامُ الشارات: كتالوجٌ لكل معهد (`badges`) ومنحٌ مجمَّد (`student_badges`).
 *
 * المنحُ يُخزَّن ولا يُشتقّ: «الأكثر أدباً هذا الأسبوع» حكمٌ على أسبوعٍ أُغلق، وتصحيحُ حضورٍ
 * بعده لا يسحب وساماً عُلّق على جدار المعهد — نفسُ فلسفة `memorization_logs.points`.
 *
 * والقيدُ الفريد (الشارة، الطالب، بداية الفترة) يجعل المنحَ الآليَّ عمليةً تُعاد بلا ضرر.
 * والعتبةُ بلا فترة: `period_start` لها تاريخٌ ثابت (`0001-01-01`) لا فراغ، لأن الفراغ لا
 * يتساوى في قيد فريد على MySQL ولا SQLite فيتكرّر الوسام.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64)->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('icon', 32)->default('medal');
            $table->string('tier', 16)->default('bronze');
            $table->string('category', 24);
            $table->string('kind', 24);
            $table->string('metric', 32)->nullable();
            $table->decimal('threshold', 10, 2)->nullable();
            $table->string('period', 16)->nullable();
            $table->string('scope', 16)->nullable();
            $table->unsignedSmallInteger('top_n')->default(1);
            $table->decimal('min_value', 10, 2)->nullable();
            $table->unsignedSmallInteger('min_sessions')->nullable();
            $table->boolean('teacher_can_award')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->unique(['institute_id', 'key']);
            $table->index(['institute_id', 'kind', 'is_active']);
        });

        Schema::create('student_badges', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end')->nullable();
            $table->string('scope_label')->nullable();
            $table->unsignedSmallInteger('rank')->nullable();
            $table->decimal('value', 10, 2)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('awarded_on');
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->unique(['badge_id', 'student_id', 'period_start']);
            $table->index(['student_id', 'awarded_on']);
        });

        (new RolesAndPermissionsSeeder)->run();

        // كلُّ معهدٍ قائم يبدأ بالكتالوج الافتراضي — والجديدُ يُبذر عند أوّل تشغيلٍ للمنح الليلي.
        Institute::query()->orderBy('id')->each(fn (Institute $institute) => app(SeedDefaultBadges::class)->handle($institute));
    }

    public function down(): void
    {
        Schema::dropIfExists('student_badges');
        Schema::dropIfExists('badges');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->whereIn('name', ['badges.manage', 'badges.award'])->delete();
    }
};
