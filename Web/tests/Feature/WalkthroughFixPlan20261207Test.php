<?php

namespace Tests\Feature;

use App\Models\EventParticipationScope;
use App\Models\ProposalProcessStep;
use App\Models\ProposalWorkflowTask;
use Tests\Support\ParticipantWorkflowTestCase;

/**
 * Scripted form of the owner walkthrough check in docs/walkthrough/FIX-PLAN-2026-12-07.md (Acceptance).
 * Every step goes through the same HTTP routes as the browser, as the user who would act.
 */
class WalkthroughFixPlan20261207Test extends ParticipantWorkflowTestCase
{
    public function test_secretary_participant_ppa_is_endorsed_reviewed_approved_and_gets_a_permit(): void
    {
        $fixture = $this->createParticipantContext('lsg');
        ['event' => $event, 'scope' => $scope, 'secretary' => $secretary, 'president' => $president] = $fixture;
        $parent = $this->approveParent($event, $this->prepareParent($fixture));

        // Rafael (Secretary) submits the participant PPA.
        $this->actingAs($secretary)
            ->post(route('dashboard.events.participant-scopes.submit', [$event, $scope]), $this->participantData($secretary))
            ->assertSessionHasNoErrors();
        $run = $scope->fresh()->workflowRun;

        // Isabel endorses, Lourdes reviews as Adviser, Ma. Elena as Dean, Maribel approves.
        $reviewers = [
            'organization_head' => $president,
            'adviser' => $fixture['adviser'],
            'college_dean' => $fixture['dean'],
            'osa' => $this->osa,
        ];
        foreach ($reviewers as $role => $reviewer) {
            $this->assertSame([$role], $run->tasks()->where('status', 'available')->pluck('assigned_role')->all());
            $task = $run->tasks()->where('assigned_role', $role)->sole();
            $this->actingAs($reviewer)->get(route('dashboard.workflow-tasks.show', $task))->assertOk();
            $this->post(route('dashboard.workflow-tasks.decide', $task), ['decision' => ProposalWorkflowTask::DECISION_APPROVED])
                ->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(EventParticipationScope::PPA_APPROVED, $scope->fresh()->ppa_status);
        $this->assertSame(ProposalWorkflowTask::STATUS_NOT_REQUIRED, $run->tasks()->where('assigned_role', 'dept_chair')->sole()->status);

        // Then the permit opens for the participant organization.
        $this->actingAs($secretary)
            ->get(route('dashboard.participant-scopes.permit-history', [$event, $scope]))
            ->assertOk()->assertSee('Permit v1')->assertSee($parent->verification_reference);
        $this->get(route('dashboard.participant-scopes.permit-certificate', [$event, $scope]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_president_organizer_submission_shows_the_president_step_approved(): void
    {
        $fixture = $this->createParticipantContext('lsg');
        $event = $fixture['event'];

        // Janelle (President) submits a new organizer proposal.
        $president = $this->prepareParent($fixture);
        $this->actingAs($president)->post(route('dashboard.events.submit', $event))->assertSessionHasNoErrors();

        $head = $event->fresh()->workflowRun->tasks()->where('assigned_role', 'organization_head')->sole();
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $head->status);
        $this->assertSame($president->id, $head->decided_by);
        $this->get(route('dashboard.events.checklist', $event))
            ->assertOk()->assertSee(ProposalProcessStep::PRESIDENT_SUBMISSION_APPROVAL_LABEL);
    }
}
