<?php

namespace App\Jobs;

use App\Services\DonorMatchingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendRequestDonorWave implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $requestId,
        public int $waveIndex,
    ) {}

    public function handle(DonorMatchingService $matchingService): void
    {
        $matchingService->sendWave($this->requestId, $this->waveIndex);
    }
}
