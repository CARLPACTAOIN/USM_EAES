<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\AttendanceCorrectionService;
use App\Services\DashboardEventWorkspaceService;
use App\Services\EventAccessGuard;
use App\Services\EventCancellationService;
use App\Services\EventPermitService;
use App\Services\OrganizerChecklistService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class EventWorkspaceController extends Controller
{
    public function __invoke(
        Request $request,
        Event $event,
        EventAccessGuard $access,
        DashboardEventWorkspaceService $workspace,
        OrganizerChecklistService $checklists,
        EventPermitService $permits,
        EventCancellationService $cancellations,
        AttendanceCorrectionService $corrections,
    ): View {
        $user = $request->user();
        abort_unless($access->canOpenWorkspace($event, $user), 403);

        $isOsa = $user->hasRole('Super Admin (OSA)');
        $readOnly = ! $isOsa && $event->isFromClosedSchoolYear();
        $canViewParent = $readOnly || $access->canViewParentEvent($event, $user);
        $organized = $canViewParent ? $workspace->eventForWorkspacePage($user, 'organized', $event->id) : null;
        if ($readOnly) {
            $organized = $event->loadMissing(['organization', 'canonicalPpaPacket', 'venue', 'eventDays', 'evaluationFormVersion', 'parentEvent']);
        }
        $participating = $organized ? null : $workspace->eventForWorkspacePage($user, 'participating', $event->id);
        abort_unless($canViewParent || $participating, 403);

        $event = $organized ?? $participating ?? $event;
        $actions = match (true) {
            $readOnly => ['canViewResults' => true],
            $organized !== null || $participating !== null => $workspace->actionsFor($event, $user, $participating !== null),
            default => [],
        };
        $canCorrectAttendance = ! $readOnly && $corrections->scopesFor($event, $user)->isNotEmpty();
        if ($event->isInternal()) {
            return view('dashboard.events.internal', compact('event', 'actions', 'canCorrectAttendance'));
        }

        $checklist = $readOnly || $participating ? [] : $checklists->viewData($event, $user);

        $participantScope = $actions['participantPpaScope'] ?? null;
        $participantPpaUrl = $participantScope
            ? route('dashboard.events.participant-scopes.edit', [$event, $participantScope])
            : null;
        $participantPpaLabel = $participantScope?->acceptsParticipantPpaChanges()
            ? ($participantScope->ppa_status === 'revision_requested' ? 'Revise PPA' : 'Submit PPA')
            : 'View Participant PPA';

        [$primaryLabel, $primaryUrl] = match (true) {
            $actions['canEditProposal'] ?? false => [
                $event->status === 'revision_requested' ? 'Revise' : 'Continue draft',
                $checklist['packetEditUrl'],
            ],
            $actions['canAcknowledge'] ?? false => ['Acknowledge invitation', '#invitation'],
            $participantScope?->acceptsParticipantPpaChanges() ?? false => [$participantPpaLabel, $participantPpaUrl],
            $actions['needsRulesAttention'] ?? false => ['Set up attendance rules', '#attendance'],
            $isOsa && $organized && $event->status === 'submitted' => ['Review', route('dashboard.events.checklist', $event)],
            $actions['canViewResults'] ?? false => ['View results', route('dashboard.events.analytics', $event)],
            default => [null, null],
        };

        return view('dashboard.events.show', [
            'event' => $event,
            'summary' => $workspace->eventSummary($event),
            'actions' => $actions,
            'organized' => $organized !== null,
            'participating' => $participating !== null,
            'isOsa' => $isOsa,
            'readOnly' => $readOnly,
            'canCorrectAttendance' => $canCorrectAttendance,
            'canAmendVenue' => ! $readOnly && $organized !== null && $permits->canStartVenueAmendment($event, $user),
            'canCancel' => ! $readOnly && $organized !== null && $cancellations->canCancel($event, $user),
            'primaryLabel' => $primaryLabel,
            'primaryUrl' => $primaryUrl,
            'participantPpaUrl' => $participantPpaUrl,
            'participantPpaLabel' => $participantPpaLabel,
            'nextExpectedAction' => $checklist['nextExpectedAction'] ?? null,
            'packetEditUrl' => $checklist['packetEditUrl'] ?? null,
            'hasParticipantPermitHistory' => $participantScope?->permitVersions()->exists() ?? false,
        ]);
    }
}
