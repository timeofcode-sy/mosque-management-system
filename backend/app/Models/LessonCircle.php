<?php

namespace App\Models;

use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Support\SyncScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ✅ م.12.1 — حلقةٌ في جمهور درسٍ جماعي (حين `lessons.audience = circles`).
 */
#[Fillable(['lesson_id', 'circle_id'])]
class LessonCircle extends Model implements Syncable
{
    use HasUuid, RecordsSyncChanges;

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class);
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(Lesson::class, $this->lesson_id);
    }
}
