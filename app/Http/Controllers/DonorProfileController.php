<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDonorProfileRequest;
use App\Http\Resources\DonorProfileResource;
use App\Models\District;
use App\Services\DonorMatchingService;
use Illuminate\Http\Request;

class DonorProfileController extends Controller
{
    public function show(Request $request): DonorProfileResource
    {
        $profile = $request->user()->donorProfile()->firstOrCreate(
            [],
            ['is_available' => true, 'onboarding_step' => 'profile', 'trust_score' => 100],
        );

        return DonorProfileResource::make($profile->load('district'));
    }

    public function update(UpdateDonorProfileRequest $request, DonorMatchingService $matching): DonorProfileResource
    {
        $validated = $request->validated();
        $user = $request->user();
        $profile = $user->donorProfile()->firstOrCreate(
            [],
            ['is_available' => true, 'onboarding_step' => 'profile', 'trust_score' => 100],
        );

        if (array_key_exists('name', $validated)) {
            $user->update(['name' => $validated['name']]);
        }

        if (array_key_exists('phone', $validated)) {
            $user->update(['phone' => $validated['phone']]);
            $profile->phone = $validated['phone'];
        }

        if (array_key_exists('district_id', $validated) && $validated['district_id'] !== null) {
            $district = District::query()->findOrFail($validated['district_id']);
            $validated['latitude'] = $district->latitude;
            $validated['longitude'] = $district->longitude;
            $validated['location_text'] = $district->name;
        }

        if (array_key_exists('blood_type', $validated) && $validated['blood_type'] === null) {
            $validated['rhesus'] = null;
        }

        unset($validated['name'], $validated['phone']);
        $profile->fill($validated)->save();

        $matching->matchDonorToActiveRequests($profile->refresh());

        return DonorProfileResource::make($profile->load('district'));
    }
}
