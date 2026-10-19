<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * سجلُّ السبر: كلُّ اختبارٍ لجزءٍ صفٌّ قائمٌ بنفسه، فيبقى ما سبق من اختباراتٍ ظاهراً بعد إعادة السبر.
 * وأحدثُ علامةٍ تُكتب أيضاً في صفّ إنجاز الجزء (student_curriculum_progress.score) كما كانت.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('juz_exams', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('curriculum_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('juz');
            $table->unsignedTinyInteger('score');
            $table->date('examined_on');
            $table->foreignId('course_circle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['student_id', 'examined_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('juz_exams');
    }
};
