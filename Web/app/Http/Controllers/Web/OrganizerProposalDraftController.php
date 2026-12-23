<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOrganizerProposalDraftRequest;
use App\Models\Event;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use App\Models\Venue;
use App\Services\EventProposalSubmissionGuard;
use App\Services\EventSessionScheduleService;
use App\Services\OrganizerProposalDraftService;
use App\Services\ProposalSubmissionOverview;
use App\Services\VenueAvailabilityService;
use App\Support\EventDateWarnings;
use App\Support\EventEvaluationForm;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrganizerProposalDraftController extends Controller
{
    public function __construct(
        private readonly OrganizerProposalDraftService $drafts,
        private readonly EventProposalSubmissionGuard $guard,
        private readonly EventSessionScheduleService $schedules,
        private readonly VenueAvailabilityService $venueAvailability,
        private readonly ProposalSubmissionOverview $submissions,
    ) {}

    public function start(Request $request): RedirectResponse
    {
        $event = $this->drafts->start($request->user());

        return redirect()->route('dashboard.proposal-drafts.edit', $event);
    }

    public function copyCancelled(Request $request, Event $event): RedirectResponse
    {
        try {
            $draft = $this->drafts->startFromCancelled($event, $request->user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('dashboard.proposal-drafts.edit', $draft)
            ->with('success', 'New draft created. Set the new dates and venue, and attach the files again.');
    }

    public function edit(Request $request, Event $event): View
    {
        $eventData = $this->drafts->view($event, $request->user());
        $readiness = $this->readiness($eventData, $request->user());
        $venues = Venue::selectable()->with('building')->orderBy('name')->get();
        $isRevision = $eventData->status === Event::STATUS_REVISION_REQUESTED;
        $run = $isRevision ? $eventData->workflowRun : null;
        $revisionCycle = $run?->revisionCycles()
            ->where('status', ProposalRevisionCycle::STATUS_OPEN)
            ->with('items')
            ->first();
        $returnedTasks = $run?->tasks()
            ->where('status', ProposalWorkflowTask::STATUS_REVISION_REQUESTED)
            ->with(['decidedBy', 'assignedUser'])
            ->orderBy('display_order')
            ->get() ?? collect();

        return view('dashboard.events.proposal-draft-editor', [
            'event' => $eventData,
            'packet' => $eventData->canonicalPpaPacket,
            'readiness' => $readiness,
            'venues' => $venues,
            'venueOverlaps' => $this->venueAvailability->overlapsFor($eventData),
            'eventDays' => $this->schedules->proposalDays($eventData),
            'evaluationQuestions' => EventEvaluationForm::editableQuestions($eventData),
            'isRevision' => $isRevision,
            'revisionCycle' => $revisionCycle,
            'returnedTasks' => $returnedTasks,
            'canDeleteDraft' => $this->drafts->canDelete($eventData, $request->user()),
        ]);
    }

    public function destroy(Request $request, Event $event): RedirectResponse
    {
        $this->drafts->delete($event, $request->user());

        return redirect()->route('dashboard.events')->with('success', 'Proposal draft deleted.');
    }

    public function save(UpdateOrganizerProposalDraftRequest $request, Event $event): JsonResponse|RedirectResponse
    {
        try {
            $savedEvent = $this->drafts->save($event, $request->user(), $request->validated());
        } catch (DomainException $exception) {
            // The proposal is no longer editable (e.g. submitted and its form locked).
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $exception->getMessage()], 409);
            }

            return redirect()->route('dashboard.proposal-drafts.edit', $event)
                ->with('error', $exception->getMessage());
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Draft saved.',
                'event' => [
                    'id' => $savedEvent->id,
                    'title' => $savedEvent->title,
                    'proposal_category' => $savedEvent->proposal_category,
                    'start_date' => $savedEvent->start_date?->toDateString(),
                    'end_date' => $savedEvent->end_date?->toDateString(),
                    'event_days' => $this->schedules->proposalDays($savedEvent),
                    'location_type' => $savedEvent->location_type,
                    'location_details' => $savedEvent->location_details,
                    'venue_id' => $savedEvent->venue_id,
                    'proposal_document_original_name' => $savedEvent->proposal_document_original_name,
                    'venue_confirmation_document_original_name' => $savedEvent->venue_confirmation_document_original_name,
                ],
                'packet' => $savedEvent->canonicalPpaPacket,
                'readiness' => $this->readiness($savedEvent, $request->user()),
                'venue_overlaps' => $this->venueAvailability->overlapsFor($savedEvent),
            ]);
        }

        return redirect()->route('dashboard.proposal-drafts.edit', $event)
            ->with('success', 'Draft saved.');
    }

    /** Form completeness, plus the reviewers OSA has not assigned yet once the form itself is complete. */
    private function readiness(Event $event, User $user): array
    {
        $readiness = $this->guard->readiness($event);
        $checkRoute = $readiness['missing_count'] === 0 && $event->status === Event::STATUS_DRAFT;

        return $readiness + ['route_problems' => $checkRoute ? $this->submissions->reviewRoute($event, $user)['problems'] : [], 'date_warnings' => EventDateWarnings::for($event)];
    }
}
