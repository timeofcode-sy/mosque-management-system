<?php

namespace Database\Factories;

use App\Enums\LessonAudience;
use App\Enums\LessonSchedule;
use App\Models\Institute;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institute_id' => Institute::factory(),
            'title' => fake()->randomElement(['درس في السيرة', 'مجلس تفسير', 'درس تجويد', 'محاضرة في الآداب']),
            'presenter_name' => 'الشيخ محمد',
            'audience' => LessonAudience::Institute,
            'include_unassigned' => true,
            'schedule' => LessonSchedule::Once,
            'starts_on' => Carbon::today()->toDateString(),
            'start_time' => '17:00',
            'end_time' => '18:00',
            'is_active' => true,
        ];
    }

    /**
     * @param  list<int>  $weekdays
     */
    public function weekly(array $weekdays, ?string $endsOn = null): static
    {
        return $this->state(fn (): array => [
            'schedule' => LessonSchedule::Weekly,
            'weekdays' => $weekdays,
            'ends_on' => $endsOn,
        ]);
    }

    public function forCircles(): static
    {
        return $this->state(fn (): array => ['audience' => LessonAudience::Circles]);
    }
}
