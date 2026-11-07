<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * م.10.2 — مكتبةُ الشباب واليافعين: التصنيفات والكتب والإعارات والتحدّيات.
 *
 * نقاطُ الإعارة مجمَّدةٌ عند الإرجاع (`points` ومعها تفصيلُها) — تغييرُ معاملات المعهد لاحقاً
 * لا يعيد كتابةَ تاريخ القرّاء، كنقاط التسميع. وصلاحيةُ `library.manage` يملكها مديرُ المعهد،
 * ويمنحها لمشرفٍ بعينه («أمين المكتبة») صلاحيةً مباشرة داخل فريق المعهد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_shelves', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('base_points', 6, 2)->default(10);
            $table->string('color', 9)->nullable();
            $table->boolean('is_reference')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index(['institute_id', 'sort_order']);
        });

        Schema::create('library_books', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_shelf_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 32);
            $table->string('title');
            $table->string('author')->nullable();
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedSmallInteger('copies')->default(1);
            $table->boolean('loanable')->default(true);
            $table->unsignedTinyInteger('age_min')->nullable();
            $table->unsignedTinyInteger('age_max')->nullable();
            $table->text('notes')->nullable();
            $table->string('cover_path')->nullable();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index(['institute_id', 'code']);
            $table->index(['institute_id', 'library_shelf_id']);
        });

        Schema::create('library_loans', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('library_book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('loaned_on');
            $table->date('due_on');
            $table->date('returned_on')->nullable();
            $table->string('level', 16)->nullable();
            $table->boolean('on_time')->default(false);
            $table->decimal('points', 6, 2)->default(0);
            $table->json('points_breakdown')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('loaned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index(['student_id', 'returned_on']);
            $table->index(['library_book_id', 'returned_on']);
        });

        Schema::create('library_challenges', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('target_books')->default(1);
            $table->unsignedInteger('target_pages')->nullable();
            $table->foreignId('library_shelf_id')->nullable()->constrained()->nullOnDelete();
            $table->string('circle_level')->nullable();
            $table->decimal('reward_points', 6, 2)->default(0);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index(['institute_id', 'ends_on']);
        });

        Schema::create('library_challenge_completions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('library_challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('completed_on');
            $table->decimal('points', 6, 2)->default(0);
            $table->timestamps(3);

            // الاسمُ صريح: المولَّد يتجاوز حدَّ 64 حرفاً في MySQL.
            $table->unique(['library_challenge_id', 'student_id'], 'lib_chal_compl_chal_student_unique');
            $table->index(['student_id', 'completed_on']);
        });

        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('library_challenge_completions');
        Schema::dropIfExists('library_challenges');
        Schema::dropIfExists('library_loans');
        Schema::dropIfExists('library_books');
        Schema::dropIfExists('library_shelves');

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::query()->where('name', 'library.manage')->delete();
    }
};
