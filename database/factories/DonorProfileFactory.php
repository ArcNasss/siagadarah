<?php

namespace Database\Factories;

use App\Models\DonorProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DonorProfile>
 */
class DonorProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'blood_type' => fake()->randomElement(['A', 'B', 'AB', 'O']),
            'rhesus' => fake()->randomElement(['positive', 'negative']),
            'phone' => fake()->phoneNumber(),
            'birth_date' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'location_text' => fake()->city(),
            'cooldown_until' => null,
        ];
    }
}
