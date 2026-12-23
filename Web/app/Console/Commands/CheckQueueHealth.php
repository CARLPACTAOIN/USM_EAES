<?php

namespace App\Console\Commands;

use App\Services\EventNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CheckQueueHealth extends Command
{
    protected $signature = 'eaes:queue-health {--alert : Notify OSA when a check fails}';

    protected $description = 'Check Redis reachability and Eventia queue backlog thresholds.';

    public function handle(EventNotificationService $notifications): int
    {
        $errors = [];
        $queueConnection = config('queue.default');
        $cacheStore = config('cache.default');
        $redisRequired = $queueConnection === 'redis' || $cacheStore === 'redis';
        $thresholds = config('services.eaes.queue_health');

        if ($redisRequired) {
            try {
                $response = Redis::connection()->ping();
                if (! in_array(strtoupper((string) $response), ['PONG', '+PONG'], true)) {
                    $errors[] = 'Redis did not return PONG.';
                }

                foreach (['attendance', 'default'] as $queue) {
                    $depth = (int) Redis::connection()->lLen('queues:'.$queue);
                    $this->line("{$queue} queue depth: {$depth}");

                    if ($depth > $thresholds['max_queue_depth']) {
                        $errors[] = "{$queue} queue depth threshold exceeded.";
                    }
                }
            } catch (Throwable) {
                $errors[] = 'Redis connectivity check failed.';
            }
        }

        if (Schema::hasTable('queue_outbox_entries')) {
            $pending = DB::table('queue_outbox_entries')->whereNull('dispatched_at')->count();
            $oldest = DB::table('queue_outbox_entries')->whereNull('dispatched_at')->min('created_at');
            $oldestAge = $oldest ? Carbon::parse($oldest)->diffInSeconds(now()) : 0;

            $this->line("Pending queue outbox entries: {$pending}");
            $this->line("Oldest pending queue outbox age: {$oldestAge}s");

            if ($pending > $thresholds['max_pending_outbox_entries']) {
                $errors[] = 'Pending queue outbox threshold exceeded.';
            }

            if ($oldestAge > $thresholds['max_outbox_age_seconds']) {
                $errors[] = 'Queue outbox age threshold exceeded.';
            }
        }

        // Counts what people notice: scans that arrived but were never turned into attendance.
        $stalledScans = DB::table('raw_scans')
            ->whereNotNull('student_id')
            ->whereNull('processed_at')
            ->where('created_at', '<', now()->subMinutes($thresholds['max_scan_wait_minutes']))
            ->count();
        $this->line("Scans waiting too long: {$stalledScans}");
        if ($stalledScans > 0) {
            $errors[] = "{$stalledScans} scans have waited more than {$thresholds['max_scan_wait_minutes']} minutes. The queue worker may have stopped.";
        }

        if (Schema::hasTable('failed_jobs')) {
            $recentFailedJobs = DB::table('failed_jobs')
                ->where('failed_at', '>=', now()->subHour())
                ->count();
            $this->line("Failed jobs in the last hour: {$recentFailedJobs}");

            if ($recentFailedJobs > config('services.eaes.queue_health.max_recent_failed_jobs')) {
                $errors[] = 'Recent failed job threshold exceeded.';
            }
        }

        foreach ($errors as $error) {
            $this->error('[fail] '.$error);
        }

        if ($errors !== [] && $this->option('alert')) {
            $notifications->notifyOsaOfSystemProblem('queue', ['Attendance, notifications, or emails may be delayed.', ...$errors]);
        }

        if ($errors !== []) {
            return self::FAILURE;
        }

        $this->info('Queue health check passed.');

        return self::SUCCESS;
    }
}
