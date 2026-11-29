<?php

use App\Support\InstituteMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ✅ م.12.1 — الدروسُ الجماعية: درسٌ لمرة واحدة أو أسبوعيٌّ، لحلقاتٍ بعينها أو للمعهد كلّه، تجمعه تصنيفات.
 *
 * لكل موعدٍ جلسةٌ (`lesson_sessions`) ولكل طالبٍ فيها حضورٌ (`lesson_attendances`) بحالات تفقّد الحلقة نفسها.
 * والجداولُ كلُّها في ملف المعهد، وأعمدةُ المستخدم (`created_by`…) أرقامٌ مجرّدة: جدولُ الحسابات مركزيّ.
 *
 * ومعها مفتاحُ الأستاذ «تسجيل حضور الدروس الجماعية» (Teacher::PERMISSIONS)، مطفأً حتى يأذن به المعهد.
 */
return new class extends InstituteMigration
{
    public function up(): void
    {
        Schema::create('lesson_categories', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('color', 16)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index(['institute_id', 'sort_order']);
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('institute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('presenter_name')->nullable();
            $table->foreignId('presenter_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->string('audience', 16)->default('institute');
            $table->string('schedule', 16)->default('once');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->json('weekdays')->nullable();
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->json('points')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->index(['institute_id', 'starts_on']);
        });

        Schema::create('lesson_circles', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $table->timestamps(3);

            $table->unique(['lesson_id', 'circle_id']);
        });

        Schema::create('lesson_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->date('session_date');
            $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('opened_by')->nullable();
            $table->timestamp('completed_at', 3)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->unique(['lesson_id', 'session_date']);
            $table->index(['session_date', 'status']);
        });

        Schema::create('lesson_attendances', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('lesson_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('present');
            $table->unsignedSmallInteger('late_minutes')->nullable();
            $table->string('method', 16)->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamp('recorded_at', 3);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);

            $table->unique(['lesson_session_id', 'student_id']);
            $table->index(['student_id', 'status']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->boolean('can_take_lesson_attendance')->default(false)->after('can_recite_mutun');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('can_take_lesson_attendance');
        });

        Schema::dropIfExists('lesson_attendances');
        Schema::dropIfExists('lesson_sessions');
        Schema::dropIfExists('lesson_circles');
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('lesson_categories');
    }
};
