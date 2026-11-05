<?php

namespace App\Http\Resources\V1;

use App\Models\Badge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * شارةٌ من كتالوج المعهد — م.10.1. ومعها تسمياتُها العربية فلا يكرّر كلُّ عميلٍ قاموسَها.
 *
 * @mixin Badge
 */
class BadgeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            // 1.2.1 — صفحةُ الوسام: كيف يُنال، وكم طالباً في المعهد ناله (حين يُحسب).
            'how' => $this->howToEarn(),
            'holders' => $this->getAttribute('holders_count'),
            'icon' => $this->icon,
            'tier' => $this->tier?->value,
            'category' => $this->category?->value,
            'category_label' => $this->category?->label(),
            'kind' => $this->kind?->value,
            'kind_label' => $this->kind?->label(),
            'metric' => $this->metric?->value,
            'metric_label' => $this->metric?->label(),
            'unit' => $this->metric?->unit(),
            'threshold' => $this->threshold === null ? null : (float) $this->threshold,
            'period' => $this->period?->value,
            'period_label' => $this->period?->label(),
            'scope' => $this->scope?->value,
            'top_n' => $this->top_n,
            'min_value' => $this->min_value === null ? null : (float) $this->min_value,
            'min_sessions' => $this->min_sessions,
            'teacher_can_award' => (bool) $this->teacher_can_award,
            'is_active' => (bool) $this->is_active,
            'sort_order' => $this->sort_order,
        ];
    }
}
