<?php

use App\Support\InstituteMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🔄 1.6.5 — الطالبُ يعود إلى حلقةٍ خرج منها: كان القيدُ الفريد على (الحلقة، الطالب) يُسقط نقلَه إليها
 * (UNIQUE constraint failed) لأن تسجيلَه القديم فيها باقٍ «منقولاً» أو «منسحباً» ليبقى حضورُه مقروءاً.
 * فصار لكلّ مرورٍ بالحلقة تسجيلُه بتاريخيه، والجاري منها واحدٌ في الدورة (EnrollStudent · TransferStudent).
 */
return new class extends InstituteMigration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->index(['course_circle_id', 'student_id']);
            $table->dropUnique(['course_circle_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->unique(['course_circle_id', 'student_id']);
            $table->dropIndex(['course_circle_id', 'student_id']);
        });
    }
};
