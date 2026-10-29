<?php

namespace Database\Factories;

use App\Enums\ContactMessageStatus;
use App\Enums\ContactSubject;
use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['أحمد', 'محمد', 'خالد', 'عبدالله', 'عمر']).' '.fake()->randomElement(['الأحمد', 'الحسن', 'الخطيب', 'الشامي']),
            'phone' => '09'.fake()->numerify('########'),
            'email' => null,
            'subject' => fake()->randomElement(ContactSubject::cases()),
            'message' => 'نرغب بمعرفة المزيد عن النظام وكيفية تطبيقه في مسجدنا.',
            'status' => ContactMessageStatus::New,
        ];
    }

    public function read(): static
    {
        return $this->state(fn () => ['status' => ContactMessageStatus::Read, 'handled_at' => now()]);
    }
}
