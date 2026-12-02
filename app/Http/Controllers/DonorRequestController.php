<?php

namespace App\Http\Controllers;

use App\Http\Resources\RequestDonorResource;
use App\Models\BloodRequest;
use App\Models\RequestDonor;
use App\Services\DonorMatchingService;
use App\Services\RequestWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class DonorRequestController extends Controller
{
    public function index(Request $request, DonorMatchingService $matching, RequestWorkflow $workflow): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', RequestDonor::class);
        $workflow->expireOtwLocks();
        $workflow->expireInvitations();
        $matching->dispatchDueWaves();

        $records = RequestDonor::query()
            ->where('donor_id', $request->user()->id)
            ->whereIn('status', ['sent', 'opened', 'otw'])
            ->whereHas('bloodRequest', fn ($query) => $query->where('status', 'active'))
            ->with('bloodRequest.nakes')
            ->latest('sent_at')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100));

        return RequestDonorResource::collection($records);
    }

    public function show(BloodRequest $bloodRequest): RequestDonorResource
    {
        Gate::authorize('view', $bloodRequest);

        $record = RequestDonor::query()
            ->where('request_id', $bloodRequest->id)
            ->where('donor_id', auth()->id())
            ->with('bloodRequest.nakes')
            ->firstOrFail();

        return RequestDonorResource::make($record);
    }

    public function open(BloodRequest $bloodRequest, RequestWorkflow $workflow): RequestDonorResource
    {
        Gate::authorize('view', $bloodRequest);

        return RequestDonorResource::make(
            $workflow->markOpened($bloodRequest, auth()->user())->load('bloodRequest.nakes'),
        );
    }

    public function decline(BloodRequest $bloodRequest, RequestWorkflow $workflow): RequestDonorResource
    {
        Gate::authorize('view', $bloodRequest);

        return RequestDonorResource::make(
            $workflow->decline($bloodRequest, auth()->user())->load('bloodRequest.nakes'),
        );
    }

    public function otw(BloodRequest $bloodRequest, RequestWorkflow $workflow): RequestDonorResource
    {
        Gate::authorize('view', $bloodRequest);

        return RequestDonorResource::make(
            $workflow->reserveOtw($bloodRequest, auth()->user())->load('bloodRequest.nakes'),
        );
    }

    public function cancel(BloodRequest $bloodRequest, Request $request, RequestWorkflow $workflow): RequestDonorResource
    {
        Gate::authorize('view', $bloodRequest);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return RequestDonorResource::make(
            $workflow->cancelByDonor($bloodRequest, $request->user(), $validated['reason'] ?? '')
                ->load('bloodRequest.nakes'),
        );
    }

    public function arrivalCode(BloodRequest $bloodRequest): JsonResponse
    {
        Gate::authorize('view', $bloodRequest);

        $record = RequestDonor::query()
            ->where('request_id', $bloodRequest->id)
            ->where('donor_id', auth()->id())
            ->where('status', 'otw')
            ->firstOrFail();

        if ($record->expires_at?->isPast()) {
            abort(409, 'Kode kedatangan sudah kedaluwarsa.');
        }

        $code = $record->arrival_code;

        if (! $code) {
            abort(409, 'Kode kedatangan tidak tersedia.');
        }

        return response()->json([
            'data' => [
                'code' => $code,
                'payload' => 'siaga-darah://arrival/'.$code,
                'expires_at' => $record->expires_at,
            ],
        ]);
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        $records = RequestDonor::query()
            ->where('donor_id', $request->user()->id)
            ->with('bloodRequest.nakes')
            ->latest('sent_at')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100));
        $cooldownUntil = $request->user()->donorProfile?->cooldown_until;

        return RequestDonorResource::collection($records)->additional([
            'cooldown' => [
                'cooldown_until' => $cooldownUntil,
                'cooldown_active' => $cooldownUntil?->isFuture() ?? false,
            ],
        ]);
    }
}
