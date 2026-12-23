<?php

namespace App\Services;

use App\Jobs\DispatchEmails;
use App\Mail\EventiaNotificationMail;
use App\Models\EmailDelivery;
use App\Models\Event;
use App\Models\User;
use App\Support\EvaluationEligibility;
use Carbon\Carbon;
use Illuminate\Mail\Mailer;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

class EmailDeliveryService
{
    private const MAX_ATTEMPTS = 3;

    public function enabled(): bool
    {
        return (bool) config('services.eaes.email_enabled');
    }

    public function enqueueWorkflow(User $user, string $key, array $payload): void
    {
        if (! $this->enabled() || (Str::isUuid($payload['event_id'] ?? null)
            && Event::find($payload['event_id'])?->isInternal())) {
            return;
        }

        try {
            $body = (string) ($payload['body'] ?? '');
            if (filled($payload['remarks'] ?? null)
                || filled($payload['reason'] ?? null)
                || filled($payload['rejection_reason'] ?? null)
                || preg_match('/\b(?:remarks?|reason)\s*:/i', $body)) {
                $body = 'Open Eventia to view the details of this workflow update.';
            }

            $row = $this->deliveryRow($user->id, EmailDelivery::WORKFLOW, $key, [
                'event_id' => $payload['event_id'] ?? null,
                'event_title' => $payload['event_title'] ?? null,
                'subject' => EventiaNotificationMail::cleanSubject($payload['title'] ?? 'Eventia workflow update'),
                'body' => $body,
                'action_label' => $payload['action_label'] ?? 'Open Eventia',
                'action_url' => $this->actionUrl($payload['action_url'] ?? null),
            ]);

            // An inner transaction gives PostgreSQL a savepoint if the insert fails.
            $inserted = DB::transaction(fn () => EmailDelivery::query()->insertOrIgnore($row));
            if ($inserted) {
                $this->dispatchAfterCommit();
            }
        } catch (Throwable $exception) {
            $this->warn('Eventia workflow email could not be enqueued.', $exception);
        }
    }

    public function enqueueEvaluation(Event $event, Carbon $closesAt, ?Carbon $at = null): int
    {
        if ($event->isInternal() || ! $this->enabled() || $event->status !== Event::STATUS_APPROVED
            || ! $event->evaluation_form_version_id || $closesAt->lte($at ?? now())) {
            return 0;
        }

        try {
            $key = 'evaluation_open:'.$event->id;
            $payload = [
                'event_id' => $event->id,
                'event_title' => $event->title,
                'subject' => 'Your event evaluation is open',
                'body' => 'You can now share your feedback by completing the optional evaluation in Eventia.',
                'action_label' => 'Open evaluation',
                'action_url' => $this->actionUrl(route('portal.evaluation', $event, false)),
                'expires_at' => $closesAt->copy()->setTimezone(config('app.timezone')),
            ];

            return DB::transaction(function () use ($event, $key, $payload): int {
                $inserted = 0;
                EvaluationEligibility::attendees($event)
                    ->whereHas('roles', fn ($roles) => $roles->where('name', 'Student'))
                    ->whereNotIn('id', EvaluationEligibility::submissions($event)->select('student_id'))
                    ->whereNotIn('id', EmailDelivery::query()->where('delivery_key', $key)->select('user_id'))
                    ->select('id')
                    ->chunkById(100, function ($students) use ($key, $payload, &$inserted): void {
                        $inserted += EmailDelivery::query()->insertOrIgnore($students->map(
                            fn (User $student): array => $this->deliveryRow($student->id, EmailDelivery::STUDENT, $key, $payload)
                        )->all());
                    });

                return $inserted;
            });
        } catch (Throwable $exception) {
            $this->warn('Eventia evaluation email could not be enqueued.', $exception);

            return 0;
        }
    }

    public function enqueueOpenEvaluations(EventLifecycleService $lifecycles): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $inserted = 0;
        Event::query()->visibleTo(null)
            ->where('status', Event::STATUS_APPROVED)
            ->where('lifecycle_phase', EventLifecycleService::PHASE_EVALUATION_OPEN)
            ->whereNotNull('evaluation_form_version_id')
            ->with('eventDays.sessions')
            ->chunkById(100, function ($events) use ($lifecycles, &$inserted): void {
                foreach ($events as $event) {
                    $at = now();
                    $closesAt = $lifecycles->evaluationClosesAt($event);
                    if ($closesAt?->gt($at) && $lifecycles->determinePhase($event, $at) === EventLifecycleService::PHASE_EVALUATION_OPEN) {
                        $inserted += $this->enqueueEvaluation($event, $closesAt, $at);
                    }
                }
            });

        return $inserted;
    }

    public function dispatchAfterCommit(): void
    {
        if (! $this->enabled()) {
            return;
        }

        DB::afterCommit(function (): void {
            try {
                DispatchEmails::dispatch();
            } catch (Throwable $exception) {
                $this->warn('Eventia email queue dispatch deferred.', $exception);
            }
        });
    }

    public function dispatchPending(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->recoverStuckClaims();
        $stopAt = hrtime(true) + 45_000_000_000;
        $deferSends = false;
        $redirectMissing = $this->requiresRedirect() && ! $this->validAddress(config('services.eaes.email_redirect_to'));
        if ($redirectMissing) {
            Log::warning('Eventia email deferred because EAES_EMAIL_REDIRECT_TO is missing or invalid.');
        }

        foreach ([EmailDelivery::WORKFLOW, EmailDelivery::STUDENT] as $category) {
            $pending = EmailDelivery::query()
                ->where('status', EmailDelivery::PENDING)
                ->where('category', $category);

            if ($category === EmailDelivery::WORKFLOW) {
                if ($redirectMissing) {
                    continue;
                }

                $pending->where('available_at', '<=', now());
            }

            foreach ($pending->lazyById(100) as $delivery) {
                if (hrtime(true) >= $stopAt) {
                    return;
                }

                $claim = $this->claim($delivery, $deferSends || $redirectMissing);
                if ($claim === false) {
                    $deferSends = true;
                    if ($category === EmailDelivery::WORKFLOW) {
                        break;
                    }
                } elseif ($claim !== null) {
                    [$claimedDelivery, $recipient] = $claim;
                    $this->sendClaim($claimedDelivery, $recipient);
                }
            }
        }
    }

    public function testEmail(string $address): ?string
    {
        if (! $this->enabled()) {
            return 'Email delivery is disabled.';
        }

        $recipient = $this->recipient($address);
        if ($recipient === null) {
            return 'The recipient is blocked by the Eventia email safety rules.';
        }

        try {
            $reserved = $this->withDispatchLock(fn (): bool => $this->reserveAttempt(EmailDelivery::WORKFLOW));
            if (! $reserved) {
                return 'The rolling email quota has been reached.';
            }

            $this->send($recipient, new EventiaNotificationMail(
                'Eventia test email', null, 'This message confirms Eventia can hand email to the configured mailer.',
                'Open Eventia', $this->actionUrl(null), 'an operator requested a test email.'
            ));
        } catch (Throwable) {
            return 'The test email could not be sent. Check the mail configuration and transport.';
        }

        return null;
    }

    /** @return list<string> */
    public function productionConfigurationErrors(): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $errors = [];
        if (config('services.eaes.email_workflow_reserve') >= config('services.eaes.email_daily_cap')) {
            $errors[] = 'EAES_EMAIL_WORKFLOW_RESERVE must be less than EAES_EMAIL_DAILY_CAP.';
        }

        $mailers = [config('mail.default')];
        $checked = [];
        while ($mailers !== []) {
            $name = array_shift($mailers);
            if (isset($checked[$name])) {
                continue;
            }
            $checked[$name] = true;
            $mailer = config("mail.mailers.{$name}", []);

            try {
                if (! empty($mailer['url'])) {
                    $mailer = (new ConfigurationUrlParser)->parseConfiguration($mailer);
                    $mailer['transport'] = $mailer['driver'] ?? null;
                }
            } catch (Throwable) {
                $errors[] = 'The production mail transport URL is invalid.';

                continue;
            }

            $transport = $mailer['transport'] ?? null;
            if ($name === config('mail.default') && in_array($transport, [null, 'log', 'array'], true)) {
                $errors[] = 'Production email requires a real mail transport.';
            }
            if (in_array($transport, ['failover', 'roundrobin'], true)) {
                array_push($mailers, ...($mailer['mailers'] ?? []));
            }
            if ($transport === 'smtp' && (blank($mailer['username'] ?? null) || blank($mailer['password'] ?? null))) {
                $errors[] = 'Production SMTP requires MAIL_USERNAME and MAIL_PASSWORD.';
            }
            if ($transport === 'smtp' && ! $this->validAddress($mailer['from']['address'] ?? config('mail.from.address'))) {
                $errors[] = 'Production SMTP requires a valid MAIL_FROM_ADDRESS.';
            }
        }

        return array_values(array_unique($errors));
    }

    private function deliveryRow(string $userId, string $category, string $key, array $payload): array
    {
        $timestamp = now();

        return $payload + [
            'id' => (string) Str::uuid7(),
            'user_id' => $userId,
            'category' => $category,
            'delivery_key' => $key,
            'available_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }

    /**
     * @return array{EmailDelivery, string}|false|null The claim, send deferral, or a skipped row.
     */
    private function claim(EmailDelivery $candidate, bool $defer): array|false|null
    {
        return $this->withDispatchLock(function () use ($candidate, $defer): array|false|null {
            $delivery = EmailDelivery::query()->with('user')->lockForUpdate()->find($candidate->id);
            if (! $delivery || ! $delivery->user || $delivery->status !== EmailDelivery::PENDING) {
                return null;
            }

            if ($delivery->event?->isInternal()
                || ($delivery->category === EmailDelivery::STUDENT && ! $this->eligibleForEvaluation($delivery))) {
                $delivery->update(['status' => EmailDelivery::EXPIRED, 'claimed_at' => null]);

                return null;
            }

            if ($defer || $delivery->available_at->isFuture()) {
                return null;
            }

            $recipient = $this->recipient($delivery->user->email);
            if ($recipient === null) {
                $delivery->update(['status' => EmailDelivery::FAILED, 'last_error' => 'Recipient blocked by mail safety rules.']);

                return null;
            }

            if ($delivery->category === EmailDelivery::STUDENT && EmailDelivery::query()
                ->where('status', EmailDelivery::PENDING)
                ->where('category', EmailDelivery::WORKFLOW)
                ->where('available_at', '<=', now())
                ->exists()) {
                return false;
            }

            if (! $this->reserveAttempt($delivery->category)) {
                return false;
            }

            $delivery->update([
                'status' => EmailDelivery::SENDING,
                'attempts' => $delivery->attempts + 1,
                'claimed_at' => now(),
            ]);

            return [$delivery, $recipient];
        });
    }

    private function eligibleForEvaluation(EmailDelivery $delivery): bool
    {
        $event = $delivery->event;
        if (! $event || $event->status !== Event::STATUS_APPROVED
            || ! $event->evaluation_form_version_id || ! $delivery->user->hasRole('Student')) {
            return false;
        }

        $lifecycles = app(EventLifecycleService::class);
        $at = now();

        return $lifecycles->evaluationClosesAt($event)?->gt($at)
            && $lifecycles->determinePhase($event, $at) === EventLifecycleService::PHASE_EVALUATION_OPEN
            && EvaluationEligibility::attendees($event)->whereKey($delivery->user_id)->exists()
            && ! EvaluationEligibility::submissions($event)->where('student_id', $delivery->user_id)->exists();
    }

    private function withDispatchLock(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback): mixed {
            // The first statement takes a row write lock on PostgreSQL and a writer lock on SQLite.
            DB::table('email_dispatch_lock')->where('id', 1)->update(['id' => 1]);

            return $callback();
        }, 3);
    }

    private function reserveAttempt(string $category): bool
    {
        $cap = (int) config('services.eaes.email_daily_cap');
        $reserve = max(0, (int) config('services.eaes.email_workflow_reserve'));
        $timestamp = now('UTC');
        $attempts = DB::table('email_delivery_attempts')->where('attempted_at', '>', $timestamp->copy()->subHours(24));

        if ($attempts->count() >= $cap
            || ($category === EmailDelivery::STUDENT && $attempts->where('category', $category)->count() >= $cap - $reserve)) {
            return false;
        }

        DB::table('email_delivery_attempts')->insert(['category' => $category, 'attempted_at' => $timestamp]);

        return true;
    }

    private function recoverStuckClaims(): void
    {
        $this->withDispatchLock(function (): void {
            $timestamp = now();
            $stale = EmailDelivery::query()->where('status', EmailDelivery::SENDING)
                ->where('claimed_at', '<', $timestamp->copy()->subMinutes(15));

            (clone $stale)->where('attempts', '>=', self::MAX_ATTEMPTS)->update([
                'status' => EmailDelivery::FAILED,
                'claimed_at' => null,
                'last_error' => 'Mail claim timed out.',
            ]);
            $stale->where('attempts', '<', self::MAX_ATTEMPTS)->update([
                'status' => EmailDelivery::PENDING,
                'claimed_at' => null,
                'available_at' => $timestamp,
                'last_error' => 'Mail claim timed out.',
            ]);

            DB::table('email_delivery_attempts')->where('attempted_at', '<=', now('UTC')->subHours(24))->delete();
        });
    }

    private function sendClaim(EmailDelivery $delivery, string $recipient): void
    {
        $claim = EmailDelivery::query()->whereKey($delivery->id)
            ->where('status', EmailDelivery::SENDING)
            ->where('attempts', $delivery->attempts);

        try {
            $body = $delivery->body;
            if ($delivery->category === EmailDelivery::STUDENT && $delivery->expires_at) {
                $body .= ' Closes '.$delivery->expires_at->format('M j, Y g:i A \U\T\CP').'.';
            }

            $this->send($recipient, new EventiaNotificationMail(
                $delivery->subject,
                $delivery->event_title,
                $body,
                $delivery->action_label,
                $delivery->action_url,
                $delivery->category === EmailDelivery::STUDENT
                    ? 'you attended this event and can submit an evaluation.'
                    : 'you are a recipient of this workflow notification in Eventia.',
            ));
        } catch (Throwable $exception) {
            $code = $exception->getCode();
            $permanent = $exception instanceof UnexpectedResponseException && $code >= 500 && $code < 600;
            $claim->update([
                'status' => $permanent || $delivery->attempts >= self::MAX_ATTEMPTS ? EmailDelivery::FAILED : EmailDelivery::PENDING,
                'available_at' => now()->addMinutes($delivery->attempts === 1 ? 1 : 5),
                'claimed_at' => null,
                'last_error' => $exception::class,
            ]);

            return;
        }

        $claim->update(['status' => EmailDelivery::SENT, 'sent_at' => now(), 'claimed_at' => null, 'last_error' => null]);
    }

    private function send(string $recipient, EventiaNotificationMail $mail): void
    {
        $mailer = Mail::mailer();
        if ($mailer instanceof Mailer) {
            // Override any global recipient on this copy without changing other mail.
            $mailer = clone $mailer;
            $mailer->alwaysTo($recipient);
        }

        $mailer->to($recipient)->send($mail);
    }

    private function recipient(string $address): ?string
    {
        if (config('app.env') === 'production') {
            return $this->validAddress($address) && str_ends_with(strtolower($address), '@usm.edu.ph') ? $address : null;
        }

        $address = $this->requiresRedirect() ? config('services.eaes.email_redirect_to') : $address;

        return $this->validAddress($address) ? $address : null;
    }

    private function validAddress(?string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function requiresRedirect(): bool
    {
        $config = config('mail.mailers.'.config('mail.default'), []);

        return config('app.env') !== 'production'
            && (config('mail.driver') || ! empty($config['url']) || ! in_array($config['transport'] ?? null, ['log', 'array'], true));
    }

    private function actionUrl(?string $url): string
    {
        $base = rtrim(config('app.url'), '/');
        $parts = $url ? parse_url($url) : false;
        if (! $parts || ! str_starts_with($parts['path'] ?? '', '/')) {
            return $base.'/';
        }

        // An absolute route may have been generated from the incoming request host.
        $path = $parts['path'];
        $basePath = rtrim(parse_url($base, PHP_URL_PATH) ?? '', '/');
        if (isset($parts['host']) && $basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath.'/'))) {
            $path = substr($path, strlen($basePath));
        }

        $target = $base.'/'.ltrim($path, '/')
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');

        return filter_var($target, FILTER_VALIDATE_URL) ? $target : $base.'/';
    }

    private function warn(string $message, Throwable $exception): void
    {
        rescue(fn () => Log::warning($message, ['exception_class' => $exception::class]), report: false);
    }
}
