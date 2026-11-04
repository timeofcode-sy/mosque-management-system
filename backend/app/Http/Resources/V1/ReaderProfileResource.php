<?php

namespace App\Http\Resources\V1;

use App\Queries\ReaderProfileQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * الملفُّ القرائي — م.10.2: «مكتبتي» للطالب و«القراءة» لوليّ أمره بشكلٍ واحد.
 *
 * @see ReaderProfileQuery::for()
 */
class ReaderProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'points' => $this->resource['points'],
            'reader_level' => $this->resource['reader_level'],
            'books_read' => $this->resource['books_read'],
            'pages_read' => $this->resource['pages_read'],
            'current' => LibraryLoanResource::collection($this->resource['current']),
            'shelf' => LibraryLoanResource::collection($this->resource['shelf']),
            'challenges' => $this->resource['challenges'],
            'leaderboard' => $this->resource['leaderboard'],
        ];
    }
}
