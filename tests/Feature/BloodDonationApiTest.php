<?php

namespace Tests\Feature;

use App\Models\BloodRequest;
use App\Models\DonorProfile;
use App\Models\NakesProfile;
use App\Models\User;
use App\Services\DonorMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BloodDonationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_donors_cannot_reserve_more_than_the_request_quota(): void
    {
        $nakes = $this->createNakes('approved');
        $bloodRequest = $this->createBloodRequest($nakes, ['requested_units' => 1]);
        $firstDonor = $this->createDonor();
        $secondDonor = $this->createDonor();

        $firstInvitation = $bloodRequest->requestDonors()->create([
            'donor_id' => $firstDonor->id,
            'status' => 'opened',
            'sent_at' => now(),
            'opened_at' => now(),
        ]);
        $secondInvitation = $bloodRequest->requestDonors()->create([
            'donor_id' => $secondDonor->id,
            'status' => 'opened',
            'sent_at' => now(),
            'opened_at' => now(),
        ]);

        Sanctum::actingAs($firstDonor, ['role:user']);
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/otw")
            ->assertOk()
            ->assertJsonPath('data.status', 'otw');

        Sanctum::actingAs($secondDonor, ['role:user']);
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/otw")
            ->assertConflict()
            ->assertJsonPath('message', 'Kuota donor sudah terpenuhi.');

        $this->assertDatabaseHas('blood_requests', [
            'id' => $bloodRequest->id,
            'reserved_units' => 1,
            'arrived_units' => 0,
        ]);
        $this->assertDatabaseHas('request_donors', ['id' => $firstInvitation->id, 'status' => 'otw']);
        $this->assertDatabaseHas('request_donors', ['id' => $secondInvitation->id, 'status' => 'opened']);
    }

    public function test_valid_donor_and_request_status_transitions_and_arrival_cooldown(): void
    {
        $nakes = $this->createNakes('approved');
        $donor = $this->createDonor();
        $bloodRequest = $this->createBloodRequest($nakes, ['requested_units' => 1]);
        $bloodRequest->requestDonors()->create([
            'donor_id' => $donor->id,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($donor, ['role:user']);
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/otw")->assertConflict();
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/open")
            ->assertOk()
            ->assertJsonPath('data.status', 'opened')
            ->assertJsonMissingPath('data.request.patient_name');
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/otw")
            ->assertOk()
            ->assertJsonPath('data.status', 'otw');

        $codeResponse = $this->getJson("/api/v1/donor/requests/{$bloodRequest->id}/arrival-code")
            ->assertOk();
        $code = $codeResponse->json('data.code');

        Sanctum::actingAs($nakes, ['role:nakes']);
        $this->postJson("/api/v1/nakes/requests/{$bloodRequest->id}/arrivals/confirm", ['code' => $code])
            ->assertOk()
            ->assertJsonPath('data.status', 'arrived');
        $this->assertDatabaseHas('blood_requests', [
            'id' => $bloodRequest->id,
            'status' => 'fulfilled',
            'reserved_units' => 0,
            'arrived_units' => 1,
        ]);
        $this->assertTrue($donor->donorProfile()->firstOrFail()->refresh()->cooldown_until->isFuture());

        $this->postJson("/api/v1/nakes/requests/{$bloodRequest->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
        $this->postJson("/api/v1/nakes/requests/{$bloodRequest->id}/complete")->assertConflict();
    }

    public function test_pending_nakes_and_unrelated_roles_cannot_access_protected_actions(): void
    {
        $pendingNakes = $this->createNakes('pending');
        $donor = $this->createDonor();
        $otherDonor = $this->createDonor();
        $bloodRequest = $this->createBloodRequest($this->createNakes('approved'));
        $bloodRequest->requestDonors()->create([
            'donor_id' => $donor->id,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($pendingNakes, ['role:nakes']);
        $this->postJson('/api/v1/nakes/requests', [
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'requested_units' => 1,
            'urgency' => 'urgent',
            'hospital_location_text' => 'RS contoh',
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])->assertForbidden();

        Sanctum::actingAs($otherDonor, ['role:user']);
        $this->getJson("/api/v1/donor/requests/{$bloodRequest->id}")->assertForbidden();
        $this->getJson('/api/v1/admin/statistics')->assertForbidden();

        Sanctum::actingAs($this->createNakes('approved'), ['role:nakes']);
        $this->getJson("/api/v1/nakes/requests/{$bloodRequest->id}")->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin, ['role:admin']);
        $this->getJson('/api/v1/admin/statistics')->assertOk();
    }

    public function test_nakes_registration_requires_a_private_str_upload_and_starts_pending(): void
    {
        Storage::fake('local');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Nakes Baru',
            'email' => 'nakes-baru@example.test',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'role' => 'nakes',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('str');

        $response = $this->post('/api/v1/auth/register', [
            'name' => 'Nakes Baru',
            'email' => 'nakes-baru@example.test',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'role' => 'nakes',
            'str' => UploadedFile::fake()->create('str.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $nakes = User::query()->where('email', 'nakes-baru@example.test')->firstOrFail();
        $this->assertSame('pending', $nakes->nakesProfile->verification_status);
        Storage::disk('local')->assertExists($nakes->nakesProfile->str_path);

        $this->withToken($response->json('token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.nakes_profile.verification_status', 'pending');
    }

    public function test_admin_must_have_a_stored_str_before_approving_nakes_to_create_requests(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $nakes = $this->createNakes('pending');
        $nakes->nakesProfile->update(['str_path' => 'nakes-str/verified-example.pdf']);

        Sanctum::actingAs($admin, ['role:admin']);
        $this->postJson("/api/v1/admin/nakes/{$nakes->id}/approve")
            ->assertStatus(409);

        Storage::disk('local')->put('nakes-str/verified-example.pdf', '%PDF-1.4 sample document');
        $this->postJson("/api/v1/admin/nakes/{$nakes->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'approved');

        Sanctum::actingAs($nakes->refresh(), ['role:nakes']);
        $this->postJson('/api/v1/nakes/requests', [
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'requested_units' => 2,
            'urgency' => 'urgent',
            'hospital_location_text' => 'RS contoh',
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'active');
    }

    public function test_expired_otw_lock_releases_reserved_quota(): void
    {
        config(['donor.otw_lock_minutes' => 1]);

        $nakes = $this->createNakes('approved');
        $donor = $this->createDonor();
        $bloodRequest = $this->createBloodRequest($nakes, ['requested_units' => 1]);
        $bloodRequest->requestDonors()->create([
            'donor_id' => $donor->id,
            'status' => 'opened',
            'sent_at' => now(),
            'opened_at' => now(),
        ]);

        Sanctum::actingAs($donor, ['role:user']);
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/otw")->assertOk();

        $this->travel(2)->minutes();
        $this->artisan('donors:expire-locks')->assertSuccessful();

        $this->assertDatabaseHas('request_donors', [
            'request_id' => $bloodRequest->id,
            'donor_id' => $donor->id,
            'status' => 'no_show',
        ]);
        $this->assertDatabaseHas('blood_requests', [
            'id' => $bloodRequest->id,
            'reserved_units' => 0,
            'status' => 'active',
        ]);
    }

    public function test_matching_sends_progressive_distance_waves_to_eligible_donors_only(): void
    {
        Queue::fake();
        config([
            'donor.matching_radius_waves_km' => [5, 15, 50],
            'donor.donors_per_wave' => 10,
        ]);

        $nakes = $this->createNakes('approved');
        $bloodRequest = $this->createBloodRequest($nakes);
        $nearDonor = $this->createDonor();
        $mediumDonor = $this->createDonor();
        $farDonor = $this->createDonor();
        $cooldownDonor = $this->createDonor();
        $incompatibleDonor = $this->createDonor();

        $nearDonor->donorProfile->update(['latitude' => -6.21, 'longitude' => 106.8]);
        $mediumDonor->donorProfile->update(['latitude' => -6.29, 'longitude' => 106.8]);
        $farDonor->donorProfile->update(['latitude' => -6.5, 'longitude' => 106.8]);
        $cooldownDonor->donorProfile->update([
            'latitude' => -6.205,
            'longitude' => 106.8,
            'cooldown_until' => now()->addDay(),
        ]);
        $incompatibleDonor->donorProfile->update([
            'blood_type' => 'A',
            'rhesus' => 'positive',
            'latitude' => -6.205,
            'longitude' => 106.8,
        ]);

        $matching = $this->app->make(DonorMatchingService::class);
        $matching->sendWave($bloodRequest->id, 0);

        $this->assertDatabaseHas('request_donors', ['request_id' => $bloodRequest->id, 'donor_id' => $nearDonor->id]);
        $this->assertDatabaseMissing('request_donors', ['request_id' => $bloodRequest->id, 'donor_id' => $mediumDonor->id]);

        $matching->sendWave($bloodRequest->id, 1);
        $this->assertDatabaseHas('request_donors', ['request_id' => $bloodRequest->id, 'donor_id' => $mediumDonor->id]);
        $this->assertDatabaseMissing('request_donors', ['request_id' => $bloodRequest->id, 'donor_id' => $farDonor->id]);
        $this->assertDatabaseMissing('request_donors', ['request_id' => $bloodRequest->id, 'donor_id' => $cooldownDonor->id]);
        $this->assertDatabaseMissing('request_donors', ['request_id' => $bloodRequest->id, 'donor_id' => $incompatibleDonor->id]);

        $matching->sendWave($bloodRequest->id, 2);
        $this->assertDatabaseHas('request_donors', ['request_id' => $bloodRequest->id, 'donor_id' => $farDonor->id]);
    }

    public function test_nakes_cancellation_releases_otw_reservations_and_blocks_repeated_transition(): void
    {
        $nakes = $this->createNakes('approved');
        $donor = $this->createDonor();
        $bloodRequest = $this->createBloodRequest($nakes, ['requested_units' => 1]);
        $bloodRequest->requestDonors()->create([
            'donor_id' => $donor->id,
            'status' => 'opened',
            'sent_at' => now(),
            'opened_at' => now(),
        ]);

        Sanctum::actingAs($donor, ['role:user']);
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/otw")->assertOk();

        Sanctum::actingAs($nakes, ['role:nakes']);
        $this->postJson("/api/v1/nakes/requests/{$bloodRequest->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/v1/nakes/requests/{$bloodRequest->id}/cancel")->assertConflict();

        $this->assertDatabaseHas('blood_requests', [
            'id' => $bloodRequest->id,
            'reserved_units' => 0,
        ]);
        $this->assertDatabaseHas('request_donors', [
            'request_id' => $bloodRequest->id,
            'donor_id' => $donor->id,
            'status' => 'cancelled',
        ]);
    }

    private function createNakes(string $verificationStatus): User
    {
        $nakes = User::factory()->create(['role' => 'nakes']);
        NakesProfile::factory()->create([
            'user_id' => $nakes->id,
            'verification_status' => $verificationStatus,
        ]);

        return $nakes;
    }

    private function createDonor(): User
    {
        $donor = User::factory()->create(['role' => 'user']);
        DonorProfile::factory()->create([
            'user_id' => $donor->id,
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);

        return $donor;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createBloodRequest(User $nakes, array $attributes = []): BloodRequest
    {
        return BloodRequest::factory()->create([
            'nakes_id' => $nakes->id,
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'latitude' => -6.2,
            'longitude' => 106.8,
            ...$attributes,
        ]);
    }
}
