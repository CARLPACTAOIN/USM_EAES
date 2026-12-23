<?php

use App\Models\Event;
use App\Services\EmailDeliveryService;
use App\Services\EventLifecycleService;
use App\Services\EventNotificationService;
use App\Services\ProposalWorkflowTaskService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schedule;
use Predis\Client;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('eaes:update-event-lifecycles', function (EventLifecycleService $lifecycles) {
    $updated = 0;

    Event::query()
        ->with('eventDays')
        ->whereIn('status', ['approved', 'completed'])
        ->chunkById(100, function ($events) use ($lifecycles, &$updated): void {
            foreach ($events as $event) {
                if ($lifecycles->update($event)) {
                    $updated++;
                }
            }
        });

    $this->info("Updated {$updated} event lifecycle record(s).");
})->purpose('Update approved event lifecycle phases from schedule, evaluation, sync, and processing state');

Artisan::command('eaes:send-participant-scope-reminders', function (EventNotificationService $notifications) {
    $sent = $notifications->sendParticipantScopeReminders();

    $this->info("Sent {$sent} participant invitation reminder notification(s).");
})->purpose('Send in-app reminders for participant invitations and PPAs that still need action');

Artisan::command('eaes:dispatch-emails', function (EmailDeliveryService $emails, EventLifecycleService $lifecycles) {
    $inserted = $emails->enqueueOpenEvaluations($lifecycles);
    $emails->dispatchAfterCommit();

    $this->info("Enqueued {$inserted} evaluation email(s).");
})->purpose('Find newly eligible evaluation recipients and queue pending email dispatch');

Artisan::command('eaes:test-email {address}', function (EmailDeliveryService $emails) {
    $error = $emails->testEmail($this->argument('address'));
    if ($error !== null) {
        $this->error($error);

        return 1;
    }

    $this->info('Test email sent through the configured mailer.');

    return 0;
})->purpose('Send one Eventia test email through the configured recipient safety rules');

Artisan::command('eaes:deployment-check {--profile= : demo or production}', function (EmailDeliveryService $emails) {
    $profile = $this->option('profile') ?: (config('app.env') === 'production' ? 'production' : 'demo');
    $profile = in_array($profile, ['demo', 'production'], true) ? $profile : 'demo';
    $errors = [];
    $warnings = [];
    $isProduction = $profile === 'production';
    $appUrl = (string) config('app.url');
    $queueConnection = (string) config('queue.default');
    $cacheStore = (string) config('cache.default');
    $redisClient = (string) config('database.redis.client');
    $sanctumDomains = array_filter(config('sanctum.stateful', []));

    if (config('app.debug')) {
        $errors[] = 'APP_DEBUG must be false for demo/production readiness.';
    }

    if (! str_starts_with($appUrl, 'https://')) {
        $errors[] = 'APP_URL must use https:// for encrypted transport.';
    }

    if (! config('session.secure')) {
        $errors[] = 'SESSION_SECURE_COOKIE must be true.';
    }

    if (! config('session.encrypt')) {
        $errors[] = 'SESSION_ENCRYPT must be true.';
    }

    if (config('services.eaes.dev_login_enabled')) {
        if (config('app.env') !== 'local') {
            $errors[] = 'EAES_ENABLE_DEV_LOGIN must be false outside local environments.';
        } else {
            $warnings[] = 'Developer login is enabled; use only for local walkthroughs.';
        }
    }

    if (config('services.google.mobile_client_ids', []) === []) {
        $message = 'GOOGLE_MOBILE_CLIENT_IDS must list the scanner app client IDs; app sign-in is refused without it.';
        $isProduction ? $errors[] = $message : $warnings[] = $message;
    }

    if ($isProduction && $queueConnection !== 'redis') {
        $errors[] = 'Production queue connection must be redis.';
    }

    if (! $isProduction && ! in_array($queueConnection, ['database', 'redis'], true)) {
        $errors[] = 'Demo queue connection must be database or redis.';
    }

    if ($isProduction && $cacheStore !== 'redis') {
        $errors[] = 'Production cache store must be redis.';
    }

    if (! $isProduction && ! in_array($cacheStore, ['database', 'redis', 'file', 'array'], true)) {
        $errors[] = 'Demo cache store must be database, redis, file, or array.';
    }

    if ($queueConnection === 'redis' || $cacheStore === 'redis') {
        $redisClientReady = match ($redisClient) {
            'predis' => class_exists(Client::class),
            'phpredis' => extension_loaded('redis'),
            default => false,
        };

        if (! $redisClientReady) {
            $errors[] = "Redis is configured but REDIS_CLIENT={$redisClient} is not available to PHP.";
        } else {
            try {
                Redis::connection()->ping();
            } catch (Throwable) {
                $errors[] = 'Redis connectivity check failed.';
            }
        }
    }

    $retryAfter = (int) config("queue.connections.{$queueConnection}.retry_after", 0);
    if (in_array($queueConnection, ['database', 'redis'], true) && $retryAfter <= 180) {
        $errors[] = 'Queue retry_after must exceed the longest Eventia job timeout of 180 seconds.';
    }

    if ($isProduction && ! config('services.eaes.queue_worker_managed')) {
        $errors[] = 'EAES_QUEUE_WORKER_MANAGED must be true when production workers are supervised.';
    }

    if ($isProduction && ! config('services.eaes.scheduler_managed')) {
        $errors[] = 'EAES_SCHEDULER_MANAGED must be true when the production scheduler is supervised.';
    }

    if ($isProduction && ! config('services.eaes.backup.enabled')) {
        $warnings[] = 'EAES_BACKUP_ENABLED is false, so no automatic backups are made.';
    }

    if ($isProduction) {
        $errors = array_merge($errors, $emails->productionConfigurationErrors());
    }

    if (empty($sanctumDomains)) {
        $errors[] = 'SANCTUM_STATEFUL_DOMAINS must include the deployed web origin.';
    }

    $localSanctumDomain = collect($sanctumDomains)->contains(function (string $domain): bool {
        return str_contains($domain, 'localhost') || str_contains($domain, '127.0.0.1');
    });

    if ($isProduction && $localSanctumDomain) {
        $errors[] = 'Production Sanctum domains must not include localhost or 127.0.0.1.';
    }

    $storageLinkReady = is_link(public_path('storage')) || is_dir(public_path('storage'));
    if (! $storageLinkReady) {
        $message = 'Run php artisan storage:link before serving uploaded proposal files.';
        $isProduction ? $errors[] = $message : $warnings[] = $message;
    }

    $warnings[] = 'Use the Eventia Supervisor configuration for attendance, default, and scheduler processes.';

    foreach ($warnings as $warning) {
        $this->warn('[warn] '.$warning);
    }

    foreach ($errors as $error) {
        $this->error('[fail] '.$error);
    }

    if (! empty($errors)) {
        $this->error("Deployment check failed for {$profile} profile.");

        return 1;
    }

    $this->info("Deployment check passed for {$profile} profile.");

    return 0;
})->purpose('Validate Eventia demo/production deployment readiness');

Schedule::command('eaes:update-event-lifecycles')->everyFifteenMinutes();
Schedule::call(fn () => app(ProposalWorkflowTaskService::class)->pauseIneligibleCustodianTasks())->everyFifteenMinutes()->name('pause-ineligible-venue-custodians')->withoutOverlapping();
Schedule::command('eaes:send-participant-scope-reminders')->dailyAt('08:00');
Schedule::command('eaes:dispatch-queue-outbox')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('eaes:requeue-stalled-scans')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('eaes:queue-health --alert')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('eaes:backup')->dailyAt('02:00')->when(fn (): bool => config('services.eaes.backup.enabled'))->withoutOverlapping()->onOneServer();
Schedule::command('eaes:prune-unlinked-scans')->dailyAt('03:00')->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
Schedule::command('eaes:dispatch-emails')->everyMinute()->withoutOverlapping()->onOneServer();
