<?php

namespace App\Console\Commands;

use App\Services\QueueOutboxService;
use Illuminate\Console\Command;

class RequeueStalledScans extends Command
{
    protected $signature = 'eaes:requeue-stalled-scans';

    protected $description = 'Queue uploaded scans again when their attendance resolution was lost or gave up.';

    public function handle(QueueOutboxService $outbox): int
    {
        $jobs = $outbox->requeueStalledScans();

        $this->info("Queued {$jobs} attendance resolution job(s) for stalled scans.");

        return self::SUCCESS;
    }
}
