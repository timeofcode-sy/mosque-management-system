<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\SessionStatus;
use App\Support\SyncScope;
use Database\Factories\LessonSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ✅ م.12.1 — موعدٌ من مواعيد درسٍ جماعي، يُسجَّل فيه الحضور. مسودّةٌ حتى يُنهيه من يسجّل، ثم يُقفل.
 */
#[Fillable(['lesson_id', 'session_date', 'status', 'opened_by', 'completed_at', 'notes'])]
class LessonSession extends Model implements Syncable
{
    /** @use HasFactory<LessonSessionFactory> */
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

    /** بالمحذوف: سجلُّ درسٍ حُذف يبقى يُقرأ في تقارير الطالب. */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class)->withTrashed();
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(LessonAttendance::class);
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(Lesson::class, $this->lesson_id);
    }
}
