<?php

namespace App\Http\Resources\V1;

use App\Models\LibraryBook;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * كتابٌ من فهرس المكتبة — م.10.2. الغلافُ مسارٌ يحلّه العميلُ رابطاً كصورة الطالب، ومعه لونُ
 * تصنيفه للغلاف المولَّد حين لا غلاف.
 *
 * @mixin LibraryBook
 */
class LibraryBookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $open = $this->open_loans_count ?? null;

        return [
            'uuid' => $this->uuid,
            'code' => $this->code,
            'title' => $this->title,
            'author' => $this->author,
            'pages' => $this->pages,
            'copies' => $this->copies,
            'loanable' => (bool) $this->loanable,
            'age_min' => $this->age_min,
            'age_max' => $this->age_max,
            'notes' => $this->notes,
            'cover_path' => $this->cover_path,
            'shelf' => $this->whenLoaded('shelf', fn () => $this->shelf === null ? null : [
                'uuid' => $this->shelf->uuid,
                'name' => $this->shelf->name,
                'color' => $this->shelf->color,
            ]),
            'available' => $open === null ? null : max(0, $this->copies - (int) $open),
        ];
    }
}
