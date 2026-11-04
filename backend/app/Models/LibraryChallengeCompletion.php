<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * إنجازُ طالبٍ لتحدّي قراءة — م.10.2. مكافأتُه مجمَّدةٌ يومَ أُنجز.
 */
#[Fillable(['library_challenge_id', 'student_id', 'completed_on', 'points'])]
class LibraryChallengeCompletion extends Model
{
    use HasUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completed_on' => DateOnly::class,
            'points' => 'decimal:2',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(LibraryChallenge::class, 'library_challenge_id')->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
