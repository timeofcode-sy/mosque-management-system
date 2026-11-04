<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use Database\Factories\LibraryChallengeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * تحدّي قراءة — م.10.2: «أربعةُ كتب في رمضان»، أو «كتابان من السير»، لمستوى حلقاتٍ أو للمعهد كلّه.
 *
 * يُنجَز عند الإرجاع الذي يبلغ به الطالبُ الهدف داخل المدى، مرّةً واحدة، ومكافأتُه نقاطُ مكتبة.
 */
#[Fillable([
    'institute_id', 'title', 'description', 'starts_on', 'ends_on', 'target_books', 'target_pages',
    'library_shelf_id', 'circle_level', 'reward_points',
])]
class LibraryChallenge extends Model
{
    /** @use HasFactory<LibraryChallengeFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => DateOnly::class,
            'ends_on' => DateOnly::class,
            'target_books' => 'integer',
            'target_pages' => 'integer',
            'reward_points' => 'decimal:2',
        ];
    }

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(LibraryShelf::class, 'library_shelf_id')->withTrashed();
    }

    public function completions(): HasMany
    {
        return $this->hasMany(LibraryChallengeCompletion::class);
    }

    /**
     * @param  Builder<LibraryChallenge>  $query
     */
    public function scopeRunningOn(Builder $query, string $day): void
    {
        $query->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day);
    }
}
