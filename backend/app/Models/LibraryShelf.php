<?php

namespace App\Models;

use App\Concerns\HasUuid;
use Database\Factories\LibraryShelfFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * تصنيفٌ (رفّ) في مكتبة المعهد — م.10.2. يحمل نقاطَ أساس كتبه، ومنه لونُ الغلاف المولَّد.
 *
 * `is_reference`: كتبُه للمطالعة داخل المكتبة افتراضياً (المعاجم والموسوعات).
 */
#[Fillable(['institute_id', 'name', 'base_points', 'color', 'is_reference', 'sort_order'])]
class LibraryShelf extends Model
{
    /** @use HasFactory<LibraryShelfFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * التصنيفاتُ التي يبدأ بها معهدٌ يفعّل المكتبة — تصنيفاتُ ملف المكتبة القديم ونقاطُ أساسها.
     *
     * @var list<array{name: string, base_points: int, color: string, is_reference?: bool}>
     */
    public const DEFAULTS = [
        ['name' => 'قصص وروايات اليافعين', 'base_points' => 10, 'color' => '#7D0A0A'],
        ['name' => 'العلوم والاكتشافات', 'base_points' => 15, 'color' => '#1F5F5B'],
        ['name' => 'سير وتاريخ', 'base_points' => 15, 'color' => '#8A5A12'],
        ['name' => 'تطوير الذات والمهارات', 'base_points' => 15, 'color' => '#3D4F7C'],
        ['name' => 'المكتبة المرجعية', 'base_points' => 5, 'color' => '#5B5B60', 'is_reference' => true],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_points' => 'decimal:2',
            'is_reference' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    public function books(): HasMany
    {
        return $this->hasMany(LibraryBook::class);
    }
}
