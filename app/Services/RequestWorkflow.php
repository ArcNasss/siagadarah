<?php

namespace App\Services;

use App\Models\BloodRequest;
use App\Models\DonorProfile;
use App\Models\RequestDonor;
use App\Models\TrustEvent;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RequestWorkflow
{
    public function markOpened(BloodRequest $bloodRequest, User $donor): RequestDonor
    {
        return DB::transaction(function () use ($bloodRequest, $donor): RequestDonor {
            $request = BloodRequest::query()->whereKey($bloodRequest->id)->lockForUpdate()->firstOrFail();
            $record = $request->requestDonors()
                ->where('donor_id', $donor->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->status !== 'active') {
                abort(409, 'Permintaan tidak lagi aktif.');
            }

            if ($record->response_deadline?->isPast()) {
                $record->update(['status' => 'expired']);

                return $record->refresh();
            }

            if ($record->status === 'sent') {
                $record->update(['status' => 'opened', 'opened_at' => now()]);
            } elseif ($record->status !== 'opened') {
                abort(409, 'Status undangan tidak dapat dibuka.');
            }

            return $record->refresh();
        });
    }

    public function decline(BloodRequest $bloodRequest, User $donor): RequestDonor
    {
        $record = DB::transaction(function () use ($bloodRequest, $donor): RequestDonor {
            $request = BloodRequest::query()->whereKey($bloodRequest->id)->lockForUpdate()->firstOrFail();
            $record = $request->requestDonors()
                ->where('donor_id', $donor->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->response_deadline?->isPast() && in_array($record->status, ['sent', 'opened'], true)) {
                $record->update(['status' => 'expired']);

                return $record->refresh();
            }

            if ($request->status !== 'active' || ! in_array($record->status, ['sent', 'opened'], true)) {
                abort(409, 'Undangan tidak dapat ditolak pada status saat ini.');
            }

            $record->update(['status' => 'declined']);

            return $record->refresh();
        });

        app(DonorMatchingService::class)->dispatchInitialWave($bloodRequest);

        return $record;
    }

    /**
     * @param  array<int, array{question_id: string, answer: bool}>  $answers
     */
    public function submitScreening(
        BloodRequest $bloodRequest,
        User $donor,
        array $answers,
        bool $timedOut,
        DonorScreeningService $screening,
    ): RequestDonor {
        return DB::transaction(function () use ($bloodRequest, $donor, $answers, $timedOut, $screening): RequestDonor {
            $request = BloodRequest::query()->whereKey($bloodRequest->id)->lockForUpdate()->firstOrFail();
            $record = $request->requestDonors()
                ->where('donor_id', $donor->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->status !== 'active' || $record->status !== 'opened') {
                abort(409, 'Praskrining hanya dapat dilakukan pada undangan yang sudah dibuka.');
            }

            if ($record->screened_at !== null) {
                abort(409, 'Praskrining untuk tawaran ini sudah diselesaikan.');
            }

            $record->update([
                'screening_result' => $screening->passes($donor, $answers, $timedOut) ? 'passed' : 'failed',
                'screening_version' => config('donor.screening.version'),
                'screened_at' => now(),
            ]);

            return $record->refresh();
        });
    }

    public function reserveOtw(BloodRequest $bloodRequest, User $donor): RequestDonor
    {
        return DB::transaction(function () use ($bloodRequest, $donor): RequestDonor {
            $request = BloodRequest::query()->whereKey($bloodRequest->id)->lockForUpdate()->firstOrFail();
            $record = $request->requestDonors()
                ->where('donor_id', $donor->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($request->status !== 'active' || $record->status !== 'opened') {
                abort(409, 'Permintaan atau undangan tidak dapat diproses pada status saat ini.');
            }

            if ($record->response_deadline?->isPast()) {
                abort(409, 'Masa berlaku tawaran sudah habis.');
            }

            if (
                $record->screening_result !== 'passed'
                || $record->screening_version !== config('donor.screening.version')
                || $record->screened_at === null
            ) {
                abort(409, 'Praskrining harus lolos sebelum Anda dapat menekan OTW.');
            }

            if ($request->reserved_units + $request->arrived_units >= $request->requested_units) {
                abort(409, 'Kuota donor sudah terpenuhi.');
            }

            $profile = DonorProfile::query()
                ->where('user_id', $donor->id)
                ->lockForUpdate()
                ->first();

            if (! $profile) {
                abort(409, 'Lengkapi profil donor sebelum menekan OTW.');
            }

            if ($profile->cooldown_until?->isFuture()) {
                abort(409, 'Anda masih dalam masa cooldown donor.');
            }

            if (RequestDonor::query()->where('donor_id', $donor->id)->where('status', 'otw')->exists()) {
                abort(409, 'Anda sudah memiliki lock OTW aktif untuk permintaan lain.');
            }

            $code = Str::random(48);
            $reserved = DB::table('blood_requests')
                ->where('id', $request->id)
                ->whereRaw('reserved_units + arrived_units < requested_units')
                ->increment('reserved_units');

            if ($reserved !== 1) {
                abort(409, 'Kuota donor sudah terpenuhi.');
            }

            $record->update([
                'status' => 'otw',
                'otw_at' => now(),
                'expires_at' => now()->addMinutes((int) config('donor.otw_lock_minutes', 60)),
                'arrival_code' => $code,
                'arrival_code_hash' => hash('sha256', $code),
            ]);

            return $record->refresh();
        });
    }

    public function cancelByDonor(BloodRequest $bloodRequest, User $donor, string $reason = ''): RequestDonor
    {
        $record = DB::transaction(function () use ($bloodRequest, $donor, $reason): RequestDonor {
            $request = BloodRequest::query()->whereKey($bloodRequest->id)->lockForUpdate()->firstOrFail();
            $record = $request->requestDonors()
                ->where('donor_id', $donor->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->status !== 'otw' || $request->status !== 'active') {
                abort(409, 'Tiket tidak dapat dibatalkan pada status saat ini.');
            }

            if ($record->expires_at?->isPast()) {
                $this->markNoShow($request, $record);

                return $record->refresh();
            }

            $record->update([
                'status' => 'cancelled',
                'cancelled_by' => 'donor',
                'cancellation_reason' => $reason === '' ? null : $reason,
                'arrival_code' => null,
                'arrival_code_hash' => null,
            ]);
            $request->decrement('reserved_units');

            return $record->refresh();
        });

        if ($record->status === 'cancelled') {
            app(DonorMatchingService::class)->dispatchInitialWave($bloodRequest);
        }

        return $record;
    }

    public function confirmArrival(BloodRequest $bloodRequest, string $code): ?RequestDonor
    {
        $record = DB::transaction(function () use ($bloodRequest, $code): ?RequestDonor {
            $request = BloodRequest::query()->whereKey($bloodRequest->id)->lockForUpdate()->firstOrFail();
            $record = $request->requestDonors()
                ->where('arrival_code_hash', hash('sha256', $code))
                ->where('status', 'otw')
                ->lockForUpdate()
                ->first();

            if (! $record || $request->status !== 'active') {
                abort(422, 'Kode kedatangan tidak valid untuk permintaan ini.');
            }

            if ($record->expires_at?->isPast()) {
                $this->markNoShow($request, $record);

                return null;
            }

            $record->update([
                'status' => 'arrived',
                'arrived_at' => now(),
                'arrival_code' => null,
                'arrival_code_hash' => null,
            ]);
            $request->reserved_units--;
            $request->arrived_units++;
            $request->status = $request->arrived_units >= $request->requested_units ? 'fulfilled' : 'active';
            $request->save();

            DonorProfile::query()
                ->where('user_id', $record->donor_id)
                ->lockForUpdate()
                ->firstOrFail()
                ->update(['cooldown_until' => now()->addDays((int) config('donor.cooldown_days', 56))]);

            return $record->refresh();
        });

        if (! $record) {
            app(DonorMatchingService::class)->dispatchInitialWave($bloodRequest);
        }

        return $record;
    }

    public function complete(BloodRequest $bloodRequest): BloodRequest
    {
        return DB::transaction(function () use ($bloodRequest): BloodRequest {
            $request = BloodRequest::query()->whereKey($bloodRequest->id)->lockForUpdate()->firstOrFail();

            if ($request->status !== 'fulfilled') {
                abort(409, 'Hanya permintaan fulfilled yang dapat diselesaikan.');
            }

            $request->update(['status' => 'completed']);

            return $request->refresh();
        });
    }

    public function cancel(BloodRequest $bloodRequest): BloodRequest
    {
        return DB::transaction(function () use ($bloodRequest): BloodRequest {
            $request = BloodRequest::query()->whereKey($bloodRequest->id)->lockForUpdate()->firstOrFail();

            if ($request->status !== 'active') {
                abort(409, 'Hanya permintaan active yang dapat dibatalkan.');
            }

            $otwCount = $request->requestDonors()->where('status', 'otw')->count();
            $request->requestDonors()
                ->whereIn('status', ['sent', 'opened', 'otw'])
                ->update([
                    'status' => 'cancelled',
                    'cancelled_by' => 'nakes',
                    'arrival_code' => null,
                    'arrival_code_hash' => null,
                    'updated_at' => now(),
                ]);
            $request->reserved_units -= $otwCount;
            $request->status = 'cancelled';
            $request->save();

            return $request->refresh();
        });
    }

    public function expireOtwLocks(): int
    {
        $expiredCount = 0;

        RequestDonor::query()
            ->where('status', 'otw')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(200, function ($candidates) use (&$expiredCount): void {
                foreach ($candidates as $candidate) {
                    $requestId = DB::transaction(function () use ($candidate): ?int {
                        $request = BloodRequest::query()
                            ->whereKey($candidate->request_id)
                            ->lockForUpdate()
                            ->first();

                        if (! $request) {
                            return null;
                        }

                        $record = $request->requestDonors()
                            ->whereKey($candidate->id)
                            ->lockForUpdate()
                            ->first();

                        if (! $record || $record->status !== 'otw' || $record->expires_at?->isFuture()) {
                            return null;
                        }

                        $this->markNoShow($request, $record);

                        return $request->id;
                    });

                    if ($requestId !== null) {
                        $expiredCount++;
                        $expiredRequest = BloodRequest::query()->find($requestId);
                        if ($expiredRequest) {
                            app(DonorMatchingService::class)->dispatchInitialWave($expiredRequest);
                        }
                    }
                }
            });

        return $expiredCount;
    }

    public function expireInvitations(): int
    {
        $expiredCount = 0;

        RequestDonor::query()
            ->whereIn('status', ['sent', 'opened'])
            ->whereNotNull('response_deadline')
            ->where('response_deadline', '<=', now())
            ->chunkById(200, function ($candidates) use (&$expiredCount): void {
                foreach ($candidates as $candidate) {
                    $expired = DB::transaction(function () use ($candidate): bool {
                        $request = BloodRequest::query()
                            ->whereKey($candidate->request_id)
                            ->lockForUpdate()
                            ->first();

                        if (! $request) {
                            return false;
                        }

                        $record = $request->requestDonors()
                            ->whereKey($candidate->id)
                            ->lockForUpdate()
                            ->first();

                        if (
                            ! $record
                            || ! in_array($record->status, ['sent', 'opened'], true)
                            || $record->response_deadline?->isFuture()
                        ) {
                            return false;
                        }

                        $record->update(['status' => 'expired']);

                        return true;
                    });

                    if ($expired) {
                        $expiredCount++;
                    }
                }
            });

        return $expiredCount;
    }

    private function markNoShow(BloodRequest $request, RequestDonor $record): void
    {
        $record->update([
            'status' => 'no_show',
            'arrival_code' => null,
            'arrival_code_hash' => null,
        ]);
        $request->reserved_units--;
        $request->save();

        $profile = DonorProfile::query()
            ->where('user_id', $record->donor_id)
            ->lockForUpdate()
            ->firstOrFail();
        $penalty = (int) config('donor.no_show_penalty', 15);
        $previousScore = $profile->trust_score;
        $profile->trust_score = max(0, $previousScore - $penalty);
        $profile->save();

        TrustEvent::query()->create([
            'donor_id' => $record->donor_id,
            'request_id' => $request->id,
            'delta' => $profile->trust_score - $previousScore,
            'reason' => 'no_show',
            'note' => 'Tidak hadir pada tiket SD'.$record->id,
        ]);

        UserNotification::query()->create([
            'user_id' => $record->donor_id,
            'type' => 'score',
            'title' => 'Trust Score diperbarui',
            'body' => 'Kamu tercatat tidak hadir setelah mengunci jadwal. Batalkan tiket jika berhalangan.',
            'payload' => ['ticketId' => $request->id],
        ]);
    }
}
