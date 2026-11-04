<?php

namespace App\Http\Resources\V1;

use App\Queries\StudentBadgesQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * خزانةُ أوسمة طالب كما يقرؤها التطبيق — م.10.1. شكلٌ واحد للطالب ولوليّ أمره وللطاقم.
 *
 * `counts` خريطةٌ قد تكون فارغة فتُجبَر على `{}` لا `[]` (درسُ م.7.4 في نقطة التقدّم).
 *
 * @see StudentBadgesQuery::for()
 */
class BadgeCabinetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'earned' => StudentBadgeResource::collection($this->resource['earned']),
            'next' => array_map(fn (array $entry): array => [
                'badge' => new BadgeResource($entry['badge']),
                'current' => $entry['current'],
                'threshold' => $entry['threshold'],
                'remaining' => $entry['remaining'],
                'percent' => $entry['percent'],
            ], $this->resource['next']),
            'counts' => (object) $this->resource['counts'],
            'honour_wall' => (object) $this->resource['honour_wall'],
        ];
    }
}
