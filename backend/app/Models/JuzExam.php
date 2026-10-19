<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use Database\Factories\JuzExamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * سبرُ جزءٍ من القرآن: علامةٌ من مئة في يومٍ بعينه. يُقرأ ويُكتب بالشبكة (`/teacher/exams`) لا بالمزامنة.
 */
#[Fillable([
    'student_id', 'curriculum_item_id', 'juz', 'score', 'examined_on',
    'course_circle_id', 'teacher_id', 'recorded_by', 'notes',
])]
class JuzExam extends Model
{
    /** @use HasFactory<JuzExamFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'juz' => 'integer',
            'score' => 'integer',
            'examined_on' => DateOnly::class,
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function curriculumItem(): BelongsTo
    {
        return $this->belongsTo(CurriculumItem::class);
    }

    public function courseCircle(): BelongsTo
    {
        return $this->belongsTo(CourseCircle::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
