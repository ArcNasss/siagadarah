<?php

namespace App\Console\Commands;

use App\Services\RequestWorkflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('donors:expire-locks')]
#[Description('Release donor quota reservations whose OTW lock has expired')]
class ExpireDonorLocks extends Command
{
    public function handle(RequestWorkflow $workflow): int
    {
        $expiredCount = $workflow->expireOtwLocks();

        $this->info("Expired {$expiredCount} donor lock(s).");

        return self::SUCCESS;
    }
}
