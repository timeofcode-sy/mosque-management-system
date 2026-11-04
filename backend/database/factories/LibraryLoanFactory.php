<?php

namespace Database\Factories;

use App\Enums\ReadingLevel;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<LibraryLoan>
 */
class LibraryLoanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'library_book_id' => LibraryBook::factory(),
            'student_id' => fn (array $attributes): int => Student::factory()->create([
                'institute_id' => LibraryBook::findOrFail($attributes['library_book_id'])->institute_id,
            ])->id,
            'loaned_on' => Carbon::today()->subDays(7),
            'due_on' => Carbon::today()->addDays(7),
        ];
    }

    public function returned(ReadingLevel $level = ReadingLevel::Read, float $points = 10, ?string $on = null): static
    {
        return $this->state(fn (): array => [
            'returned_on' => $on ?? Carbon::today()->toDateString(),
            'level' => $level,
            'on_time' => true,
            'points' => $points,
        ]);
    }
}
