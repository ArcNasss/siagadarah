<?php

namespace Tests\Feature;

use App\Models\BloodRequest;
use App\Models\District;
use App\Models\DonorProfile;
use App\Models\Hospital;
use App\Models\NakesProfile;
use App\Models\User;
use App\Services\DonorMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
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
        foreach ([$firstInvitation, $secondInvitation] as $invitation) {
            $invitation->update([
                'screening_result' => 'passed',
                'screening_version' => config('donor.screening.version'),
                'screened_at' => now(),
            ]);
        }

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
        $this->completeScreening($bloodRequest, $donor);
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
            'hospital' => [
                'name' => 'UTD Contoh',
                'kind' => 'UTD',
                'unit' => 'Unit Donor Darah',
                'address' => 'Jl. Contoh No. 1',
                'city' => 'Bandung',
                'phone' => '0221234567',
                'latitude' => -6.9,
                'longitude' => 107.6,
                'open_hours' => 'Setiap hari, 24 jam',
            ],
        ], ['Accept' => 'application/json'])->assertCreated();

        $nakes = User::query()->where('email', 'nakes-baru@example.test')->firstOrFail();
        $this->assertSame('pending', $nakes->nakesProfile->verification_status);
        Storage::disk('local')->assertExists($nakes->nakesProfile->str_path);

        $this->withToken($response->json('token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.nakes_profile.verification_status', 'pending')
            ->assertJsonPath('data.staff.user_id', $nakes->id)
            ->assertJsonPath('data.staff.position', 'Petugas')
            ->assertJsonPath('data.hospital.name', 'UTD Contoh')
            ->assertJsonPath('data.hospital.verification_status', 'pending')
            ->assertJsonPath('data.hospital.address', 'Jl. Contoh No. 1')
            ->assertJsonPath('data.hospital.open_hours', 'Setiap hari, 24 jam');

        $this->assertDatabaseHas('hospital_staff', [
            'user_id' => $nakes->id,
            'hospital_id' => $nakes->hospitalStaff->hospital_id,
        ]);
        $this->assertDatabaseHas('hospitals', [
            'id' => $nakes->hospitalStaff->hospital_id,
            'verification_status' => 'pending',
            'is_active' => false,
        ]);
    }

    public function test_nakes_can_select_only_an_active_approved_hospital(): void
    {
        Storage::fake('local');
        $hospital = Hospital::query()->create([
            'name' => 'RS Aktif',
            'kind' => 'RS',
            'address' => 'Jl. Sehat No. 1',
            'city' => 'Bandung',
            'latitude' => -6.9,
            'longitude' => 107.6,
            'is_active' => true,
            'verification_status' => 'approved',
        ]);

        $this->post('/api/v1/auth/register', [
            'name' => 'Nakes Pilih RS',
            'email' => 'nakes-pilih-rs@example.test',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'role' => 'nakes',
            'hospital_id' => $hospital->id,
            'str' => UploadedFile::fake()->create('str.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.hospital.id', $hospital->id)
            ->assertJsonPath('data.hospital.verification_status', 'approved');

        $pendingHospital = Hospital::query()->create([
            'name' => 'RS Pending',
            'kind' => 'RS',
            'address' => 'Jl. Sehat No. 2',
            'city' => 'Bandung',
            'is_active' => false,
            'verification_status' => 'pending',
        ]);

        $this->post('/api/v1/auth/register', [
            'name' => 'Nakes Pilih RS Pending',
            'email' => 'nakes-rs-pending@example.test',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'role' => 'nakes',
            'hospital_id' => $pendingHospital->id,
            'str' => UploadedFile::fake()->create('str.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('hospital_id');

        $this->assertDatabaseMissing('users', ['email' => 'nakes-rs-pending@example.test']);
    }

    public function test_admin_can_approve_a_pending_hospital_for_nakes_selection(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $hospital = Hospital::query()->create([
            'name' => 'UTD Menunggu',
            'kind' => 'UTD',
            'address' => 'Jl. Sehat No. 3',
            'city' => 'Bandung',
            'is_active' => false,
            'verification_status' => 'pending',
        ]);

        Sanctum::actingAs($admin, ['role:admin']);
        $this->getJson('/api/v1/hospitals')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->postJson("/api/v1/admin/hospitals/{$hospital->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.verification_status', 'approved');

        $this->getJson('/api/v1/hospitals')
            ->assertOk()
            ->assertJsonPath('data.0.id', $hospital->id);

        $this->assertDatabaseHas('hospitals', [
            'id' => $hospital->id,
            'is_active' => true,
            'verification_status' => 'approved',
        ]);
    }

    public function test_admin_can_reject_a_pending_hospital_and_cannot_reapprove_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $hospital = Hospital::query()->create([
            'name' => 'RS Ditolak',
            'kind' => 'RS',
            'address' => 'Jl. Sehat No. 5',
            'city' => 'Bandung',
            'is_active' => false,
            'verification_status' => 'pending',
        ]);

        Sanctum::actingAs($admin, ['role:admin']);
        $this->postJson("/api/v1/admin/hospitals/{$hospital->id}/reject", [
            'rejection_reason' => 'Dokumen fasilitas belum lengkap.',
        ])->assertOk()
            ->assertJsonPath('data.verification_status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Dokumen fasilitas belum lengkap.');

        $this->postJson("/api/v1/admin/hospitals/{$hospital->id}/approve")->assertStatus(409);

        $this->assertDatabaseHas('hospitals', [
            'id' => $hospital->id,
            'is_active' => false,
            'verification_status' => 'rejected',
            'rejection_reason' => 'Dokumen fasilitas belum lengkap.',
        ]);
    }

    public function test_existing_nakes_can_attach_to_an_approved_hospital(): void
    {
        $nakes = $this->createNakes('approved');
        $hospital = Hospital::query()->create([
            'name' => 'RS Pilihan',
            'kind' => 'RS',
            'address' => 'Jl. Sehat No. 4',
            'city' => 'Bandung',
            'is_active' => true,
            'verification_status' => 'approved',
        ]);

        Sanctum::actingAs($nakes, ['role:nakes']);
        $this->putJson('/api/v1/nakes/hospital', ['hospital_id' => $hospital->id])
            ->assertOk()
            ->assertJsonPath('data.staff.hospital_id', $hospital->id)
            ->assertJsonPath('data.hospital.name', 'RS Pilihan');

        $this->patchJson('/api/v1/nakes/hospital', [])->assertUnprocessable();

        $this->patchJson('/api/v1/nakes/hospital', [
            'address' => 'Jl. Sehat No. 40',
            'latitude' => -6.91,
            'longitude' => 107.61,
            'phone' => '0227654321',
            'open_hours' => 'Setiap hari, 24 jam',
        ])->assertOk()
            ->assertJsonPath('data.hospital.address', 'Jl. Sehat No. 40')
            ->assertJsonPath('data.hospital.latitude', -6.91)
            ->assertJsonPath('data.hospital.open_hours', 'Setiap hari, 24 jam');

        $this->assertDatabaseHas('hospital_staff', [
            'user_id' => $nakes->id,
            'hospital_id' => $hospital->id,
        ]);
        $this->assertDatabaseHas('hospitals', [
            'id' => $hospital->id,
            'address' => 'Jl. Sehat No. 40',
            'phone' => '0227654321',
        ]);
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
            'component' => 'PRC',
            'stock_remaining' => 3,
            'hospital_name' => 'RS Contoh',
            'hospital_phone' => '0221234567',
            'hospital_location_text' => 'RS contoh',
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.stock_remaining', 3)
            ->assertJsonPath('data.hospital_name', 'RS Contoh')
            ->assertJsonPath('data.hospital_phone', '0221234567');

        $this->assertDatabaseHas('blood_requests', [
            'nakes_id' => $nakes->id,
            'stock_remaining' => 3,
            'hospital_name' => 'RS Contoh',
            'hospital_phone' => '0221234567',
        ]);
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
        $this->completeScreening($bloodRequest, $donor);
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
        $this->completeScreening($bloodRequest, $donor);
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

    public function test_donor_can_register_and_log_in_with_email_while_phone_remains_contact_data(): void
    {
        $this->getJson('/api/v1/auth/phone-available?phone=081234567890')
            ->assertOk()
            ->assertJsonPath('available', true);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Donor Baru',
            'email' => 'donor.baru@example.test',
            'phone' => '081234567890',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'role' => 'user',
        ])->assertCreated()
            ->assertJsonPath('data.email', 'donor.baru@example.test')
            ->assertJsonPath('data.phone', '081234567890')
            ->assertJsonPath('data.donor_profile.onboarding_step', 'profile');

        $this->getJson('/api/v1/auth/phone-available?phone=081234567890')
            ->assertOk()
            ->assertJsonPath('available', false);

        $this->postJson('/api/v1/auth/login', [
            'email' => '  DONOR.BARU@EXAMPLE.TEST ',
            'password' => 'password1234',
            'role' => 'user',
        ])->assertOk()
            ->assertJsonPath('data.email', 'donor.baru@example.test')
            ->assertJsonStructure(['token']);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => '081234567890',
            'password' => 'password1234',
            'role' => 'user',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('users', [
            'email' => 'donor.baru@example.test',
            'phone' => '081234567890',
            'role' => 'user',
        ]);
    }

    public function test_donor_profile_can_be_completed_in_multiple_requests_using_a_real_district(): void
    {
        $donor = $this->createDonor();
        $district = District::query()->create([
            'name' => 'Coblong',
            'city' => 'Kota Bandung',
            'latitude' => -6.888,
            'longitude' => 107.617,
        ]);

        Sanctum::actingAs($donor, ['role:user']);
        $response = $this->putJson('/api/v1/donor/profile', [
            'name' => 'Nama Donor Diperbarui',
            'gender' => 'P',
            'weight_kg' => 56,
            'district_id' => $district->id,
            'is_available' => false,
        ])->assertOk()
            ->assertJsonPath('data.gender', 'P')
            ->assertJsonPath('data.district.name', 'Coblong')
            ->assertJsonPath('data.is_available', false);
        $this->assertEquals(56.0, (float) $response->json('data.weight_kg'));

        $this->putJson('/api/v1/donor/onboarding', ['step' => 'notif'])
            ->assertOk()
            ->assertJsonPath('data.onboarding_step', 'notif');
        $this->putJson('/api/v1/donor/onboarding', [
            'step' => 'finish',
            'notif_permission' => 'later',
        ])->assertOk()
            ->assertJsonPath('data.onboarding_step', 'done')
            ->assertJsonPath('data.notif_permission', 'later');

        $this->assertDatabaseHas('donor_profiles', [
            'user_id' => $donor->id,
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'gender' => 'P',
            'district_id' => $district->id,
            'is_available' => false,
            'latitude' => -6.888,
            'longitude' => 107.617,
        ]);
        $this->assertDatabaseHas('users', ['id' => $donor->id, 'name' => 'Nama Donor Diperbarui']);
    }

    public function test_screening_is_scored_server_side_and_only_the_result_is_persisted(): void
    {
        $donor = $this->createDonor();
        $bloodRequest = $this->createBloodRequest($this->createNakes('approved'));
        $bloodRequest->requestDonors()->create([
            'donor_id' => $donor->id,
            'status' => 'opened',
            'sent_at' => now(),
            'opened_at' => now(),
        ]);

        Sanctum::actingAs($donor, ['role:user']);
        $questions = $this->getJson('/api/v1/donor/screening-questions')
            ->assertOk()
            ->assertJsonPath('version', config('donor.screening.version'))
            ->json('data');
        $answers = collect($questions)->map(fn (array $question): array => [
            'question_id' => $question['id'],
            'answer' => $question['id'] === 'sehat',
        ])->all();

        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/screening", [
            'answers' => $answers,
            'timed_out' => false,
        ])->assertOk()
            ->assertJsonPath('data.screening_result', 'passed')
            ->assertJsonPath('data.screening_version', config('donor.screening.version'));

        $this->assertDatabaseHas('request_donors', [
            'request_id' => $bloodRequest->id,
            'donor_id' => $donor->id,
            'screening_result' => 'passed',
        ]);
        $this->assertNotNull($donor->requestDonors()->firstOrFail()->refresh()->screened_at);
    }

    public function test_failed_or_missing_screening_cannot_reserve_quota(): void
    {
        $donor = $this->createDonor();
        $bloodRequest = $this->createBloodRequest($this->createNakes('approved'));
        $bloodRequest->requestDonors()->create([
            'donor_id' => $donor->id,
            'status' => 'opened',
            'sent_at' => now(),
            'opened_at' => now(),
        ]);

        Sanctum::actingAs($donor, ['role:user']);
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/otw")
            ->assertConflict()
            ->assertJsonPath('message', 'Praskrining harus lolos sebelum Anda dapat menekan OTW.');

        $questions = $this->getJson('/api/v1/donor/screening-questions')->json('data');
        $answers = collect($questions)->map(fn (array $question): array => [
            'question_id' => $question['id'],
            'answer' => $question['id'] === 'sehat',
        ])->all();
        $answers[0]['answer'] = false;

        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/screening", [
            'answers' => $answers,
            'timed_out' => false,
        ])->assertOk()
            ->assertJsonPath('data.screening_result', 'failed');
        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/otw")->assertConflict();

        $this->assertDatabaseHas('blood_requests', ['id' => $bloodRequest->id, 'reserved_units' => 0]);
    }

    public function test_nakes_cannot_access_donor_profile_or_screening_endpoints(): void
    {
        Sanctum::actingAs($this->createNakes('approved'), ['role:nakes']);

        $this->getJson('/api/v1/donor/profile')->assertForbidden();
        $this->getJson('/api/v1/donor/screening-questions')->assertForbidden();
    }

    public function test_nakes_identifier_and_admin_email_login_remain_supported(): void
    {
        $nakes = $this->createNakes('pending');
        $nakes->update(['password' => Hash::make('password1234')]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'admin.login@example.test',
            'password' => Hash::make('password1234'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => strtoupper($nakes->email),
            'password' => 'password1234',
            'role' => 'nakes',
        ])->assertOk()
            ->assertJsonPath('data.role', 'nakes');

        $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password1234',
            'role' => 'admin',
        ])->assertOk()
            ->assertJsonPath('data.role', 'admin');
    }

    public function test_nakes_blood_request_is_immediately_visible_to_matching_donors_without_queue_worker(): void
    {
        Queue::fake();

        $nakes = $this->createNakes('approved');
        $nearDonor = $this->createDonor();
        $nearDonor->donorProfile->update([
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'latitude' => -6.888,
            'longitude' => 107.617,
            'is_available' => true,
        ]);

        Sanctum::actingAs($nakes, ['role:nakes']);
        $created = $this->postJson('/api/v1/nakes/requests', [
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'requested_units' => 1,
            'urgency' => 'urgent',
            'hospital_location_text' => 'RS Sukajadi Bandung',
            'latitude' => -6.882,
            'longitude' => 107.592,
        ])->assertCreated();

        $requestId = $created->json('data.id');

        Sanctum::actingAs($nearDonor, ['role:user']);
        $this->getJson('/api/v1/donor/requests?per_page=100')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.request_id', $requestId)
            ->assertJsonPath('data.0.status', 'sent');
    }

    public function test_nakes_blood_request_escalates_waves_when_no_donor_within_initial_radius_and_matches_later_donors(): void
    {
        Queue::fake();
        config([
            'donor.matching_radius_waves_km' => [5, 15, 30],
            'donor.wave_delay_minutes' => 2,
        ]);

        $nakes = $this->createNakes('approved');
        $mediumDonor = $this->createDonor();
        $mediumDonor->donorProfile->update([
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'latitude' => -6.952,
            'longitude' => 107.645,
            'is_available' => true,
        ]);

        Sanctum::actingAs($nakes, ['role:nakes']);
        $created = $this->postJson('/api/v1/nakes/requests', [
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'requested_units' => 1,
            'urgency' => 'urgent',
            'hospital_location_text' => 'RS Sukajadi Bandung',
            'latitude' => -6.882,
            'longitude' => 107.592,
        ])->assertCreated();

        $requestId = $created->json('data.id');

        Sanctum::actingAs($mediumDonor, ['role:user']);
        $this->getJson('/api/v1/donor/requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.request_id', $requestId)
            ->assertJsonPath('data.0.wave_number', 2);

        $lateDonor = $this->createDonor();
        $lateDonor->donorProfile->update([
            'blood_type' => 'A',
            'rhesus' => 'positive',
            'latitude' => -6.900,
            'longitude' => 107.600,
            'is_available' => false,
        ]);

        Sanctum::actingAs($lateDonor, ['role:user']);
        $this->putJson('/api/v1/donor/profile', [
            'blood_type' => 'O',
            'rhesus' => 'negative',
            'is_available' => true,
        ])->assertOk();

        $this->getJson('/api/v1/donor/requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.request_id', $requestId);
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

    private function completeScreening(BloodRequest $bloodRequest, User $donor): void
    {
        Sanctum::actingAs($donor, ['role:user']);
        $questions = $this->getJson('/api/v1/donor/screening-questions')->json('data');
        $answers = collect($questions)->map(fn (array $question): array => [
            'question_id' => $question['id'],
            'answer' => $question['id'] === 'sehat',
        ])->all();

        $this->postJson("/api/v1/donor/requests/{$bloodRequest->id}/screening", [
            'answers' => $answers,
            'timed_out' => false,
        ])->assertOk()->assertJsonPath('data.screening_result', 'passed');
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
