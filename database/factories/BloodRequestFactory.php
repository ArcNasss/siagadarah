<?php

namespace Database\Factories;

use App\Models\BloodRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BloodRequest>
 */
class BloodRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nakes_id' => User::factory()->state(['role' => 'nakes']),
            'blood_type' => fake()->randomElement(['A', 'B', 'AB', 'O']),
            'rhesus' => fake()->randomElement(['positive', 'negative']),
            'requested_units' => fake()->numberBetween(1, 5),
            'reserved_units' => 0,
            'arrived_units' => 0,
            'urgency' => fake()->randomElement(['low', 'normal', 'urgent', 'critical']),
            'hospital_location_text' => fake()->address(),
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'status' => 'active',
        ];
    }
}
