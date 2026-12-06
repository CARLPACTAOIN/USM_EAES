<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\EventParticipationScope;
use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalTemplateApplicabilityRule;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Services\ProposalProcessTemplateManagementService;
use App\Services\ProposalWorkflowService;
use App\Services\ProposalWorkflowTaskService;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ParticipantWorkflowTestCase;

class ParticipantApprovalRouteTest extends ParticipantWorkflowTestCase
{
    public static function organizationRoutes(): array
    {
        return [
            'LSG' => ['lsg', ['organization_head', 'adviser', 'college_dean', 'osa']],
            'society' => ['society', ['organization_head', 'adviser', 'dept_chair', 'college_dean', 'osa']],
        ];
    }

    #[DataProvider('organizationRoutes')]
    public function test_secretary_submission_routes_through_participant_reviewers(string $type, array $roles): void
    {
        $fixture = $this->createParticipantContext($type);
        ['event' => $event, 'scope' => $scope, 'secretary' => $secretary] = $fixture;
        $this->actingAs($secretary)
            ->post(route('dashboard.events.participant-scopes.submit', [$event, $scope]), $this->participantData($secretary))
            ->assertSessionHasNoErrors();

        $run = $scope->fresh()->workflowRun;
        $this->assertSame(2, $run->templateVersion->version_number);
        $this->assertSame($type, $run->metadata['organization_type']);
        $tasks = $run->tasks()->get()->keyBy('assigned_role');
        $this->assertArrayNotHasKey('venue_custodian', $tasks->all());
        $this->assertArrayNotHasKey('chief_security', $tasks->all());
        $this->assertSame($roles, $tasks->where('status', '!=', ProposalWorkflowTask::STATUS_NOT_REQUIRED)->keys()->all());
        if ($type === 'lsg') {
            $this->assertSame(ProposalProcessStep::ORGANIZATION_TYPE_EXCLUDED, $tasks['dept_chair']->approvalTrails()->sole()->metadata['reason']);
        }

        $assignees = [
            'organization_head' => $fixture['president'],
            'adviser' => $fixture['adviser'],
            'dept_chair' => $fixture['chair'],
            'college_dean' => $fixture['dean'],
            'osa' => $this->osa,
        ];
        $service = app(ProposalWorkflowTaskService::class);
        foreach ($roles as $role) {
            $this->assertSame([$role], $run->tasks()->where('status', 'available')->pluck('assigned_role')->all());
            $this->assertSame($assignees[$role]->id, $tasks[$role]->assigned_user_id);
            $this->assertFalse($scope->fresh()->isApprovedForRuntime());
            $service->decide($tasks[$role]->refresh(), $assignees[$role], 'approved');
        }

        $this->assertSame(EventParticipationScope::PPA_APPROVED, $scope->fresh()->ppa_status);
        $this->assertTrue($scope->fresh()->isApprovedForRuntime());
    }

    public function test_president_submission_is_approved_and_secretary_resubmission_reopens_endorsement(): void
    {
        ['event' => $event, 'scope' => $scope, 'president' => $president, 'secretary' => $secretary, 'adviser' => $adviser] = $this->createParticipantContext();
        $submit = route('dashboard.events.participant-scopes.submit', [$event, $scope]);
        $this->actingAs($president)->post($submit, $this->participantData($president))->assertSessionHasNoErrors();
        $run = $scope->fresh()->workflowRun;
        $head = $run->tasks()->where('assigned_role', 'organization_head')->sole();
        $trail = $head->approvalTrails()->sole();
        $this->assertSame('approved', $head->status);
        $this->assertSame('approved', $head->decision);
        $this->assertSame($president->id, $head->decided_by);
        $this->assertTrue($head->metadata['auto_approved_by_submission']);
        $this->assertTrue($run->submitted_at->equalTo($head->completed_at));
        $this->assertTrue($run->submitted_at->equalTo($head->decided_at));
        $this->assertSame($trail->id, $run->metadata['president_submission_trail_id']);
        $this->assertSame('approved', $trail->decision);
        $this->assertSame('approved', $trail->resulting_status);
        $this->assertSame('submission', $trail->metadata['actor_kind']);
        $this->assertSame(ProposalProcessStep::SUBMITTED_BY_ORGANIZATION_HEAD, $trail->metadata['reason']);
        $this->assertSame($president->id, $trail->actor_id);
        $this->assertSame($president->id, $trail->metadata['triggered_by']);
        $this->assertSame('lsg', $trail->metadata['organization_type']);
        $this->assertSame('verified_officer_roster', $trail->metadata['president_assignment']['source']['type']);

        $review = $run->tasks()->where('assigned_role', 'adviser')->sole();
        $this->assertSame('available', $review->status);
        app(ProposalWorkflowTaskService::class)->decide($review, $adviser, 'revision_requested', 'Update delegate count.', [
            ['type' => 'packet_section', 'key' => 'beneficiaries'],
        ]);
        $this->actingAs($secretary)->post($submit, ['delegate_count' => 12])->assertSessionHasNoErrors();

        $this->assertSame($run->id, $scope->fresh()->workflowRun->id);
        $this->assertSame('available', $head->fresh()->status);
        $this->assertSame($president->id, $head->fresh()->assigned_user_id);
        $this->assertNull($head->fresh()->decided_by);
        $this->assertNull(data_get($run->fresh()->metadata, 'president_submission_trail_id'));
        $this->assertSame($trail->id, $head->approvalTrails()->sole()->id);
        $this->assertSame('blocked', $review->fresh()->status);
    }

    public static function missingReviewerRoles(): array
    {
        return [['organization_head'], ['adviser'], ['college_dean']];
    }

    #[DataProvider('missingReviewerRoles')]
    public function test_missing_reviewers_refuse_submission_and_alert_osa(string $missing): void
    {
        ['event' => $event, 'scope' => $scope, 'secretary' => $secretary, 'roster' => $roster, 'dean' => $dean] = $this->createParticipantContext();
        if ($missing === 'college_dean') {
            AdminAssignment::where('user_id', $dean->id)->delete();
        } else {
            $roster->officers()->where('position_key', $missing === 'adviser' ? 'adviser' : 'president')->delete();
        }
        $this->actingAs($secretary)
            ->post(route('dashboard.events.participant-scopes.submit', [$event, $scope]), $this->participantData($secretary))
            ->assertSessionHasErrors('submission');

        $this->assertSame(EventParticipationScope::PPA_DRAFT, $scope->fresh()->ppa_status);
        $this->assertNull($scope->workflowRun()->first());
        $this->assertTrue($this->osa->notifications()->get()->contains(fn ($notification) => data_get($notification->data, 'role_key') === $missing));
    }

    public function test_endorsement_hides_the_participant_task_packet_and_attachment_from_later_reviewers(): void
    {
        ['event' => $event, 'scope' => $scope, 'secretary' => $secretary, 'adviser' => $adviser, 'president' => $president] = $this->createParticipantContext();
        $event->update(['location_details' => 'Uniquely named venue']);
        $this->actingAs($secretary)
            ->post(route('dashboard.events.participant-scopes.submit', [$event, $scope]), $this->participantData($secretary) + [
                'supporting_document' => UploadedFile::fake()->create('delegate-list.pdf', 1, 'application/pdf'),
            ])->assertSessionHasNoErrors();
        $run = $scope->fresh()->workflowRun;
        $task = $run->tasks()->where('assigned_role', 'adviser')->sole();
        $attachment = $scope->canonicalPpaPacket()->firstOrFail()->attachments()->sole();
        $taskUrl = route('dashboard.workflow-tasks.show', $task);
        $fileUrl = route('dashboard.events.ppa-attachments', [$event, $attachment]);
        $previewUrl = route('dashboard.events.participant-scopes.preview', [$event, $scope]);
        $service = app(ProposalWorkflowTaskService::class);

        $this->assertCount(0, $service->inboxFor($adviser)->items());
        $this->actingAs($adviser)->get($taskUrl)->assertForbidden();
        $this->get($fileUrl)->assertForbidden();
        $this->get($previewUrl)->assertForbidden();
        $this->actingAs($this->osa)->get($taskUrl)->assertOk()->assertSee('delegate-list.pdf');
        $this->get($fileUrl)->assertDownload('delegate-list.pdf');
        $this->get($previewUrl)->assertOk();

        $service->decide($run->tasks()->where('assigned_role', 'organization_head')->sole(), $president, 'approved');
        $this->assertCount(1, $service->inboxFor($adviser)->items());
        $this->actingAs($adviser)->get($taskUrl)->assertOk()->assertSee('delegate-list.pdf');
        $this->get($fileUrl)->assertDownload('delegate-list.pdf');
        $this->get($previewUrl)->assertOk();
    }

    public function test_a_college_scope_without_an_organization_keeps_osa_only_review(): void
    {
        ['scope' => $scope, 'secretary' => $secretary] = $this->createParticipantContext();
        $scope->update(['organization_id' => null, 'participant_type' => 'college']);
        $run = app(ProposalWorkflowService::class)->bindParticipantSubmission($scope->fresh(), $secretary);

        $this->assertSame(['osa'], $run->tasks()->where('status', 'available')->pluck('assigned_role')->all());
        $this->assertSame(4, $run->tasks()->where('status', 'not_required')->count());
        $this->assertArrayNotHasKey('submitter_based_endorsement', $run->metadata);
    }

    public function test_cutover_preserves_a_bound_osa_only_participant_run(): void
    {
        ['event' => $event, 'scope' => $scope, 'secretary' => $secretary] = $this->createParticipantContext();
        ProposalProcessTemplate::where('name', 'Standard Participant PPA Workflow')->update(['name' => 'Fresh install baseline']);
        $template = ProposalProcessTemplate::factory()->create(['name' => 'Standard Participant PPA Workflow']);
        $version = ProposalProcessTemplateVersion::factory()->for($template, 'template')->create([
            'version_number' => 1, 'status' => 'draft',
        ]);
        $step = ProposalProcessStep::factory()->for($version, 'templateVersion')->create([
            'step_key' => 'participant_osa_approval',
            'condition_config' => ['assigned_role' => 'osa'],
            'is_required' => true,
            'is_gate' => true,
        ]);
        $rule = ProposalTemplateApplicabilityRule::factory()->for($version, 'templateVersion')->create([
            'organizer_role' => 'participant', 'is_default' => true, 'status' => 'active',
        ]);
        $version->update(['status' => 'published', 'published_at' => now()]);
        $scope->update(['ppa_status' => 'submitted', 'submitted_by' => $secretary->id]);
        $run = ProposalWorkflowRun::factory()->for($event)->create([
            'event_participation_scope_id' => $scope->id,
            'template_version_id' => $version->id,
        ]);
        $task = ProposalWorkflowTask::factory()->for($run, 'workflowRun')->create([
            'process_step_id' => $step->id, 'assigned_role' => 'osa', 'assigned_user_id' => $this->osa->id, 'status' => 'available',
        ]);

        $workflow = app(ProposalWorkflowService::class);
        $successor = $workflow->ensureDefaultPublishedParticipantTemplate();
        $this->assertSame(2, $successor->version_number);
        $this->assertSame($successor->id, $workflow->ensureDefaultPublishedParticipantTemplate()->id);
        $this->assertSame('inactive', $rule->fresh()->status);
        app(ProposalWorkflowTaskService::class)->decide($task, $this->osa, 'approved');
        $this->assertSame('approved', $scope->fresh()->ppa_status);
        $this->assertSame($version->id, $run->fresh()->template_version_id);
        $this->assertCount(1, $run->tasks);
        $this->assertCount(1, $task->approvalTrails);
    }

    public function test_osa_can_view_draft_and_publish_a_participant_route(): void
    {
        $this->actingAs($this->osa)->get(route('dashboard.proposal-process-templates.index'))
            ->assertOk()->assertSee('Standard Participant PPA Workflow');
        $workflow = app(ProposalWorkflowService::class);
        $management = app(ProposalProcessTemplateManagementService::class);
        $version = $workflow->ensureDefaultPublishedParticipantTemplate();
        $draft = $management->createDraftFrom($version, $this->osa);
        $chair = $draft->steps()->where('step_key', 'participant_chair_review')->sole();
        $validConfig = $chair->condition_config;
        foreach (['venue_custodian', 'chief_security'] as $forbidden) {
            $chair->update(['condition_config' => ['assigned_role' => $forbidden]]);
            try {
                $management->publish($draft, $this->osa);
                $this->fail('Participant templates must refuse '.$forbidden);
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('Participant routes cannot include', implode(' ', $exception->validator->errors()->all()));
            }
        }
        $chair->update(['condition_config' => $validConfig]);
        $this->assertSame('published', $management->publish($draft, $this->osa)->status);
        $this->assertSame('inactive', $version->applicabilityRules()->sole()->status);
    }
}
