<?php

namespace Database\Factories;

use App\Models\CurriculumItem;
use App\Models\JuzExam;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<JuzExam>
 */
class JuzExamFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'curriculum_item_id' => CurriculumItem::factory(),
            'juz' => fake()->numberBetween(1, 30),
            'score' => fake()->numberBetween(50, 100),
            'examined_on' => Carbon::today(),
        ];
    }
}
