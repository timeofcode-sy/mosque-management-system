<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Support\SyncScope;
use Database\Factories\StudentBadgeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * وسامٌ نالَه طالب — م.10.1. مجمَّدٌ لحظة المنح: قيمتُه ورتبتُه ونطاقُه كما كانت يومها.
 *
 * `awarded_by` فارغٌ ⇐ منحه النظام آلياً، وإلا فمن منحه بيده.
 */
#[Fillable([
    'badge_id', 'student_id', 'period_start', 'period_end', 'scope_label', 'rank', 'value',
    'note', 'awarded_by', 'awarded_on',
])]
class StudentBadge extends Model implements Syncable
{
    /** @use HasFactory<StudentBadgeFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * بدايةُ «الفترة» لشارات العتبة — تُنال مرّةً في العمر فلا فترة لها، والفراغُ لا يحرس
     * القيدَ الفريد (انظر هجرة الجدول).
     */
    public const LIFETIME = '0001-01-01';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => DateOnly::class,
            'period_end' => DateOnly::class,
            'awarded_on' => DateOnly::class,
            'rank' => 'integer',
            'value' => 'decimal:2',
        ];
    }

    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class)->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function awardedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'awarded_by');
    }

    public function isAutomatic(): bool
    {
        return $this->awarded_by === null;
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return SyncScope::via(Student::class, $this->student_id);
    }
}
