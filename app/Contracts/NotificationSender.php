<?php

namespace App\Contracts;

use App\Models\BloodRequest;
use App\Models\User;

interface NotificationSender
{
    public function sendRequestInvitation(BloodRequest $bloodRequest, User $donor): void;
}
