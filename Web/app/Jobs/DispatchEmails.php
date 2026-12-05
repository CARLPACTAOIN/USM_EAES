<?php

namespace App\Jobs;

use App\Services\EmailDeliveryService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchEmails implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function handle(EmailDeliveryService $emails): void
    {
        $emails->dispatchPending();
    }
}
