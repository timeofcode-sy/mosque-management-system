<?php

namespace Database\Factories;

use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryShelf;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LibraryBook>
 */
class LibraryBookFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institute_id' => Institute::factory(),
            'library_shelf_id' => fn (array $attributes): int => LibraryShelf::factory()->create(['institute_id' => $attributes['institute_id']])->id,
            'code' => 'ق'.fake()->unique()->numberBetween(1, 9999),
            'title' => fake()->randomElement(['جزيرة الكنز', 'حول العالم في ثمانين يوماً', 'رجال حول الرسول', 'موسوعة الفضاء']),
            'author' => fake()->name(),
            'pages' => 160,
            'copies' => 1,
            'loanable' => true,
        ];
    }
}
