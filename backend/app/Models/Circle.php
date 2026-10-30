<?php

namespace App\Models;

use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use Database\Factories\CircleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * هوية الحلقة ثابتة عبر الدورات؛ تفعيلها ضمن دورة معيّنة يمثّله CourseCircle.
 */
#[Fillable(['institute_id', 'name', 'level', 'color', 'sort_order', 'is_active', 'notes'])]
class Circle extends Model implements Syncable
{
    /** @use HasFactory<CircleFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /** مستوياتُ الحلقة: اختيارٌ من قائمة لا نصٌّ حرّ، فلا تتفرّق «إعدادي» و«اعدادي» في التقارير. */
    public const LEVELS = ['تمهيدي', 'ابتدائي', 'إعدادي', 'ثانوي', 'جامعي', 'كبار'];

    /**
     * القائمةُ ومعها قيمةٌ قديمة خارجها إن وُجدت — فلا يضيع مستوى كُتب نصّاً قبل أن تصير قائمة.
     *
     * @return array<int, string>
     */
    public static function levelOptions(?string $current = null): array
    {
        return $current === null || $current === '' || in_array($current, self::LEVELS, true)
            ? self::LEVELS
            : [...self::LEVELS, $current];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    public function courseCircles(): HasMany
    {
        return $this->hasMany(CourseCircle::class);
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return $this->institute_id;
    }

    /**
     * 🔄 1.1.0 — قيمُ واصفات الحلقة المخصّصة (SaveCustomField::ENTITIES).
     */
    public function customFieldValues(): MorphMany
    {
        return $this->morphMany(CustomFieldValue::class, 'entity');
    }
}
