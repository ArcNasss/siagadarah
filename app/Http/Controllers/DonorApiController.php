<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitDonorScreeningRequest;
use App\Http\Requests\UpdateDonorOnboardingRequest;
use App\Http\Resources\DonorProfileResource;
use App\Http\Resources\RequestDonorResource;
use App\Models\BloodRequest;
use App\Models\TrustEvent;
use App\Services\DonorScreeningService;
use App\Services\RequestWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DonorApiController extends Controller
{
    public function screeningQuestions(Request $request, DonorScreeningService $screening): JsonResponse
    {
        return response()->json([
            'version' => config('donor.screening.version'),
            'data' => $screening->questions($request->user()),
        ]);
    }

    public function submitScreening(
        SubmitDonorScreeningRequest $request,
        BloodRequest $bloodRequest,
        DonorScreeningService $screening,
        RequestWorkflow $workflow,
    ): RequestDonorResource {
        Gate::authorize('view', $bloodRequest);
        $validated = $request->validated();

        return RequestDonorResource::make(
            $workflow->submitScreening(
                $bloodRequest,
                $request->user(),
                $validated['answers'],
                $validated['timed_out'],
                $screening,
            )->load('bloodRequest.nakes'),
        );
    }

    public function onboarding(UpdateDonorOnboardingRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $profile = $request->user()->donorProfile()->firstOrCreate(
            [],
            ['is_available' => true, 'onboarding_step' => 'profile', 'trust_score' => 100],
        );

        $changes = [
            'onboarding_step' => $validated['step'] === 'finish' ? 'done' : $validated['step'],
        ];
        if (array_key_exists('notif_permission', $validated)) {
            $changes['notif_permission'] = $validated['notif_permission'];
        }
        $profile->update($changes);

        return response()->json([
            'data' => DonorProfileResource::make($profile->refresh()->load('district')),
        ]);
    }

    public function trustEvents(Request $request): JsonResponse
    {
        $events = TrustEvent::query()
            ->where('donor_id', $request->user()->id)
            ->latest('created_at')
            ->limit(100)
            ->get()
            ->map(fn (TrustEvent $event): array => [
                'id' => $event->id,
                'ticket_id' => $event->request_id,
                'delta' => $event->delta,
                'reason' => $event->reason,
                'note' => $event->note,
                'created_at' => $event->created_at,
            ]);

        return response()->json(['data' => $events]);
    }
}
