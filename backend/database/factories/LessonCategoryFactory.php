<?php

namespace Database\Factories;

use App\Models\Institute;
use App\Models\LessonCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LessonCategory>
 */
class LessonCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institute_id' => Institute::factory(),
            'name' => fake()->randomElement(['سلسلة السيرة النبوية', 'دروس التجويد', 'مجالس التفسير', 'الآداب الإسلامية']),
            'color' => '#1F5F5B',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
