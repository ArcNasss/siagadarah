<?php

namespace App\Http\Controllers;

use App\Models\District;
use Illuminate\Http\JsonResponse;

class DistrictController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => District::query()
                ->orderBy('name')
                ->get(['id', 'name', 'city', 'latitude', 'longitude']),
        ]);
    }
}
