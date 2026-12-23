<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\EventProposalWorkflow;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventScannerAssignment;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\ScannerSession;
use App\Models\User;
use App\Services\EventCancellationService;
use App\Services\EventLifecycleService;
use App\Services\EventNotificationService;
use App\Services\EventPermitService;
use App\Services\ProposalWorkflowTaskService;
use DomainException;
use Livewire\Livewire;
use Tests\Support\ParticipantWorkflowTestCase;

class EventCancellationTest extends ParticipantWorkflowTestCase
{
    public function test_cancelling_an_approved_event_ends_its_permit_scanning_and_review_and_tells_everyone(): void
    {
        $fixture = $this->createParticipantContext();
        ['event' => $event, 'scope' => $scope, 'president' => $president] = $fixture;
        $organizer = $this->prepareParent($fixture);
        $permit = $this->approveParent($event, $organizer);
        $this->approveParticipant($fixture);
        $scanner = User::factory()->create();
        $assignment = EventScannerAssignment::create([
            'event_id' => $event->id, 'scanner_user_id' => $scanner->id, 'assigned_by_user_id' => $organizer->id,
            'event_participation_scope_id' => $event->organizerParticipationScope()->value('id'), 'status' => EventScannerAssignment::STATUS_ACTIVE,
        ]);
        $session = ScannerSession::create([
            'event_id' => $event->id, 'scanner_user_id' => $scanner->id, 'issued_by' => $organizer->id, 'assignment_id' => $assignment->id,
            'token_id' => '1', 'issued_at' => now(), 'status' => ScannerSession::STATUS_ACTIVE, 'expires_at' => now()->addDays(9), 'activated_at' => now(),
        ]);

        Livewire::actingAs($organizer)->test(EventProposalWorkflow::class, ['eventId' => $event->id])
            ->call('cancelEvent')->assertHasErrors('cancellationReason')
            ->set('cancellationReason', 'Typhoon signal number 3.')
            ->call('cancelEvent')->assertHasNoErrors()->assertRedirect(route('dashboard.events.show', $event));

        $event->refresh();
        $this->assertSame(Event::STATUS_CANCELLED, $event->status);
        $this->assertSame($organizer->id, $event->cancelled_by);
        $this->assertNotNull($permit->fresh()->superseded_at);
        $this->assertNull($scope->currentPermitVersion()->first());
        $this->assertSame(ScannerSession::STATUS_REVOKED, $session->fresh()->status);
        $this->assertSame(['cancelled'], ProposalWorkflowRun::where('event_id', $event->id)->distinct()->pluck('status')->all());
        $this->assertSame('Typhoon signal number 3.', AuditLog::where('action', 'event-cancelled')->sole()->details['reason']);

        foreach ([$this->osa, $president, $scanner] as $recipient) {
            $notice = $recipient->fresh()->notifications()->where('data->kind', 'event_cancelled')->sole();
            $this->assertStringContainsString('Typhoon signal number 3.', $notice->data['body']);
        }
        $this->assertSame(0, $organizer->fresh()->notifications()->where('data->kind', 'event_cancelled')->count());

        $this->travelTo($event->start_date->copy()->addMonth());
        app(EventLifecycleService::class)->update($event->fresh());
        $this->assertSame(Event::STATUS_CANCELLED, $event->fresh()->status);
        $this->actingAs($organizer)->get(route('dashboard.events.show', $event))->assertOk()
            ->assertSee('This event was cancelled')->assertSee('Typhoon signal number 3.')->assertSee('Copy to a new draft');
    }

    public function test_cancelling_during_review_clears_open_tasks_and_invitations(): void
    {
        $fixture = $this->createParticipantContext();
        $organizer = $this->prepareParent($fixture);
        $event = app(EventPermitService::class)->submit($fixture['event']->fresh(), $organizer);
        $task = $event->workflowRun->tasks()->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->firstOrFail();
        $tasks = app(ProposalWorkflowTaskService::class);
        $this->assertTrue($tasks->availableTasksFor($task->assignedUser)->contains('id', $task->id));

        app(EventCancellationService::class)->cancel($event, $this->osa, 'Campus closed.');

        $this->assertFalse($tasks->availableTasksFor($task->assignedUser->fresh())->contains('id', $task->id));
        $this->assertCount(0, app(EventNotificationService::class)->needsActionItemsForUser($fixture['president']));
        $this->assertFalse($fixture['scope']->fresh()->acceptsParticipantPpaChanges());
        $this->actingAs($task->assignedUser)->get(route('dashboard.workflow-tasks.index'))->assertOk();
        $this->actingAs($this->osa)->get(route('dashboard.events.checklist', $event))->assertOk()->assertSee('This event was cancelled');
    }

    public function test_only_the_organizer_or_osa_can_cancel_and_only_before_the_event_ends(): void
    {
        $fixture = $this->createParticipantContext();
        $organizer = $this->prepareParent($fixture);
        $event = $fixture['event'];
        $service = app(EventCancellationService::class);
        $this->assertFalse($service->canCancel($event->fresh(), $organizer), 'A draft is deleted, not cancelled.');
        $this->approveParent($event, $organizer);

        $this->assertFalse($service->canCancel($event->fresh(), $fixture['president']));
        $this->assertTrue($service->canCancel($event->fresh(), $organizer));
        $this->assertTrue($service->canCancel($event->fresh(), $this->osa));

        [, $end] = app(EventLifecycleService::class)->eventBounds($event->fresh());
        $this->travelTo($end->copy()->addMinute());
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('already ended');
        $service->cancel($event->fresh(), $organizer, 'Too late.');
    }

    public function test_a_postponed_event_is_copied_to_a_new_draft_without_its_schedule_or_venue(): void
    {
        $fixture = $this->createParticipantContext();
        $organizer = $this->prepareParent($fixture);
        $event = $fixture['event'];
        $this->approveParent($event, $organizer);
        $this->actingAs($organizer)->post(route('dashboard.proposal-drafts.copy', $event))->assertSessionHas('error');
        app(EventCancellationService::class)->cancel($event->fresh(), $organizer, 'Postponed.');

        $this->post(route('dashboard.proposal-drafts.copy', $event))->assertSessionHasNoErrors();

        $draft = Event::where('status', Event::STATUS_DRAFT)->sole();
        $this->assertSame($event->fresh()->title, $draft->title);
        $this->assertSame($event->canonicalPpaPacket->rationale, $draft->canonicalPpaPacket->rationale);
        $this->assertNull($draft->start_date);
        $this->assertNull($draft->venue_id);
        $this->assertNull($draft->canonicalPpaPacket->location_details);
        $this->assertSame(0, $draft->permit_version);
        $this->assertSame(Event::STATUS_CANCELLED, $event->fresh()->status);
        $this->get(route('dashboard.proposal-drafts.edit', $draft))->assertOk();
    }

    public function test_a_venue_change_can_be_cancelled_before_and_after_resubmission(): void
    {
        $fixture = $this->createParticipantContext();
        ['event' => $event, 'scope' => $scope] = $fixture;
        $organizer = $this->prepareParent($fixture);
        $permit = $this->approveParent($event, $organizer);
        $this->approveParticipant($fixture);
        $participantPermit = $scope->currentPermitVersion()->firstOrFail();
        $service = app(EventPermitService::class);
        $state = fn (): array => [
            $event->fresh()->only(['status', 'location_type', 'location_details', 'venue_id', 'start_date', 'pending_venue_amendment_reason']),
            $event->canonicalPpaPacket()->first()->only(['location_type', 'location_details', 'venue_id']),
            $event->workflowRun()->first()->only(['status', 'completed_at', 'metadata']),
            ProposalWorkflowTask::where('workflow_run_id', $event->workflowRun()->value('id'))->orderBy('id')->get()
                ->map->only(['id', 'status', 'decision', 'decided_by', 'assigned_user_id', 'metadata'])->all(),
            $event->organizerParticipationScope()->first()->only(['ppa_status', 'review_remarks']),
            $event->eventDays()->pluck('id')->all(),
        ];
        $before = $state();

        $service->beginVenueAmendment($event->fresh(), $organizer, 'Clicked by mistake.');
        $this->assertNotNull($permit->fresh()->superseded_at);
        Livewire::actingAs($organizer)->test(EventProposalWorkflow::class, ['eventId' => $event->id])
            ->assertSee('Cancel change and keep approved venue')->call('undoVenueAmendment')->assertSet('errorNotice', null);

        $this->assertEquals($before, $state());
        $reissued = $event->currentPermitVersion()->firstOrFail();
        $this->assertSame([2, 2], [$reissued->version_number, $event->fresh()->permit_version]);
        $this->assertSame($permit->venue_name_snapshot, $reissued->venue_name_snapshot);
        $this->assertEquals($permit->approval_metadata_snapshot, $reissued->approval_metadata_snapshot);
        $reissuedParticipant = $scope->currentPermitVersion()->firstOrFail();
        $this->assertSame($reissued->id, $reissuedParticipant->parent_permit_version_id);
        $this->assertEquals($participantPermit->participant_snapshot, $reissuedParticipant->participant_snapshot);

        $service->beginVenueAmendment($event->fresh(), $organizer, 'Move platforms.');
        $event->fresh()->update(['location_details' => 'New platform']);
        $event->canonicalPpaPacket()->update(['location_details' => 'New platform']);
        $service->submit($event->fresh(), $organizer);
        $this->assertFalse($service->canUndoVenueAmendment($event->fresh(), $fixture['president']));
        $service->undoVenueAmendment($event->fresh(), $organizer);

        $this->assertEquals($before, $state());
        $this->assertSame(3, $event->currentPermitVersion()->firstOrFail()->version_number);
        $this->assertSame(2, AuditLog::where('action', 'venue-amendment-cancelled')->count());

        // The approved event can still go through a real venue change afterwards.
        $service->beginVenueAmendment($event->fresh(), $organizer, 'Real change.');
        $event->fresh()->update(['location_details' => 'Final platform']);
        $event->canonicalPpaPacket()->update(['location_details' => 'Final platform']);
        $this->assertSame('Final platform', $this->approveParent($event, $organizer)->venue_name_snapshot);
        $this->assertFalse($service->canUndoVenueAmendment($event->fresh(), $organizer));
    }
}
