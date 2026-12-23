<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\PendingStudentLink;
use App\Models\RawScan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Removes QR values that were never matched to a person once the retention period has passed (final audit M-12). */
class PruneUnlinkedScans extends Command
{
    protected $signature = 'eaes:prune-unlinked-scans';

    protected $description = 'Delete never-linked scans of events that ended before the configured retention period.';

    public function handle(): int
    {
        $days = (int) config('services.eaes.unlinked_scan_retention_days');
        if ($days < 1) {
            $this->info('No retention period is set, so nothing was deleted.');

            return self::SUCCESS;
        }

        $events = Event::query()->where('end_date', '<', today()->subDays($days))->select('id');
        $deleted = DB::transaction(function () use ($events): int {
            PendingStudentLink::whereIn('event_id', $events)->whereIn('status', ['pending', 'flagged'])->delete();

            return RawScan::whereIn('event_id', $events)->whereNull('student_id')->delete();
        });
        $this->info("Deleted {$deleted} never-linked scan(s).");

        return self::SUCCESS;
    }
}
