<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDonorProfileRequest;
use App\Http\Resources\DonorProfileResource;
use Illuminate\Http\Request;

class DonorProfileController extends Controller
{
    public function show(Request $request): DonorProfileResource
    {
        return DonorProfileResource::make($request->user()->donorProfile()->firstOrFail());
    }

    public function update(UpdateDonorProfileRequest $request): DonorProfileResource
    {
        $profile = $request->user()->donorProfile()->updateOrCreate(
            ['user_id' => $request->user()->id],
            $request->validated(),
        );

        return DonorProfileResource::make($profile);
    }
}
