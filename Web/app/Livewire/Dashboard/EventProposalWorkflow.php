<?php

namespace App\Livewire\Dashboard;

use App\Exceptions\WorkflowAssignmentResolutionException;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Services\AdminScopeService;
use App\Services\EventNotificationService;
use App\Services\EventPermitService;
use App\Services\ProposalSubmissionOverview;
use DomainException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class EventProposalWorkflow extends Component
{
    #[Locked]
    public string $eventId;

    #[Locked]
    public bool $isParticipatingWorkspace = false;

    #[Locked]
    public ?string $primaryParticipantScopeId = null;

    #[Locked]
    public bool $inlineInvitation = false;

    public ?string $notice = null;

    public ?string $errorNotice = null;

    public string $amendmentReason = '';

    public function mount(
        string $eventId,
        bool $isParticipatingWorkspace = false,
        ?string $primaryParticipantScopeId = null,
        bool $inlineInvitation = false,
    ): void {
        $this->eventId = $eventId;
        $this->isParticipatingWorkspace = $isParticipatingWorkspace;
        $this->primaryParticipantScopeId = $primaryParticipantScopeId;
        $this->inlineInvitation = $inlineInvitation;
    }

    #[On('event-proposal-workflow-updated')]
    public function refreshWorkflow(): void
    {
        // Listener method intentionally empty; Livewire re-renders the action set.
    }

    public function submitProposal(EventPermitService $permits, EventNotificationService $notifications): void
    {
        $this->resetFeedback();

        $event = $this->event();
        $this->authorizeEventAccess($event);

        try {
            $event = $permits->submit($event, auth()->user());
        } catch (WorkflowAssignmentResolutionException $exception) {
            $this->errorNotice = "Not submitted. No eligible {$exception->roleLabel} is assigned for “{$exception->stepTitle}”. Your draft is unchanged. OSA has been alerted. Submit again once a reviewer is assigned.";

            return;
        } catch (DomainException $exception) {
            $this->errorNotice = $exception->getMessage();

            return;
        }

        $notifications->notifyPendingInvitationsForEvent(
            $event->fresh(['organization', 'participationScopes.organization', 'participationScopes.delegatedOrganization'])
        );

        $this->notice = 'Proposal submitted for review.';
        $this->dispatchWorkflowUpdated();
    }

    public function acknowledgeParticipantInvitation(EventNotificationService $notifications): void
    {
        $this->resetFeedback();

        if (! $this->primaryParticipantScopeId) {
            $this->errorNotice = 'No participant invitation is selected.';

            return;
        }

        $event = $this->event();
        $participationScope = EventParticipationScope::findOrFail($this->primaryParticipantScopeId);
        abort_unless($participationScope->event_id === $event->id, 404);

        if (! $notifications->acknowledgeInvitation($participationScope, auth()->user())) {
            abort(403, 'Only the invited participant organization can acknowledge this invitation.');
        }

        $this->notice = 'Participant invitation acknowledged.';
        $this->dispatchWorkflowUpdated();
    }

    public function startVenueAmendment(EventPermitService $permits): void
    {
        $this->resetFeedback();
        $this->validate([
            'amendmentReason' => ['required', 'string', 'max:1000'],
        ], [
            'amendmentReason.required' => 'Enter why the venue must change.',
        ], ['amendmentReason' => 'reason']);

        try {
            $event = $this->event();
            $this->authorizeEventAccess($event);
            $permits->beginVenueAmendment($event, auth()->user(), $this->amendmentReason);
        } catch (DomainException $exception) {
            $this->errorNotice = $exception->getMessage();

            return;
        }

        $this->amendmentReason = '';
        $this->notice = 'Venue change started. Scanning is locked until OSA approves the replacement permit.';
        session()->flash('success', $this->notice);
        $this->dispatchWorkflowUpdated();
        $this->redirectRoute('dashboard.events.checklist', ['event' => $this->eventId]);
    }

    public function render(ProposalSubmissionOverview $overview)
    {
        $event = $this->eventForDisplay();
        $user = auth()->user();
        abort_if($event->isFromClosedSchoolYear() && ! $user->hasRole('Super Admin (OSA)'), 403);
        $needsSubmission = ! $this->isParticipatingWorkspace
            && in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_REVISION_REQUESTED], true)
            && ! $event->workflowRun;

        return view('livewire.dashboard.event-proposal-workflow', [
            'event' => $event,
            'submission' => $needsSubmission ? $overview->for($event, $user) : null,
            'canAmendVenue' => ! $this->isParticipatingWorkspace && $this->canAmendVenue($event) && $overview->isOrganizer($event, $user),
            'primaryParticipantScope' => $this->primaryParticipantScopeId
                ? EventParticipationScope::find($this->primaryParticipantScopeId)
                : null,
            'user' => $user,
        ]);
    }

    private function event(): Event
    {
        return Event::findOrFail($this->eventId);
    }

    private function eventForDisplay(): Event
    {
        return Event::with(['canonicalPpaPacket.attachments', 'organization', 'eventDays', 'venue', 'permitVersions', 'workflowRun.tasks.assignedUser'])->findOrFail($this->eventId);
    }

    /** Mirrors the conditions EventPermitService enforces, so the control only appears when it can work. */
    private function canAmendVenue(Event $event): bool
    {
        $firstDay = $event->eventDays->min('date') ?: $event->start_date;

        return $event->status === Event::STATUS_APPROVED
            && $event->lifecycle_phase === 'scheduled'
            && $firstDay
            && now()->startOfDay()->lessThan($firstDay->copy()->startOfDay());
    }

    private function authorizeEventAccess(Event $event): void
    {
        $scope = app(AdminScopeService::class)->forUser(auth()->user());

        if (! $scope) {
            abort(403, 'Access denied. No active admin assignment found.');
        }

        if ($scope->isSuperAdmin()) {
            if ($event->status === Event::STATUS_DRAFT) {
                abort(403, 'Draft proposals are visible only to their organizers until submitted.');
            }

            return;
        }

        if ($scope->canAccessEvent($event)) {
            return;
        }

        abort(403, $scope->isLsgAdmin()
            ? 'Access denied. LSG Admin restricted to college boundary.'
            : 'Access denied. Restricted to your organization boundary.');
    }

    private function authorizeOrganizerMutation(Event $event): void
    {
        $scope = app(AdminScopeService::class)->forUser(auth()->user());

        abort_unless(
            $scope && ! $scope->isSuperAdmin() && $scope->organizationId === $event->organization_id,
            403,
            'Only the event organizer can update or submit this proposal.'
        );
    }

    private function dispatchWorkflowUpdated(): void
    {
        $this->dispatch('event-proposal-workflow-updated');
        $this->dispatch('notifications-updated');
    }

    private function resetFeedback(): void
    {
        $this->notice = null;
        $this->errorNotice = null;
        $this->resetErrorBag();
    }
}
