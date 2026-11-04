<?php

namespace Database\Factories;

use App\Models\Institute;
use App\Models\LibraryChallenge;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<LibraryChallenge>
 */
class LibraryChallengeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institute_id' => Institute::factory(),
            'title' => 'تحدّي الشهر',
            'starts_on' => Carbon::today()->subDays(10),
            'ends_on' => Carbon::today()->addDays(10),
            'target_books' => 2,
            'reward_points' => 20,
        ];
    }
}
