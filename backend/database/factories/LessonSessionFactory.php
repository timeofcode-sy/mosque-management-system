<?php

namespace Database\Factories;

use App\Enums\SessionStatus;
use App\Models\Lesson;
use App\Models\LessonSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<LessonSession>
 */
class LessonSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lesson_id' => Lesson::factory(),
            'session_date' => Carbon::today()->toDateString(),
            'status' => SessionStatus::Draft,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => SessionStatus::Completed, 'completed_at' => Carbon::now()]);
    }
}
