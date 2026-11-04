<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\ReadingLevel;
use App\Support\SyncScope;
use Database\Factories\LibraryLoanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * إعارةُ كتابٍ لطالب — م.10.2. مفتوحةٌ حتى `returned_on`، وعند الإرجاع يُقيَّم إنجازُه وتُجمَّد نقاطُه.
 *
 * يُزامَن (قراءةً فقط) لأن أجهزة الطاقم تحسب مجموعَ نقاط الطالب محلياً (stats_repository)،
 * ونقاطُ المكتبة مصدرٌ سادس فيه. الكتابةُ كلُّها REST من باب المكتبة.
 */
#[Fillable([
    'library_book_id', 'student_id', 'loaned_on', 'due_on', 'returned_on', 'level', 'on_time',
    'points', 'points_breakdown', 'notes', 'loaned_by', 'returned_by',
])]
class LibraryLoan extends Model implements Syncable
{
    /** @use HasFactory<LibraryLoanFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'loaned_on' => DateOnly::class,
            'due_on' => DateOnly::class,
            'returned_on' => DateOnly::class,
            'level' => ReadingLevel::class,
            'on_time' => 'boolean',
            'points' => 'decimal:2',
            'points_breakdown' => 'array',
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(LibraryBook::class, 'library_book_id')->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function loanedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'loaned_by');
    }

    /**
     * @param  Builder<LibraryLoan>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('returned_on');
    }

    /**
     * @param  Builder<LibraryLoan>  $query
     */
    public function scopeReturned(Builder $query): void
    {
        $query->whereNotNull('returned_on');
    }

    public function isOpen(): bool
    {
        return $this->returned_on === null;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_on !== null && $this->due_on->lt(today());
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(Student::class, $this->student_id);
    }
}
