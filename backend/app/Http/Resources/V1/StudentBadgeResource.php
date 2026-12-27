<?php

namespace App\Http\Resources\V1;

use App\Actions\RevokeStudentBadge;
use App\Models\StudentBadge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * وسامٌ نالَه طالب — م.10.1.
 *
 * `period_start` لشارات العتبة تاريخٌ اصطلاحيّ (StudentBadge::LIFETIME) لا يعني شيئاً للقارئ،
 * فيخرج فارغاً. ومن منحه يدوياً يخرج باسمه، والآليُّ بلا مانح.
 *
 * @mixin StudentBadge
 */
class StudentBadgeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $start = $this->period_start?->toDateString();

        return [
            'uuid' => $this->uuid,
            'student_uuid' => $this->whenLoaded('student', fn () => $this->student?->uuid),
            'student' => $this->whenLoaded('student', fn () => $this->student?->full_name),
            'badge' => new BadgeResource($this->badge),
            'period_start' => $start === StudentBadge::LIFETIME ? null : $start,
            'period_end' => $this->period_end?->toDateString(),
            'scope' => $this->scope_label,
            'rank' => $this->rank,
            'value' => $this->value === null ? null : ($this->badge?->metric?->rounded((float) $this->value) ?? (float) $this->value),
            'note' => $this->note,
            'awarded_on' => $this->awarded_on?->toDateString(),
            'automatic' => $this->awarded_by === null,
            'awarded_by' => $this->whenLoaded('awardedBy', fn () => $this->awardedBy?->name),
            // أيسحبه صاحبُ الطلب؟ — قاعدةُ RevokeStudentBadge نفسُها، فلا يعرض التطبيقُ زرّاً يُرفض.
            'revocable' => RevokeStudentBadge::allows($this->resource, $request->user()),
        ];
    }
}
