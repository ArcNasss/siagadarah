<?php

namespace Tests\Feature;

use App\Models\BloodRequest;
use App\Models\DonorProfile;
use App\Models\NakesProfile;
use App\Models\RequestDonor;
use App\Models\User;
use App\Services\RequestWorkflow;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OtwConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_parallel_otw_claims_cannot_exceed_the_request_quota(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('True row-lock concurrency requires the MySQL test connection.');
        }

        $nakes = User::factory()->create(['role' => 'nakes']);
        NakesProfile::factory()->create([
            'user_id' => $nakes->id,
            'verification_status' => 'approved',
        ]);
        $bloodRequest = BloodRequest::factory()->create([
            'nakes_id' => $nakes->id,
            'requested_units' => 1,
        ]);
        $donors = collect([1, 2])->map(function () use ($bloodRequest): User {
            $donor = User::factory()->create(['role' => 'user']);
            DonorProfile::factory()->create([
                'user_id' => $donor->id,
                'blood_type' => $bloodRequest->blood_type,
                'rhesus' => $bloodRequest->rhesus,
            ]);

            return $donor;
        });

        foreach ($donors as $donor) {
            $bloodRequest->requestDonors()->create([
                'donor_id' => $donor->id,
                'status' => 'opened',
                'sent_at' => now(),
                'opened_at' => now(),
                'screening_result' => 'passed',
                'screening_version' => config('donor.screening.version'),
                'screened_at' => now(),
            ]);
        }

        $barrier = storage_path('framework/testing/otw-'.Str::uuid());
        File::ensureDirectoryExists(dirname($barrier));
        $requestId = $bloodRequest->id;
        $donorIds = $donors->pluck('id')->all();

        $attempt = static function (int $donorId) use ($barrier, $requestId): int {
            file_put_contents($barrier.'-'.$donorId, 'ready', LOCK_EX);
            $deadline = microtime(true) + 15;

            while (count(glob($barrier.'-*') ?: []) < 2 && microtime(true) < $deadline) {
                usleep(10000);
            }

            if (count(glob($barrier.'-*') ?: []) < 2) {
                throw new \RuntimeException('OTW concurrency barrier timed out.');
            }

            try {
                app(RequestWorkflow::class)->reserveOtw(
                    BloodRequest::query()->findOrFail($requestId),
                    User::query()->findOrFail($donorId),
                );

                return 200;
            } catch (HttpException $exception) {
                return $exception->getStatusCode();
            }
        };

        try {
            $results = Concurrency::driver('process')->run([
                fn (): int => $attempt($donorIds[0]),
                fn (): int => $attempt($donorIds[1]),
            ], timeout: 30);
        } finally {
            foreach ($donorIds as $donorId) {
                File::delete($barrier.'-'.$donorId);
            }
        }

        sort($results);
        $this->assertSame([200, 409], $results);
        $this->assertDatabaseHas('blood_requests', [
            'id' => $requestId,
            'reserved_units' => 1,
        ]);
        $this->assertDatabaseCount('request_donors', 2);
        $this->assertSame(1, RequestDonor::query()->where('request_id', $requestId)->where('status', 'otw')->count());
    }
}
