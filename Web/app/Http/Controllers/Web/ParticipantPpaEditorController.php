<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\ParticipantPpaReadinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveParticipantPacketDraftRequest;
use App\Http\Requests\SubmitParticipantPacketRequest;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalWorkflowTask;
use App\Services\AdminScopeService;
use App\Services\EventNotificationService;
use App\Services\EventProposalSubmissionGuard;
use App\Services\EventSessionScheduleService;
use App\Services\ParticipantPpaPacketService;
use App\Services\ParticipationScopeService;
use App\Services\ProposalWorkflowService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ParticipantPpaEditorController extends Controller
{
    public function __construct(
        private readonly ParticipationScopeService $scopes,
        private readonly ParticipantPpaPacketService $packets,
        private readonly EventProposalSubmissionGuard $guard,
        private readonly EventSessionScheduleService $schedules,
        private readonly ProposalWorkflowService $workflows,
    ) {}

    public function edit(Request $request, Event $event, EventParticipationScope $participationScope, AdminScopeService $adminScopes, EventNotificationService $notifications): View
    {
        $scope = $participationScope;
        abort_unless($scope->event_id === $event->id && $scope->isParticipant(), 404);
        $event->loadMissing('organization');
        $scope->setRelation('event', $event);

        $actor = $request->user();
        $isParticipantAdmin = $this->scopes->canManageScope($actor, $scope, forParticipantPpa: true);
        $authority = $adminScopes->forUser($actor);
        abort_unless($event->status !== Event::STATUS_DRAFT && ($isParticipantAdmin
            || $authority?->isSuperAdmin()
            || ($event->organization_id && $authority?->organizationId === $event->organization_id && $authority->canAccessEvent($event))), 403);

        $event->loadMissing(['venue', 'currentPermitVersion', 'canonicalPpaPacket.venue']);
        $packet = $this->packets->editorPacket($scope, $isParticipantAdmin ? $actor : null);
        $editable = $isParticipantAdmin && $scope->acceptsParticipantPpaChanges();
        $isRevision = $scope->ppa_status === EventParticipationScope::PPA_REVISION_REQUESTED;
        $run = $editable && $isRevision ? $scope->workflowRun : null;
        $revisionCycle = $run?->revisionCycles()
            ->where('status', ProposalRevisionCycle::STATUS_OPEN)
            ->with('items')
            ->first();

        return view('dashboard.events.participant-ppa-editor', [
            'event' => $event,
            'scope' => $scope,
            'packet' => $packet,
            'editable' => $editable,
            'submitLabel' => $editable && $this->workflows->submissionNeedsPresident($event, $actor, $scope) ? 'Submit to President' : 'Submit Participant PPA',
            'isRevision' => $isRevision,
            'revisionCycle' => $revisionCycle,
            'needsLegacyConfirmation' => ! $revisionCycle && ($run?->tasks()->where('status', ProposalWorkflowTask::STATUS_REVISION_REQUESTED)->exists() ?? false),
            'canAcknowledge' => $isParticipantAdmin && ! $scope->invitation_acknowledged_at && $notifications->canAcknowledgeInvitation($actor, $scope),
            'canDownloadEvidence' => $isParticipantAdmin || $this->scopes->canManageScope($actor, $scope),
            'eventDays' => $this->schedules->proposalDays($event),
            'readiness' => $this->guard->participantReadiness($packet),
        ]);
    }

    public function save(SaveParticipantPacketDraftRequest $request, Event $event, EventParticipationScope $participationScope): RedirectResponse
    {
        $redirect = redirect()->route('dashboard.events.participant-scopes.edit', [$event, $participationScope]);

        try {
            $this->packets->saveDraft(
                $participationScope,
                $request->user(),
                $request->validated(),
                $request->file('supporting_document') ?? $request->file('ppa_softcopy'),
            );
        } catch (DomainException $exception) {
            return $redirect->withErrors(['submission' => $exception->getMessage()]);
        }

        return $redirect->with('success', 'Participant PPA draft saved.');
    }

    public function submit(SubmitParticipantPacketRequest $request, Event $event, EventParticipationScope $participationScope): RedirectResponse
    {
        $redirect = redirect(route('dashboard.events.participant-scopes.edit', [$event, $participationScope]).'#participant-submit');
        $data = $request->validated();
        $existing = $participationScope->canonicalPpaPacket;

        // Older callers can submit an existing packet or upload a softcopy without posting the editor fields.
        $data += [
            'proponent_name' => $existing ? $existing->proponent_name : $request->user()->name,
            'proponent_position' => $existing ? $existing->proponent_position : 'Organization Officer',
            'proponent_email' => $existing ? $existing->proponent_email : $request->user()->email,
            'delegate_count' => $existing ? $existing->delegate_count : 1,
            'source_of_fund' => $existing ? $existing->source_of_fund : 'Organization Funds',
            'budget_cost' => $existing ? $existing->budget_cost : 0,
        ];

        try {
            $this->packets->submitPacket(
                $participationScope,
                $request->user(),
                $data,
                $request->file('supporting_document') ?? $request->file('ppa_softcopy'),
            );
        } catch (ParticipantPpaReadinessException $exception) {
            return $redirect->withErrors($exception->errors)->withInput($request->only('revision_responses', 'returned_tasks_addressed'));
        } catch (DomainException $exception) {
            return $redirect->withErrors(['submission' => $exception->getMessage()])->withInput($request->only('revision_responses', 'returned_tasks_addressed'));
        }

        return redirect()->route('dashboard.events.participant-scopes.edit', [$event, $participationScope])
            ->with('success', 'Participant PPA submitted for review.');
    }
}
