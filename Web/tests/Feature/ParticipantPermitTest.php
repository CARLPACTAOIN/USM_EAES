<?php

namespace Tests\Feature;

use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\ParticipantPermitVersion;
use App\Services\EventPermitService;
use App\Services\ParticipantPpaPacketService;
use App\Services\ProposalWorkflowTaskService;
use Illuminate\Support\Carbon;
use Tests\Support\ParticipantWorkflowTestCase;

class ParticipantPermitTest extends ParticipantWorkflowTestCase
{
    public function test_approval_issues_a_participant_permit_tied_to_the_current_parent_version(): void
    {
        $fixture = $this->createParticipantContext();
        $parent = $this->approveParent($fixture['event'], $this->prepareParent($fixture));
        $this->approveParticipant($fixture);

        $version = $fixture['scope']->currentPermitVersion()->firstOrFail();
        $this->assertSame(1, $version->version_number);
        $this->assertSame($parent->id, $version->parent_permit_version_id);
        $this->assertSame($fixture['scope']->workflowRun()->sole()->id, $version->workflow_run_id);
        $this->assertSame($this->osa->id, $version->approved_by);
        $this->assertSame($fixture['organization']->name, $version->participant_snapshot['organization_name']);
        $this->assertSame(8, $version->participant_snapshot['delegate_count']);
        $this->assertContains('participant_osa_approval', array_column($version->participant_snapshot['approvals'], 'step_key'));
    }

    public function test_certificate_renders_participant_approval_and_parent_snapshots_without_copy_owners(): void
    {
        $fixture = $this->createParticipantContext();
        ['event' => $event, 'scope' => $scope, 'president' => $president, 'organization' => $organization] = $fixture;
        $organizer = $this->prepareParent($fixture);
        $parent = $this->approveParent($event, $organizer);
        $this->approveParticipant($fixture);
        $version = $scope->currentPermitVersion()->firstOrFail();
        $event->update(['title' => 'Live title changed', 'location_details' => 'Live venue changed']);
        $markup = view('dashboard.events.permit-certificate', [
            'role' => 'participant',
            'permitVersion' => $parent,
            'participantPermit' => $version,
        ])->render();

        foreach ([$organization->name.', participant.', 'Parent Organizer', 'Initial meeting platform',
            'Under permit '.$parent->verification_reference, $this->osa->name, 'President Endorsement',
            Carbon::parse($parent->proposal_snapshot['start_date'])->setTimezone(config('app.timezone'))->format('M j, Y')] as $text) {
            $this->assertStringContainsString($text, $markup);
        }
        $this->assertStringNotContainsString('Official copy owners', $markup);
        $this->assertStringNotContainsString('Live title changed', $markup);
        $this->assertStringNotContainsString('Live venue changed', $markup);
        foreach ([$president, $organizer, $this->osa] as $actor) {
            $this->actingAs($actor)->get(route('dashboard.participant-scopes.permit-certificate', [$event, $scope]))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->get(route('dashboard.participant-scopes.permit-history', [$event, $scope]))
                ->assertOk()->assertSee($parent->verification_reference);
        }
        $this->actingAs($president)->get(route('dashboard.events.participant-scopes.edit', [$event, $scope]))
            ->assertOk()->assertSee(route('dashboard.participant-scopes.permit-certificate', [$event, $scope]));
        $this->get(route('dashboard.events', ['workspace' => 'participating']))
            ->assertOk()->assertSee(route('dashboard.events.show', $event));
        $this->get(route('dashboard.events.show', $event))
            ->assertOk()
            ->assertSee(route('dashboard.participant-scopes.permit-certificate', [$event, $scope]))
            ->assertSee(route('dashboard.participant-scopes.permit-history', [$event, $scope]));
    }

    public function test_another_participant_organization_cannot_read_the_certificate_or_history(): void
    {
        $fixture = $this->createParticipantContext();
        ['event' => $event, 'scope' => $scope, 'organization' => $organization] = $fixture;
        $this->approveParent($event, $this->prepareParent($fixture));
        $this->approveParticipant($fixture);
        $other = Organization::create([
            'name' => 'Another organization',
            'acronym' => 'OTHER',
            'type' => 'society',
            'college_id' => $organization->college_id,
            'status' => 'active',
        ]);
        $this->actingAs($this->participantAdmin($other, 'President'))
            ->get(route('dashboard.participant-scopes.permit-certificate', [$event, $scope]))->assertForbidden();
        $this->get(route('dashboard.participant-scopes.permit-history', [$event, $scope]))->assertForbidden();
    }

    public function test_a_parent_venue_amendment_reissues_the_permit_without_reapproval(): void
    {
        $fixture = $this->createParticipantContext();
        ['event' => $event, 'scope' => $scope, 'president' => $president] = $fixture;
        $organizer = $this->prepareParent($fixture);
        $parent = $this->approveParent($event, $organizer);
        $this->approveParticipant($fixture);
        $first = $scope->currentPermitVersion()->firstOrFail();
        $trails = $scope->workflowRun()->sole()->approvalTrails()->count();

        $service = app(EventPermitService::class);
        $event = $service->beginVenueAmendment($event->fresh(), $organizer, 'Use the replacement meeting platform.');
        $this->assertNotNull($first->fresh()->superseded_at);
        $this->assertNull($scope->currentPermitVersion()->first());
        $event->update(['location_details' => 'Replacement meeting platform']);
        $event->canonicalPpaPacket()->update(['location_details' => 'Replacement meeting platform']);
        $nextParent = $this->approveParent($event, $organizer);

        $next = $scope->currentPermitVersion()->firstOrFail();
        $this->assertSame(2, $next->version_number);
        $this->assertNotSame($parent->id, $next->parent_permit_version_id);
        $this->assertSame($nextParent->id, $next->parent_permit_version_id);
        $this->assertSame('Replacement meeting platform', $nextParent->venue_name_snapshot);
        $this->assertSame('Use the replacement meeting platform.', $next->amendment_reason);
        $this->assertSame($first->participant_snapshot, $next->participant_snapshot);
        $this->assertSame($trails, $scope->workflowRun()->sole()->approvalTrails()->count());
        $this->actingAs($president)->get(route('dashboard.participant-scopes.permit-history.certificate', [$event, $scope, $first]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_parent_issuance_retries_a_participant_approved_before_a_parent_permit_exists(): void
    {
        $fixture = $this->createParticipantContext();
        ['event' => $event, 'scope' => $scope] = $fixture;
        $organizer = $this->prepareParent($fixture);
        $event = app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $this->approveParticipant($fixture);
        $this->assertDatabaseCount('participant_permit_versions', 0);
        $this->assertSame(EventParticipationScope::PPA_APPROVED, $scope->fresh()->ppa_status);
        $parent = $this->finishParentReviews($event);
        $this->assertSame($parent->id, $scope->currentPermitVersion()->firstOrFail()->parent_permit_version_id);
    }

    public function test_backfill_dry_run_writes_nothing_and_apply_is_idempotent(): void
    {
        $fixture = $this->createParticipantContext();
        ['event' => $event, 'scope' => $scope] = $fixture;
        $parent = $this->approveParent($event, $this->prepareParent($fixture));
        $this->approveParticipant($fixture);
        // Recreate the state of a scope approved before participant permits existed.
        ParticipantPermitVersion::query()->delete();

        $this->artisan('eaes:issue-participant-permits')->expectsOutputToContain('1 approved participant')->assertSuccessful();
        $this->assertDatabaseCount('participant_permit_versions', 0);
        $this->artisan('eaes:issue-participant-permits', ['--apply' => true])->expectsOutput('Issued 1 participant permits.')->assertSuccessful();
        $id = $scope->currentPermitVersion()->firstOrFail()->id;
        $this->artisan('eaes:issue-participant-permits', ['--apply' => true])->expectsOutput('Issued 0 participant permits.')->assertSuccessful();

        $this->assertDatabaseCount('participant_permit_versions', 1);
        $version = $scope->currentPermitVersion()->firstOrFail();
        $this->assertSame($id, $version->id);
        $this->assertSame($parent->id, $version->parent_permit_version_id);
    }

    private function approveParticipant(array $fixture): void
    {
        ['scope' => $scope, 'president' => $president] = $fixture;
        app(ParticipantPpaPacketService::class)->submitPacket($scope->fresh(), $president, $this->participantData($president));
        $task = $this->approveParticipantReviewsBeforeOsa($scope->workflowRun()->sole());
        app(ProposalWorkflowTaskService::class)->decide($task, $this->osa, 'approved');
    }
}
