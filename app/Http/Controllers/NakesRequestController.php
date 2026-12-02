<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmArrivalRequest;
use App\Http\Requests\StoreBloodRequestRequest;
use App\Http\Resources\BloodRequestResource;
use App\Http\Resources\RequestDonorResource;
use App\Models\BloodRequest;
use App\Services\DonorMatchingService;
use App\Services\RequestWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class NakesRequestController extends Controller
{
    public function index(DonorMatchingService $matching): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', BloodRequest::class);
        $matching->dispatchDueWaves();

        $requests = BloodRequest::query()
            ->where('nakes_id', auth()->id())
            ->withCount([
                'requestDonors as sent_count',
                'requestDonors as opened_count' => fn ($query) => $query->whereNotNull('opened_at'),
                'requestDonors as otw_count' => fn ($query) => $query->where('status', 'otw'),
                'requestDonors as arrived_count' => fn ($query) => $query->where('status', 'arrived'),
            ])
            ->latest()
            ->paginate(20);

        return BloodRequestResource::collection($requests);
    }

    public function store(StoreBloodRequestRequest $request, DonorMatchingService $matching): JsonResponse
    {
        $hospital = $request->user()->hospitalStaff?->hospital;
        $validated = $request->validated();

        $bloodRequest = BloodRequest::create([
            'hospital_name' => $hospital?->name,
            'hospital_phone' => $hospital?->phone,
            ...$validated,
            'nakes_id' => $request->user()->id,
            'status' => 'active',
        ]);

        // Run initial matching synchronously so invitations exist even without a queue worker.
        $matching->dispatchInitialWave($bloodRequest);

        return BloodRequestResource::make($bloodRequest)->response()->setStatusCode(201);
    }

    public function show(BloodRequest $bloodRequest): BloodRequestResource
    {
        Gate::authorize('view', $bloodRequest);

        return BloodRequestResource::make($bloodRequest->loadCount([
            'requestDonors as sent_count',
            'requestDonors as opened_count' => fn ($query) => $query->whereNotNull('opened_at'),
            'requestDonors as otw_count' => fn ($query) => $query->where('status', 'otw'),
            'requestDonors as arrived_count' => fn ($query) => $query->where('status', 'arrived'),
        ]));
    }

    public function confirmArrival(
        ConfirmArrivalRequest $request,
        BloodRequest $bloodRequest,
        RequestWorkflow $workflow,
    ): RequestDonorResource {
        Gate::authorize('update', $bloodRequest);

        $record = $workflow->confirmArrival($bloodRequest, $request->validated('code'));

        if (! $record) {
            abort(409, 'Lock donor sudah kedaluwarsa dan kuota telah dibuka kembali.');
        }

        return RequestDonorResource::make($record->load('bloodRequest'));
    }

    public function complete(BloodRequest $bloodRequest, RequestWorkflow $workflow): BloodRequestResource
    {
        Gate::authorize('update', $bloodRequest);

        return BloodRequestResource::make($workflow->complete($bloodRequest));
    }

    public function cancel(BloodRequest $bloodRequest, RequestWorkflow $workflow): BloodRequestResource
    {
        Gate::authorize('update', $bloodRequest);

        return BloodRequestResource::make($workflow->cancel($bloodRequest));
    }
}
