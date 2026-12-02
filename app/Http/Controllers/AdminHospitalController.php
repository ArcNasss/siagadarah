<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateHospitalRequest;
use App\Http\Requests\RejectHospitalRequest;
use App\Http\Resources\HospitalResource;
use App\Models\Hospital;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminHospitalController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return HospitalResource::collection(
            Hospital::query()
                ->withCount('staff')
                ->latest()
                ->paginate(20),
        );
    }

    public function store(CreateHospitalRequest $request): JsonResponse
    {
        $hospital = Hospital::query()->create([
            ...$request->validated(),
            'created_by' => $request->user()->id,
            'is_active' => true,
            'verification_status' => 'approved',
        ]);

        return response()->json(['data' => HospitalResource::make($hospital)], 201);
    }

    public function approve(Hospital $hospital): JsonResponse
    {
        $this->ensurePending($hospital);
        $hospital->update([
            'is_active' => true,
            'verification_status' => 'approved',
            'rejection_reason' => null,
        ]);

        return response()->json(['data' => HospitalResource::make($hospital->refresh())]);
    }

    public function reject(RejectHospitalRequest $request, Hospital $hospital): JsonResponse
    {
        $this->ensurePending($hospital);
        $hospital->update([
            'is_active' => false,
            'verification_status' => 'rejected',
            'rejection_reason' => $request->validated('rejection_reason'),
        ]);

        return response()->json(['data' => HospitalResource::make($hospital->refresh())]);
    }

    private function ensurePending(Hospital $hospital): void
    {
        abort_unless(
            $hospital->verification_status === 'pending',
            409,
            'Hanya pengajuan rumah sakit/UTD pending yang dapat ditinjau.',
        );
    }
}
