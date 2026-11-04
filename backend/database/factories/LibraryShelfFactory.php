<?php

namespace Database\Factories;

use App\Models\Institute;
use App\Models\LibraryShelf;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LibraryShelf>
 */
class LibraryShelfFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institute_id' => Institute::factory(),
            'name' => 'قصص وروايات',
            'base_points' => 10,
            'color' => '#7D0A0A',
            'is_reference' => false,
        ];
    }
}
