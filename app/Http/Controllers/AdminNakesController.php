<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminNakesIndexRequest;
use App\Http\Requests\NakesDecisionRequest;
use App\Http\Resources\NakesProfileResource;
use App\Http\Resources\UserResource;
use App\Models\NakesProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminNakesController extends Controller
{
    public function index(AdminNakesIndexRequest $request): AnonymousResourceCollection
    {
        $status = $request->validated('status', 'pending');
        $profiles = NakesProfile::query()
            ->where('verification_status', $status)
            ->with('user')
            ->latest()
            ->paginate(20);

        return NakesProfileResource::collection($profiles);
    }

    public function show(User $nakes): UserResource
    {
        abort_unless($nakes->role === 'nakes', 404);

        return UserResource::make($nakes->load('nakesProfile'));
    }

    public function approve(User $nakes): JsonResponse
    {
        abort_unless($nakes->role === 'nakes', 404);
        $profile = $nakes->nakesProfile()->firstOrFail();

        if ($profile->verification_status !== 'pending') {
            abort(409, 'Hanya akun nakes pending yang dapat ditinjau.');
        }

        abort_unless(
            $profile->str_path && Storage::disk('local')->exists($profile->str_path),
            409,
            'Dokumen STR tidak tersedia untuk diverifikasi.',
        );

        $profile->update([
            'verification_status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ]);

        return response()->json(['data' => NakesProfileResource::make($profile->refresh())]);
    }

    public function reject(NakesDecisionRequest $request, User $nakes): JsonResponse
    {
        abort_unless($nakes->role === 'nakes', 404);
        $profile = $nakes->nakesProfile()->firstOrFail();

        if ($profile->verification_status !== 'pending') {
            abort(409, 'Hanya akun nakes pending yang dapat ditinjau.');
        }

        $profile->update([
            'verification_status' => 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'rejection_reason' => $request->validated('rejection_reason'),
        ]);

        return response()->json(['data' => NakesProfileResource::make($profile->refresh())]);
    }

    public function downloadStr(User $nakes): StreamedResponse
    {
        abort_unless($nakes->role === 'nakes', 404);
        $path = $nakes->nakesProfile()->value('str_path');

        abort_unless($path && Storage::disk('local')->exists($path), 404, 'Dokumen STR tidak ditemukan.');

        return Storage::disk('local')->download($path, 'str-'.$nakes->id.'.'.pathinfo($path, PATHINFO_EXTENSION));
    }
}
