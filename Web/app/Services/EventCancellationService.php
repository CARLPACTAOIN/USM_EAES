<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\ProposalWorkflowRun;
use App\Models\ScannerSession;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Cancelling stops a submitted or approved event for good: its review, permit, venue listing, and scanning
 * all end, while the records stay. A postponed event is cancelled and copied into a new draft.
 */
class EventCancellationService
{
    private const CANCELLABLE = [
        Event::STATUS_SUBMITTED, Event::STATUS_UNDER_REVIEW, Event::STATUS_REVISION_REQUESTED, Event::STATUS_APPROVED,
    ];

    public function __construct(
        private readonly AdminScopeService $adminScopes,
        private readonly EventLifecycleService $lifecycles,
        private readonly ScannerSessionService $scannerSessions,
        private readonly ParticipantPermitService $participantPermits,
        private readonly EventNotificationService $notifications,
    ) {}

    public function canCancel(Event $event, User $actor): bool
    {
        return $this->refusal($event, $actor) === null;
    }

    public function cancel(Event $event, User $actor, string $reason): Event
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new DomainException('Enter why the event is cancelled.');
        }

        return DB::transaction(function () use ($event, $actor, $reason): Event {
            // Scanner activation can hold an assignment lock while inserting a session that references the event.
            $event = Event::query()
                ->lock(DB::getDriverName() === 'pgsql' ? 'for no key update' : true)
                ->findOrFail($event->id);

            if ($refusal = $this->refusal($event, $actor)) {
                throw new DomainException($refusal);
            }

            $previousStatus = $event->status;
            $now = now();

            ProposalWorkflowRun::query()->where('event_id', $event->id)
                ->whereNotIn('status', ProposalWorkflowRun::CLOSED_STATUSES)
                ->update(['status' => ProposalWorkflowRun::STATUS_CANCELLED, 'cancelled_at' => $now, 'updated_at' => $now]);
            $event->permitVersions()->whereNull('superseded_at')->update(['superseded_at' => $now]);
            $this->participantPermits->supersedeForEvent($event);

            $event->scannerSessions()->where('status', ScannerSession::STATUS_ACTIVE)->get()
                ->each(fn (ScannerSession $session) => $this->scannerSessions->closeRoutine($session, $actor, 'Event cancelled.'));

            $event->forceFill([
                'status' => Event::STATUS_CANCELLED,
                'cancelled_at' => $now,
                'cancelled_by' => $actor->id,
                'cancellation_reason' => $reason,
                'pending_venue_amendment_reason' => null,
                'evaluation_open' => false,
            ])->save();

            AuditLog::create([
                'target_id' => $event->id,
                'admin_id' => $actor->id,
                'action' => 'event-cancelled',
                'details' => ['event_id' => $event->id, 'previous_status' => $previousStatus, 'permit_version' => $event->permit_version, 'reason' => $reason],
            ]);
            $this->notifications->notifyEventCancelled($event, $actor);

            return $event->fresh();
        });
    }

    private function refusal(Event $event, User $actor): ?string
    {
        $scope = $this->adminScopes->forUser($actor);
        $isOrganizer = $scope && ! $scope->isSuperAdmin() && $actor->can('create-proposals')
            && $scope->organizationId === $event->organization_id && $scope->matchesEventSchoolYear($event);

        if (! $isOrganizer && ! $actor->hasEffectiveOsaAuthority()) {
            return 'Only the event organizer or OSA can cancel this event.';
        }

        if ($event->isInternal() || ! in_array($event->status, self::CANCELLABLE, true)) {
            return 'Only a submitted or approved event can be cancelled.';
        }

        [, $end] = $this->lifecycles->eventBounds($event);
        if ($event->status === Event::STATUS_APPROVED && $end && now()->gte($end)) {
            return 'This event has already ended and can no longer be cancelled.';
        }

        return null;
    }
}
