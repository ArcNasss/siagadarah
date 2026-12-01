<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminUsersIndexRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminUserController extends Controller
{
    public function index(AdminUsersIndexRequest $request): AnonymousResourceCollection
    {
        $users = User::query()
            ->when($request->validated('role'), fn ($query, $role) => $query->where('role', $role))
            ->when($request->has('is_active'), fn ($query) => $query->where('is_active', $request->boolean('is_active')))
            ->with(['donorProfile', 'nakesProfile'])
            ->latest()
            ->paginate(20);

        return UserResource::collection($users);
    }

    public function show(User $user): UserResource
    {
        return UserResource::make($user->load(['donorProfile', 'nakesProfile']));
    }

    public function deactivate(User $user): UserResource
    {
        if ($user->role === 'admin' || $user->id === auth()->id()) {
            abort(409, 'Akun admin aktif tidak dapat dinonaktifkan melalui endpoint ini.');
        }

        $user->update(['is_active' => false]);
        $user->tokens()->delete();

        return UserResource::make($user->refresh());
    }
}
