<?php

namespace Database\Factories;

use App\Models\Badge;
use App\Models\Student;
use App\Models\StudentBadge;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<StudentBadge>
 */
class StudentBadgeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'badge_id' => Badge::factory(),
            'student_id' => Student::factory(),
            'period_start' => Carbon::today(),
            'awarded_on' => Carbon::today(),
        ];
    }
}
