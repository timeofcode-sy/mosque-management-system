<?php

namespace App\Models;

use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\AttendanceStatus;
use App\Enums\NotePolarity;
use App\Enums\StudentStatus;
use App\Support\SyncScope;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'attendance_session_id', 'student_id', 'enrollment_id', 'status',
    'late_minutes', 'note', 'note_polarity', 'recorded_by', 'recorded_at',
])]
class Attendance extends Model implements Syncable
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'note_polarity' => NotePolarity::class,
            'late_minutes' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function attendanceSession(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * 🔄 1.6.5 — صفوفٌ تُحسب في حضور الحلقة: المفصولُ لا يُعدّ فيها، ولا في أيامه الماضية. صفوفُه باقيةٌ
     * في ملفّه (StudentProfileQuery)، وتعود إلى الإحصاء إن رجع نشطاً (RecalculateCircleStats::forStudent).
     *
     * @param  Builder<Attendance>  $query
     */
    public function scopeCountedInCircle(Builder $query): void
    {
        $query->whereNotIn($query->qualifyColumn('student_id'), self::dismissedStudentIds());
    }

    /**
     * معرّفاتُ الطلاب المفصولين — استعلامٌ فرعيّ يُركَّب في غيره.
     *
     * @return Builder<Student>
     */
    public static function dismissedStudentIds(): Builder
    {
        return Student::withTrashed()->where('status', StudentStatus::Dismissed)->select('id');
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(Student::class, $this->student_id);
    }
}
