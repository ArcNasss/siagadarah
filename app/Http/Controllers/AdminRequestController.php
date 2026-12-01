<?php

namespace App\Http\Controllers;

use App\Http\Resources\BloodRequestResource;
use App\Models\BloodRequest;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminRequestController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $requests = BloodRequest::query()
            ->with('nakes')
            ->withCount([
                'requestDonors as sent_count',
                'requestDonors as opened_count' => fn ($query) => $query->whereNotNull('opened_at'),
                'requestDonors as otw_count' => fn ($query) => $query->where('status', 'otw'),
                'requestDonors as arrived_count' => fn ($query) => $query->where('status', 'arrived'),
            ])
            ->latest()
            ->paginate(25);

        return BloodRequestResource::collection($requests);
    }
}
