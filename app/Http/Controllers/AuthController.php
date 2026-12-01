<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\NakesProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $strPath = $request->file('str')?->store('nakes-str', 'local');

        $user = DB::transaction(function () use ($validated, $strPath): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => $validated['role'],
            ]);

            if ($user->role === 'nakes') {
                NakesProfile::create([
                    'user_id' => $user->id,
                    'str_path' => $strPath,
                    'verification_status' => 'pending',
                ]);
            }

            return $user;
        });

        $token = $user->createToken(
            $validated['device_name'] ?? 'mobile',
            ['role:'.$user->role],
        )->plainTextToken;

        return response()->json([
            'data' => UserResource::make($user->load(['donorProfile', 'nakesProfile'])),
            'token' => $token,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::query()->where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Email atau password tidak valid.'], 401);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Akun tidak aktif.'], 403);
        }

        $token = $user->createToken(
            $validated['device_name'] ?? 'mobile',
            ['role:'.$user->role],
        )->plainTextToken;

        return response()->json([
            'data' => UserResource::make($user->load(['donorProfile', 'nakesProfile'])),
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
        return UserResource::make($request->user()->load(['donorProfile', 'nakesProfile']));
    }
}
