<?php

namespace Database\Factories;

use App\Enums\RegistrationAudience;
use App\Enums\RegistrationStatus;
use App\Enums\SyrianGovernorate;
use App\Models\MosqueRegistration;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MosqueRegistration>
 */
class MosqueRegistrationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mosque_name' => 'مسجد '.fake()->randomElement(['النور', 'الرحمن', 'التقوى', 'الإيمان', 'أبي بكر الصديق', 'عمر بن الخطاب']),
            'manager_name' => fake()->randomElement(['أحمد', 'محمد', 'خالد', 'عبدالله', 'عمر']).' '.fake()->randomElement(['الأحمد', 'الحسن', 'الخطيب', 'الشامي']),
            'whatsapp' => '09'.fake()->numerify('########'),
            'governorate' => fake()->randomElement(SyrianGovernorate::cases()),
            'area' => fake()->randomElement(['الميدان', 'المزة', 'كفرسوسة', 'دوما', 'جرمانا']),
            'audience' => fake()->randomElement(RegistrationAudience::cases()),
            'notes' => null,
            'status' => RegistrationStatus::Pending,
        ];
    }

    public function contacted(): static
    {
        return $this->state(fn () => ['status' => RegistrationStatus::Contacted, 'reviewed_at' => now()]);
    }
}
