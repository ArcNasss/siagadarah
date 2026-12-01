<?php

namespace App\Http\Controllers;

use App\Models\BloodRequest;
use App\Models\DonorProfile;
use App\Models\NakesProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminStatisticsController extends Controller
{
    public function index(): JsonResponse
    {
        $requestStatuses = BloodRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $nakesStatuses = NakesProfile::query()
            ->selectRaw('verification_status, COUNT(*) as total')
            ->groupBy('verification_status')
            ->pluck('total', 'verification_status');

        return response()->json([
            'data' => [
                'requests_by_status' => $requestStatuses,
                'donors' => User::query()->where('role', 'user')->where('is_active', true)->count(),
                'nakes_by_verification_status' => $nakesStatuses,
                'active_donors_in_cooldown' => DonorProfile::query()
                    ->whereNotNull('cooldown_until')
                    ->where('cooldown_until', '>', now())
                    ->count(),
            ],
        ]);
    }
}
