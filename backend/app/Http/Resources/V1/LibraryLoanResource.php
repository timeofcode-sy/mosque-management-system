<?php

namespace App\Http\Resources\V1;

use App\Models\LibraryLoan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * إعارةٌ — م.10.2: مفتوحةٌ بموعدها وأيامها الباقية، أو مُرجَعةٌ بمستواها ونقاطها وتفصيلها.
 *
 * @mixin LibraryLoan
 */
class LibraryLoanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'book' => new LibraryBookResource($this->whenLoaded('book')),
            'student_uuid' => $this->whenLoaded('student', fn () => $this->student?->uuid),
            'student' => $this->whenLoaded('student', fn () => $this->student?->full_name),
            'loaned_on' => $this->loaned_on?->toDateString(),
            'due_on' => $this->due_on?->toDateString(),
            'days_left' => $this->isOpen() ? (int) Carbon::today()->diffInDays($this->due_on, false) : null,
            'overdue' => $this->isOverdue(),
            'returned_on' => $this->returned_on?->toDateString(),
            'level' => $this->level?->value,
            'level_label' => $this->level?->label(),
            'on_time' => (bool) $this->on_time,
            'points' => (float) $this->points,
            'points_breakdown' => $this->points_breakdown,
            'notes' => $this->notes,
        ];
    }
}
