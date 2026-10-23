<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\AttendanceStatus;
use App\Enums\SessionStatus;
use App\Support\SyncScope;
use Database\Factories\AttendanceSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['course_circle_id', 'session_date', 'status', 'opened_by', 'taken_by', 'completed_at', 'notes'])]
class AttendanceSession extends Model implements Syncable
{
    /** @use HasFactory<AttendanceSessionFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'session_date' => DateOnly::class,
            'status' => SessionStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    /** بالمحذوف: تاريخُ حلقةٍ حُذفت يبقى يُقرأ (DeleteCircle). */
    public function courseCircle(): BelongsTo
    {
        return $this->belongsTo(CourseCircle::class)->withTrashed();
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function teacherAttendances(): HasMany
    {
        return $this->hasMany(TeacherAttendance::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    /**
     * الجلسة المقفلة أو المكتملة لا تُعدَّل إلا بصلاحية attendance.amend.
     */
    public function isEditable(): bool
    {
        return $this->status === SessionStatus::Draft;
    }

    /**
     * هل سُجّل الطالب في هذه الجلسة غائباً (بعذرٍ أو بغيره)؟ — فلا تسميعَ له فيها ولا نقاط.
     */
    public function isAbsent(Student $student): bool
    {
        $status = $this->attendances()
            ->where('student_id', $student->id)
            ->first()
            ?->status;

        return $status instanceof AttendanceStatus && $status->isAbsence();
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(CourseCircle::class, $this->course_circle_id);
    }
}
