<?php

namespace Database\Seeders;

use App\Models\DonorProfile;
use App\Models\NakesProfile;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $seedPassword = Str::password(32);
        $newAccounts = [];
        $createAccount = function (string $name, string $email, string $role) use ($seedPassword, &$newAccounts): User {
            $user = User::query()->firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => $seedPassword,
                    'role' => $role,
                    'is_active' => true,
                ],
            );

            if ($user->wasRecentlyCreated) {
                $newAccounts[] = $email;
            }

            return $user;
        };

        $createAccount('Admin Demo', 'admin@example.test', 'admin');

        foreach ([
            ['Nakes Demo 1', 'nakes1@example.test'],
            ['Nakes Demo 2', 'nakes2@example.test'],
            ['Nakes Demo 3', 'nakes3@example.test'],
        ] as [$name, $email]) {
            $nakes = $createAccount($name, $email, 'nakes');
            NakesProfile::query()->firstOrCreate(
                ['user_id' => $nakes->id],
                ['str_path' => null, 'verification_status' => 'pending'],
            );
        }

        foreach ([
            ['Donor Demo 1', 'donor1@example.test', 'O', 'negative', -6.2000, 106.8167],
            ['Donor Demo 2', 'donor2@example.test', 'A', 'positive', -6.2100, 106.8200],
            ['Donor Demo 3', 'donor3@example.test', 'B', 'positive', -6.2200, 106.8300],
        ] as [$name, $email, $bloodType, $rhesus, $latitude, $longitude]) {
            $donor = $createAccount($name, $email, 'user');
            DonorProfile::query()->firstOrCreate(
                ['user_id' => $donor->id],
                [
                    'blood_type' => $bloodType,
                    'rhesus' => $rhesus,
                    'phone' => '0800000000',
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'location_text' => 'Jakarta (data contoh)',
                ],
            );
        }

        if ($newAccounts !== []) {
            $this->command?->warn('Kata sandi sementara untuk akun baru: '.$seedPassword);
            $this->command?->line('Akun baru: '.implode(', ', $newAccounts));
        }
    }
}
