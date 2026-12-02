<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\PhoneAvailabilityRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\DonorProfile;
use App\Models\NakesProfile;
use App\Models\User;
use App\Services\NakesHospitalAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(
        RegisterRequest $request,
        NakesHospitalAssignmentService $hospitalAssignment,
    ): JsonResponse {
        $validated = $request->validated();
        $strPath = $request->file('str')?->store('nakes-str', 'local');

        $user = DB::transaction(function () use ($validated, $strPath, $hospitalAssignment): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'password' => $validated['password'],
                'role' => $validated['role'],
            ]);

            if ($user->role === 'user') {
                DonorProfile::create([
                    'user_id' => $user->id,
                    'phone' => $user->phone,
                    'is_available' => true,
                    'onboarding_step' => 'profile',
                    'trust_score' => 100,
                ]);
            } else {
                NakesProfile::create([
                    'user_id' => $user->id,
                    'str_path' => $strPath,
                    'verification_status' => 'pending',
                ]);

                $hospitalAssignment->assign($user, $validated);
            }

            return $user;
        });

        $token = $user->createToken(
            $validated['device_name'] ?? 'mobile',
            ['role:'.$user->role],
        )->plainTextToken;

        return response()->json([
            'data' => UserResource::make($user->load([
                'donorProfile.district',
                'nakesProfile',
                'hospitalStaff.hospital',
            ])),
            'token' => $token,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $identifier = $validated['identifier'] ?? $validated['email'];
        $user = User::query()->where('email', $identifier)->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Email atau password tidak valid.'], 401);
        }

        if (isset($validated['role']) && $user->role !== $validated['role']) {
            return response()->json(['message' => 'Akun tidak memiliki role yang diminta.'], 403);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Akun tidak aktif.'], 403);
        }

        $token = $user->createToken(
            $validated['device_name'] ?? 'mobile',
            ['role:'.$user->role],
        )->plainTextToken;

        return response()->json([
            'data' => UserResource::make($user->load([
                'donorProfile.district',
                'nakesProfile',
                'hospitalStaff.hospital',
            ])),
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Berhasil logout.']);
    }

    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user()->load([
            'donorProfile.district',
            'nakesProfile',
            'hospitalStaff.hospital',
        ]));
    }

    public function phoneAvailability(PhoneAvailabilityRequest $request): JsonResponse
    {
        $available = ! User::query()->where('phone', $request->validated('phone'))->exists();

        return response()->json(['available' => $available]);
    }
}
