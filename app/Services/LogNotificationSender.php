<?php

namespace App\Services;

use App\Contracts\NotificationSender;
use App\Models\BloodRequest;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class LogNotificationSender implements NotificationSender
{
    public function sendRequestInvitation(BloodRequest $bloodRequest, User $donor): void
    {
        Log::info('Donor request invitation queued for notification delivery.', [
            'request_id' => $bloodRequest->id,
            'donor_id' => $donor->id,
        ]);
    }
}
