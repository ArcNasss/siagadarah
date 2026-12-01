<?php

namespace App\Policies;

use App\Models\RequestDonor;
use App\Models\User;

class RequestDonorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role === 'user';
    }

    public function view(User $user, RequestDonor $requestDonor): bool
    {
        return $user->is_active
            && $user->role === 'user'
            && $requestDonor->donor_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role === 'user';
    }

    public function update(User $user, RequestDonor $requestDonor): bool
    {
        return $this->view($user, $requestDonor);
    }
}
