<?php

namespace App\Policies;

use App\Models\BloodRequest;
use App\Models\User;

class BloodRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && in_array($user->role, ['user', 'nakes', 'admin'], true);
    }

    public function view(User $user, BloodRequest $bloodRequest): bool
    {
        return $user->is_active && (
            $user->role === 'admin'
            || ($user->role === 'nakes' && $bloodRequest->nakes_id === $user->id)
            || ($user->role === 'user' && $bloodRequest->requestDonors()->where('donor_id', $user->id)->exists())
        );
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->role === 'nakes'
            && $user->nakesProfile?->verification_status === 'approved';
    }

    public function update(User $user, BloodRequest $bloodRequest): bool
    {
        return $user->is_active
            && $user->role === 'nakes'
            && $bloodRequest->nakes_id === $user->id;
    }

    public function delete(User $user, BloodRequest $bloodRequest): bool
    {
        return $this->update($user, $bloodRequest);
    }
}
