<?php

namespace App\Models;

use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\BadgeCategory;
use App\Enums\BadgeKind;
use App\Enums\BadgeMetric;
use App\Enums\BadgePeriod;
use App\Enums\BadgeScope;
use App\Enums\BadgeTier;
use Database\Factories\BadgeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * شارةٌ في كتالوج المعهد — م.10.1.
 *
 * يُبذر الكتالوجُ لكل معهد من App\Support\DefaultBadges (`key` يحمل اسمَ الشارة المبذورة
 * فلا تتكرّر بإعادة البذر)، ثم يعدّله المعهد: يوقف ما لا يريد، ويغيّر العتبة وعدد الأوائل،
 * ويضيف شاراته اليدوية.
 *
 * يُزامَن لأن تطبيق الأستاذ يمنح الشارات اليدوية أوف-لاين ويعرض أوسمة طلابه.
 */
#[Fillable([
    'institute_id', 'key', 'name', 'description', 'icon', 'tier', 'category', 'kind', 'metric',
    'threshold', 'period', 'scope', 'top_n', 'min_value', 'min_sessions', 'teacher_can_award',
    'is_active', 'sort_order',
])]
class Badge extends Model implements Syncable
{
    /** @use HasFactory<BadgeFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * أيقوناتُ الأوسمة — أسماءٌ يرسمها كلُّ عميل من مجموعته (nuzul_ui وأيقونات اللوحة)،
     * فلا تُخزَّن صورة ولا يُكتب اسمٌ لا يعرفه أحد.
     */
    public const ICONS = [
        'medal', 'trophy', 'star', 'crown', 'mushaf', 'book', 'bookshelf', 'heart', 'hand',
        'calendar', 'clock', 'certificate', 'sparkle', 'flame', 'voice', 'lightbulb',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tier' => BadgeTier::class,
            'category' => BadgeCategory::class,
            'kind' => BadgeKind::class,
            'metric' => BadgeMetric::class,
            'period' => BadgePeriod::class,
            'scope' => BadgeScope::class,
            'threshold' => 'decimal:2',
            'min_value' => 'decimal:2',
            'top_n' => 'integer',
            'min_sessions' => 'integer',
            'teacher_can_award' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    public function awards(): HasMany
    {
        return $this->hasMany(StudentBadge::class);
    }

    /**
     * @param  Builder<Badge>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<Badge>  $query
     */
    public function scopeOfKind(Builder $query, BadgeKind $kind): void
    {
        $query->where('kind', $kind);
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return $this->institute_id;
    }
}
