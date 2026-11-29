<?php

namespace App\Models;

use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\AttendanceMethod;
use App\Enums\AttendanceStatus;
use App\Support\SyncScope;
use Database\Factories\LessonAttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ✅ م.12.1 — حضورُ طالبٍ في موعد درسٍ جماعي، بحالات تفقّد الحلقة وطريقةِ تسجيله.
 */
#[Fillable([
    'lesson_session_id', 'student_id', 'status', 'late_minutes', 'method', 'note', 'recorded_by', 'recorded_at',
])]
class LessonAttendance extends Model implements Syncable
{
    /** @use HasFactory<LessonAttendanceFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'method' => AttendanceMethod::class,
            'late_minutes' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(LessonSession::class, 'lesson_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(Student::class, $this->student_id);
    }
}
