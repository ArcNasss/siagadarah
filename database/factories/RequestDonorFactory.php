<?php

namespace Database\Factories;

use App\Models\BloodRequest;
use App\Models\RequestDonor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RequestDonor>
 */
class RequestDonorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_id' => BloodRequest::factory(),
            'donor_id' => User::factory()->state(['role' => 'user']),
            'status' => 'sent',
            'sent_at' => now(),
            'opened_at' => null,
            'otw_at' => null,
            'expires_at' => null,
            'arrived_at' => null,
            'arrival_code' => null,
            'arrival_code_hash' => null,
        ];
    }
}
