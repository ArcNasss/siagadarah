<?php

namespace App\Services;

use App\Contracts\NotificationSender;
use App\Jobs\SendRequestDonorWave;
use App\Models\BloodRequest;
use App\Models\DonorProfile;
use App\Models\RequestDonor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DonorMatchingService
{
    public function __construct(private NotificationSender $notificationSender) {}

    public function dispatchInitialWave(BloodRequest $bloodRequest): int
    {
        $radii = config('donor.matching_radius_waves_km', []);
        if ($radii === []) {
            return 0;
        }

        $invitedCount = 0;

        foreach (array_keys($radii) as $waveIndex) {
            $invitedCount += $this->sendWave($bloodRequest->id, $waveIndex, scheduleNext: false);

            $hasInvitations = RequestDonor::query()
                ->where('request_id', $bloodRequest->id)
                ->exists();

            if ($hasInvitations) {
                $nextWaveIndex = $waveIndex + 1;
                if (array_key_exists($nextWaveIndex, $radii)) {
                    $this->scheduleWave($bloodRequest->id, $nextWaveIndex);
                }

                break;
            }
        }

        return $invitedCount;
    }

    public function dispatchDueWaves(): int
    {
        $radii = config('donor.matching_radius_waves_km', []);
        if ($radii === []) {
            return 0;
        }

        $delayMinutes = max(1, (int) config('donor.wave_delay_minutes', 2));
        $maxWaveIndex = count($radii) - 1;
        $invitedCount = 0;

        $activeRequests = BloodRequest::query()
            ->where('status', 'active')
            ->whereRaw('reserved_units + arrived_units < requested_units')
            ->withMax('requestDonors', 'wave_number')
            ->get();

        foreach ($activeRequests as $bloodRequest) {
            $elapsedMinutes = $bloodRequest->created_at?->diffInMinutes(now()) ?? 0;
            $dueWaveIndex = min($maxWaveIndex, intdiv($elapsedMinutes, $delayMinutes));
            $highestWaveSent = (int) ($bloodRequest->request_donors_max_wave_number ?? 0);

            for ($waveIndex = $highestWaveSent; $waveIndex <= $dueWaveIndex; $waveIndex++) {
                $invitedCount += $this->sendWave($bloodRequest->id, $waveIndex, scheduleNext: false);
            }
        }

        return $invitedCount;
    }

    public function matchDonorToActiveRequests(DonorProfile $profile): int
    {
        $profile->loadMissing('user');
        if (! $this->isProfileEligible($profile)) {
            return 0;
        }

        $radii = config('donor.matching_radius_waves_km', []);
        if ($radii === []) {
            return 0;
        }

        $delayMinutes = max(1, (int) config('donor.wave_delay_minutes', 2));
        $maxWaveIndex = count($radii) - 1;
        $invitedCount = 0;

        $activeRequests = BloodRequest::query()
            ->where('status', 'active')
            ->where('blood_type', $profile->blood_type)
            ->where('rhesus', $profile->rhesus)
            ->whereRaw('reserved_units + arrived_units < requested_units')
            ->whereDoesntHave('requestDonors', fn (Builder $query) => $query->where('donor_id', $profile->user_id))
            ->withMax('requestDonors', 'wave_number')
            ->get();

        foreach ($activeRequests as $bloodRequest) {
            $elapsedMinutes = $bloodRequest->created_at?->diffInMinutes(now()) ?? 0;
            $dueWaveIndex = min($maxWaveIndex, intdiv($elapsedMinutes, $delayMinutes));
            $highestWaveIndexSent = max(0, (int) ($bloodRequest->request_donors_max_wave_number ?? 1) - 1);
            $effectiveWaveIndex = $bloodRequest->request_donors_max_wave_number === null
                ? $maxWaveIndex
                : max($dueWaveIndex, $highestWaveIndexSent);
            $radius = (float) $radii[$effectiveWaveIndex];

            $distance = $this->distanceInKilometers(
                (float) $bloodRequest->latitude,
                (float) $bloodRequest->longitude,
                (float) $profile->latitude,
                (float) $profile->longitude,
            );

            if ($distance > $radius) {
                continue;
            }

            $invited = $this->inviteCandidates(
                $bloodRequest->id,
                $effectiveWaveIndex,
                collect([['profile' => $profile, 'distance' => $distance]]),
            );
            $invitedCount += count($invited);
        }

        return $invitedCount;
    }

    public function sendWave(int $requestId, int $waveIndex, bool $scheduleNext = true): int
    {
        $request = BloodRequest::query()->find($requestId);
        $radii = config('donor.matching_radius_waves_km', []);
        $radius = $radii[$waveIndex] ?? null;

        if (! $request || $request->status !== 'active' || $radius === null) {
            return 0;
        }

        $latitudeDelta = (float) $radius / 111.045;
        $longitudeScale = max(abs(cos(deg2rad((float) $request->latitude))), 0.01);
        $longitudeDelta = min(180, (float) $radius / (111.045 * $longitudeScale));
        $westLongitude = (float) $request->longitude - $longitudeDelta;
        $eastLongitude = (float) $request->longitude + $longitudeDelta;
        $alreadyInvited = DB::table('request_donors')
            ->select('donor_id')
            ->where('request_id', $request->id);

        $profiles = DonorProfile::query()
            ->where('blood_type', $request->blood_type)
            ->where('rhesus', $request->rhesus)
            ->where('is_available', true)
            ->whereBetween('latitude', [
                max(-90, (float) $request->latitude - $latitudeDelta),
                min(90, (float) $request->latitude + $latitudeDelta),
            ])
            ->where(function (Builder $query) use ($westLongitude, $eastLongitude): void {
                if ($westLongitude < -180) {
                    $query->where('longitude', '>=', $westLongitude + 360)
                        ->orWhere('longitude', '<=', $eastLongitude);
                } elseif ($eastLongitude > 180) {
                    $query->where('longitude', '>=', $westLongitude)
                        ->orWhere('longitude', '<=', $eastLongitude - 360);
                } else {
                    $query->whereBetween('longitude', [$westLongitude, $eastLongitude]);
                }
            })
            ->where(function ($query) {
                $query->whereNull('cooldown_until')
                    ->orWhere('cooldown_until', '<=', now());
            })
            ->whereHas('user', function (Builder $query) {
                $query->where('role', 'user')
                    ->where('is_active', true)
                    ->whereDoesntHave('requestDonors', fn (Builder $requests) => $requests->where('status', 'otw'));
            })
            ->whereNotIn('user_id', $alreadyInvited)
            ->with('user')
            ->get();

        $candidates = $profiles
            ->map(fn (DonorProfile $profile): array => [
                'profile' => $profile,
                'distance' => $this->distanceInKilometers(
                    (float) $request->latitude,
                    (float) $request->longitude,
                    (float) $profile->latitude,
                    (float) $profile->longitude,
                ),
            ])
            ->filter(fn (array $candidate): bool => $candidate['distance'] <= (float) $radius)
            ->sortBy('distance')
            ->take((int) config('donor.donors_per_wave', 50));

        $recipientIds = $this->inviteCandidates($requestId, $waveIndex, $candidates);

        if ($scheduleNext) {
            $nextWaveIndex = $waveIndex + 1;

            if (array_key_exists($nextWaveIndex, $radii)) {
                $this->scheduleWave($request->id, $nextWaveIndex);
            }
        }

        return count($recipientIds);
    }

    private function scheduleWave(int $requestId, int $waveIndex): void
    {
        SendRequestDonorWave::dispatch($requestId, $waveIndex)
            ->delay(now()->addMinutes((int) config('donor.wave_delay_minutes', 2)));
    }

    private function isProfileEligible(DonorProfile $profile): bool
    {
        if (
            ! $profile->blood_type
            || ! $profile->rhesus
            || $profile->latitude === null
            || $profile->longitude === null
            || ! $profile->is_available
        ) {
            return false;
        }

        if ($profile->cooldown_until?->isFuture()) {
            return false;
        }

        $user = $profile->user;
        if (! $user || $user->role !== 'user' || ! $user->is_active) {
            return false;
        }

        return ! RequestDonor::query()
            ->where('donor_id', $profile->user_id)
            ->where('status', 'otw')
            ->exists();
    }

    /**
     * @param  Collection<int, array{profile: DonorProfile, distance: float}>  $candidates
     * @return array<int, int>
     */
    private function inviteCandidates(int $requestId, int $waveIndex, Collection $candidates): array
    {
        $recipientIds = DB::transaction(function () use ($candidates, $requestId, $waveIndex): array {
            $lockedRequest = BloodRequest::query()
                ->whereKey($requestId)
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest || $lockedRequest->status !== 'active') {
                return [];
            }

            $recipientIds = [];

            foreach ($candidates as $candidate) {
                $profile = $candidate['profile'];
                $profileIsAvailable = DonorProfile::query()
                    ->whereKey($profile->id)
                    ->where('is_available', true)
                    ->where(function (Builder $query) {
                        $query->whereNull('cooldown_until')
                            ->orWhere('cooldown_until', '<=', now());
                    })
                    ->lockForUpdate()
                    ->first() !== null;
                $donorIsActive = User::query()
                    ->whereKey($profile->user_id)
                    ->where('role', 'user')
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first() !== null;
                $donorIsAlreadyOtw = RequestDonor::query()
                    ->where('donor_id', $profile->user_id)
                    ->where('status', 'otw')
                    ->exists();

                if (! $profileIsAvailable || ! $donorIsActive || $donorIsAlreadyOtw) {
                    continue;
                }

                $sentAt = now();
                $inserted = DB::table('request_donors')->insertOrIgnore([
                    'request_id' => $requestId,
                    'donor_id' => $profile->user_id,
                    'status' => 'sent',
                    'sent_at' => $sentAt,
                    'wave_number' => $waveIndex + 1,
                    'distance_km' => round($candidate['distance'], 2),
                    'response_deadline' => $sentAt->copy()->addMinutes(
                        (int) config('donor.response_window_minutes', 15),
                    ),
                    'created_at' => $sentAt,
                    'updated_at' => $sentAt,
                ]);

                if ($inserted === 1) {
                    $recipientIds[] = $profile->user_id;
                }
            }

            return $recipientIds;
        });

        $activeRequest = BloodRequest::query()->whereKey($requestId)->where('status', 'active')->first();
        $donors = User::query()
            ->whereIn('id', $recipientIds)
            ->where('role', 'user')
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        if ($activeRequest) {
            foreach ($recipientIds as $recipientId) {
                $isStillInvited = RequestDonor::query()
                    ->where('request_id', $requestId)
                    ->where('donor_id', $recipientId)
                    ->where('status', 'sent')
                    ->exists();
                $donor = $donors->get($recipientId);

                if ($isStillInvited && $donor) {
                    $this->notificationSender->sendRequestInvitation($activeRequest, $donor);
                }
            }
        }

        return $recipientIds;
    }

    private function distanceInKilometers(float $latitudeA, float $longitudeA, float $latitudeB, float $longitudeB): float
    {
        $latitudeDelta = deg2rad($latitudeB - $latitudeA);
        $longitudeDelta = deg2rad($longitudeB - $longitudeA);
        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($latitudeA)) * cos(deg2rad($latitudeB)) * sin($longitudeDelta / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }
}
