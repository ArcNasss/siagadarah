<?php

namespace App\Http\Controllers;

use App\Http\Requests\SetNakesHospitalRequest;
use App\Http\Requests\UpdateNakesHospitalRequest;
use App\Http\Resources\HospitalResource;
use App\Http\Resources\UserResource;
use App\Models\Hospital;
use App\Services\NakesHospitalAssignmentService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class HospitalApiController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return HospitalResource::collection(
            Hospital::query()
                ->where('verification_status', 'approved')
                ->where('is_active', true)
                ->orderBy('name')
                ->paginate(20),
        );
    }

    public function update(
        SetNakesHospitalRequest $request,
        NakesHospitalAssignmentService $hospitalAssignment,
    ): UserResource {
        DB::transaction(fn () => $hospitalAssignment->assign(
            $request->user(),
            $request->validated(),
        ));

        return UserResource::make($request->user()->load('hospitalStaff.hospital'));
    }

    public function updateDetails(UpdateNakesHospitalRequest $request): UserResource
    {
        $staff = $request->user()->hospitalStaff()->with('hospital')->first();
        abort_if(! $staff, 409, 'Akun nakes belum terhubung ke rumah sakit/UTD.');

        $staff->hospital->update($request->validated());

        return UserResource::make($request->user()->load('hospitalStaff.hospital'));
    }
}
