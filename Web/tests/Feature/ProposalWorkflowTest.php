<?php

namespace Tests\Feature;

use App\Exceptions\WorkflowAssignmentResolutionException;
use App\Livewire\Dashboard\EventProposalWorkflow;
use App\Models\AdminAssignment;
use App\Models\CanonicalPpaPacket;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\OsaAuthorityOverride;
use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalTemplateApplicabilityRule;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\EventWorkflowNotification;
use App\Services\AdminAssignmentService;
use App\Services\EventPermitService;
use App\Services\OrganizerStepApplicabilityTemplateCutover;
use App\Services\ProposalProcessTemplateManagementService;
use App\Services\ProposalWorkflowService;
use App\Services\ProposalWorkflowTaskService;
use App\Services\VenueCustodianTemplateCutover;
use App\Support\EvaluationQuestions;
use App\Support\EventEvaluationForm;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProposalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    public static function organizerTypes(): array
    {
        return [
            'Society' => ['society', ['adviser', 'dept_chair', 'college_dean']],
            'USG' => ['usg', ['adviser']],
            'LSG' => ['lsg', ['adviser', 'college_dean']],
            'Non-academic organization' => ['non_academic_org', ['adviser']],
            'Academic unit' => ['academic_unit', ['dept_chair', 'college_dean']],
            'Administrative office' => ['administrative_office', []],
            'HR unit organizing outside the HR domain' => ['hr_unit', []],
        ];
    }

    #[DataProvider('organizerTypes')]
    public function test_standard_route_preview_and_binding_agree_for_each_organizer_type(string $type, array $endorsements): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer($type);
        $event = $this->createSubmittableEvent($organization, $organizer);
        $workflow = app(ProposalWorkflowService::class);
        $version = $workflow->ensureDefaultPublishedTemplate();
        $preview = $workflow->previewOrganizerRoute($event, $organizer);
        $this->assertNull($event->workflowRun()->first());

        $run = $workflow->bindFirstSubmission($event, $organizer);
        $tasks = $run->tasks()->orderBy('display_order')->get();
        $applicable = [...(ProposalProcessStep::requiresOrganizationEndorsement($type) ? ['organization_head'] : []), ...$endorsements, 'chief_security', 'venue_custodian', 'osa'];
        $this->assertSame($version->id, $run->template_version_id);
        $this->assertSame($type, $run->metadata['organization_type']);
        $this->assertCount(7, $tasks);
        $this->assertSame($applicable, $tasks->where('status', '!=', ProposalWorkflowTask::STATUS_NOT_REQUIRED)->pluck('assigned_role')->values()->all());
        $this->assertSame($applicable, collect($preview)->where('not_required', false)->pluck('role_key')->values()->all());
        $this->assertSame($tasks->pluck('title')->all(), array_column($preview, 'title'));
        $osa = User::role('Super Admin (OSA)')->sole();
        $management = app(ProposalProcessTemplateManagementService::class);
        $draft = $management->createDraftFrom($version, $osa);
        $savedPreview = $management->previewRoute($draft, $type);
        $this->assertSame(
            $tasks->where('status', ProposalWorkflowTask::STATUS_NOT_REQUIRED)->where('metadata.reason', ProposalProcessStep::ORGANIZATION_TYPE_EXCLUDED)->pluck('step_key')->values()->all(),
            collect($savedPreview)->where('not_required', true)->pluck('step_key')->values()->all()
        );
        $this->assertNotContains(true, array_column($preview, 'unassigned'));
        foreach (collect($preview)->where('not_required', true) as $row) {
            $this->assertSame(ProposalProcessStep::ORGANIZATION_TYPE_EXCLUDED, $row['not_required_reason']);
        }

        foreach ($tasks->where('status', ProposalWorkflowTask::STATUS_NOT_REQUIRED) as $task) {
            $this->assertNull($task->assigned_user_id);
            $this->assertNull($task->available_at);
            $trail = $task->approvalTrails()->sole();
            $this->assertSame($organizer->id, $trail->actor_id);
            $this->assertSame(ProposalWorkflowTask::DECISION_NOT_REQUIRED, $trail->decision);
            $this->assertSame($task->assigned_role, $trail->assigned_role);
            $this->assertNotNull($trail->decided_at);
            $this->assertSame(ProposalProcessStep::ORGANIZATION_TYPE_EXCLUDED, $trail->metadata['reason']);
            $this->assertSame($type, $trail->metadata['organization_type']);
        }

        if ($type === 'lsg') {
            $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $tasks->firstWhere('assigned_role', 'college_dean')->status);
        }
    }

    public function test_usg_submits_and_receives_a_permit_without_chair_or_dean_reviews(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer('usg');
        $event = $this->createSubmittableEvent($organization, $organizer);
        $this->assertNull($organization->college_id);
        $this->assertNull($event->department_id);
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');

        $event = app(EventPermitService::class)->submit($event, $organizer);
        $this->assertSame(Event::STATUS_SUBMITTED, $event->status);
        $this->actingAs($organizer)->get(route('dashboard.events.checklist', $event))
            ->assertOk()->assertSee('Department Chair Endorsement')->assertSee('Not required');

        $chair = User::where('email', 'like', 'chair.%')->firstOrFail();
        $this->assertEmpty(app(ProposalWorkflowTaskService::class)->inboxFor($chair)->items());

        foreach (['adviser', 'chief_security', 'venue_custodian', 'osa'] as $role) {
            $this->approveByRole($event, $role);
        }

        $this->assertSame(Event::STATUS_APPROVED, $event->fresh()->status);
        $this->assertSame(1, $event->fresh()->permit_version);
        $this->assertDatabaseHas('event_permit_versions', ['event_id' => $event->id, 'workflow_run_id' => $event->workflowRun->id]);
    }

    public function test_missing_society_chair_blocks_submission_and_alerts_osa(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        AdminAssignment::where('role_name', 'Department Chairperson')->delete();
        $event = $this->createSubmittableEvent($organization, $organizer);

        try {
            app(EventPermitService::class)->submit($event, $organizer);
            $this->fail('The applicable Chair step must require a real approver.');
        } catch (WorkflowAssignmentResolutionException $exception) {
            $this->assertSame('dept_chair', $exception->roleKey);
        }

        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertNull($event->workflowRun()->first());
        $alert = User::role('Super Admin (OSA)')->sole()->notifications()->get()
            ->firstWhere('data.kind', 'proposal_workflow_assignment_failed');
        $this->assertSame('dept_chair', $alert?->data['role_key']);
        $this->assertSame($event->id, $alert->data['event_id']);
    }

    public function test_forged_type_exclusion_cannot_unlock_the_permit_for_a_society(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer);
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $event = app(EventPermitService::class)->submit($event, $organizer);
        $chair = $event->workflowRun->tasks()->where('assigned_role', 'dept_chair')->sole();
        $chair->update([
            'status' => ProposalWorkflowTask::STATUS_NOT_REQUIRED,
            'decision' => ProposalWorkflowTask::DECISION_NOT_REQUIRED,
            'metadata' => ['system_not_required' => true, 'reason' => 'organization_type_excluded', 'organization_type' => 'usg'],
        ]);
        $organization->update(['type' => 'usg']);
        foreach (['adviser', 'college_dean', 'chief_security', 'venue_custodian'] as $role) {
            $this->approveByRole($event, $role);
        }

        try {
            $this->approveByRole($event, 'osa');
            $this->fail('An applicable Chair review forged as Not Required must block issuance.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Digital Permit is locked', $exception->getMessage());
        }

        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $event->workflowRun->tasks()->where('assigned_role', 'osa')->sole()->status);
        $this->assertDatabaseCount('event_permit_versions', 0);
    }

    public static function revisionPaths(): array
    {
        return ['revision cycle' => [false], 'legacy return' => [true]];
    }

    #[DataProvider('revisionPaths')]
    public function test_run_keeps_its_type_after_the_organizer_changes_type_and_resubmits(bool $legacy): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer('usg');
        $event = app(EventPermitService::class)->submit($this->createSubmittableEvent($organization, $organizer), $organizer);
        $run = $event->workflowRun;
        $adviser = $run->tasks()->where('assigned_role', 'adviser')->sole();
        $chair = $run->tasks()->where('assigned_role', 'dept_chair')->sole();
        $before = $chair->getAttributes();

        if ($legacy) {
            $run->update(['status' => ProposalWorkflowRun::STATUS_REVISION_REQUESTED]);
            $event->update(['status' => Event::STATUS_REVISION_REQUESTED]);
            $adviser->update(['status' => ProposalWorkflowTask::STATUS_REVISION_REQUESTED, 'decided_at' => now()->subMinute()]);
        } else {
            app(ProposalWorkflowTaskService::class)->decide(
                $adviser,
                $adviser->assignedUser,
                ProposalWorkflowTask::DECISION_REVISION_REQUESTED,
                'Please update the venue details.',
                ['type' => 'packet_section', 'key' => 'venue'],
            );
        }

        $organization->update(['type' => 'society']);
        $event->canonicalPpaPacket()->update(['location_details' => 'Updated venue details']);
        $resubmitted = app(EventPermitService::class)->submit($event->fresh(), $organizer, legacyReturnedTasksAddressed: $legacy);
        $this->assertSame($run->id, $resubmitted->workflowRun->id);
        $this->assertSame('usg', $resubmitted->workflowRun->metadata['organization_type']);
        $this->assertSame($before, $chair->fresh()->getAttributes());
        $this->assertSame(1, $chair->approvalTrails()->count());
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $adviser->fresh()->status);
    }

    public function test_default_applicability_cutover_is_idempotent_and_preserves_bound_runs(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $workflow = app(ProposalWorkflowService::class);
        $osa = User::role('Super Admin (OSA)')->sole();
        $management = app(ProposalProcessTemplateManagementService::class);
        $freshStandard = $workflow->ensureDefaultPublishedTemplate();
        $legacy = $management->createDraftFrom($freshStandard, $osa);
        foreach ($legacy->steps as $step) {
            $config = $step->condition_config;
            unset($config['organization_types']);
            $step->update(['condition_config' => $config + ['external_condition' => 'preserve']]);
        }
        $legacy = $management->publish($legacy, $osa);
        $management->retire($freshStandard, $osa);
        $before = $legacy->steps()->pluck('condition_config', 'id')->all();
        $event = $this->createSubmittableEvent($organization, $organizer);
        $existingRun = $workflow->bindFirstSubmission($event, $organizer);
        $custom = ProposalProcessTemplate::factory()->create();
        $participant = $workflow->ensureDefaultPublishedParticipantTemplate();

        $cutover = app(OrganizerStepApplicabilityTemplateCutover::class);
        $cutover->apply();
        $cutover->apply();

        $successor = $legacy->template->publishedVersion()->firstOrFail();
        $this->assertSame($legacy->version_number + 1, $successor->version_number);
        $this->assertSame($legacy->id, $existingRun->fresh()->template_version_id);
        $this->assertSame($before, $legacy->steps()->pluck('condition_config', 'id')->all());
        $this->assertSame('inactive', $legacy->applicabilityRules()->sole()->status);
        $this->assertSame('active', $successor->applicabilityRules()->sole()->status);
        $this->assertSame($successor->id, $workflow->resolveApplicableTemplateVersion($event)->id);
        $this->assertSame($successor->id, $workflow->bindFirstSubmission($this->createSubmittableEvent($organization, $organizer), $organizer)->template_version_id);
        $this->assertSame('preserve', $successor->steps()->firstOrFail()->condition_config['external_condition']);
        $this->assertSame(0, $custom->versions()->count());
        $this->assertSame(1, $participant->template->versions()->count());
    }

    public function test_venue_amendment_preserves_excluded_steps_even_when_they_are_venue_dependent(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer('usg');
        $standard = app(ProposalWorkflowService::class)->ensureDefaultPublishedTemplate();
        $management = app(ProposalProcessTemplateManagementService::class);
        $osa = User::role('Super Admin (OSA)')->sole();
        $draft = $management->createDraftFrom($standard, $osa);
        $chairStep = $draft->steps()->where('step_key', 'dept_chair_endorsement')->sole();
        $chairStep->update(['condition_config' => $chairStep->condition_config + ['venue_dependent' => true]]);
        $published = $management->publish($draft, $osa);
        $management->retire($standard, $osa);

        $event = $this->createSubmittableEvent($organization, $organizer);
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $permit = app(EventPermitService::class);
        $event = $permit->submit($event, $organizer);
        $this->assertSame($published->id, $event->workflowRun->template_version_id);
        foreach (['adviser', 'chief_security', 'venue_custodian', 'osa'] as $role) {
            $this->approveByRole($event, $role);
        }

        $chair = $event->workflowRun->tasks()->where('assigned_role', 'dept_chair')->sole();
        $before = $chair->getAttributes();
        $organization->update(['type' => 'society']);
        $event = $permit->beginVenueAmendment($event, $organizer, 'Replace the venue with an online session.');
        $this->assertSame($before, $chair->fresh()->getAttributes());

        $this->travel(1)->seconds();
        $location = ['location_type' => 'online', 'venue_id' => null, 'location_details' => 'Online meeting'];
        $event->update($location);
        $event->canonicalPpaPacket()->update($location);

        $event = $permit->submit($event, $organizer);
        foreach (['chief_security', 'osa'] as $role) {
            $this->approveByRole($event, $role);
        }
        $this->assertSame(2, $event->fresh()->permit_version);
        $this->assertSame($before, $chair->fresh()->getAttributes());
        $this->assertSame(1, $chair->approvalTrails()->count());
    }

    public function test_skipped_chair_does_not_open_the_dean_before_the_adviser(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer('lsg');
        $event = app(EventPermitService::class)->submit($this->createSubmittableEvent($organization, $organizer), $organizer);
        $dean = $event->workflowRun->tasks()->where('assigned_role', 'college_dean')->sole();

        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $dean->status);
        $this->approveByRole($event, 'adviser');
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $dean->fresh()->status);
    }

    public function test_exempt_custodian_does_not_open_osa_before_earlier_reviews(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $workflow = app(ProposalWorkflowService::class);
        $management = app(ProposalProcessTemplateManagementService::class);
        $osaUser = User::role('Super Admin (OSA)')->sole();
        $standard = $workflow->ensureDefaultPublishedTemplate();
        // The Simple preset's graph: Adviser, then Custodian, then OSA.
        $draft = $management->createDraftFrom($standard, $osaUser);
        $steps = $draft->steps()->get()->keyBy(fn ($step) => $step->condition_config['assigned_role']);
        foreach (['dept_chair', 'college_dean', 'chief_security'] as $role) {
            ProposalProcessStepDependency::where('prerequisite_step_id', $steps[$role]->id)->orWhere('step_id', $steps[$role]->id)->delete();
            $steps[$role]->delete();
        }
        ProposalProcessStepDependency::create(['step_id' => $steps['venue_custodian']->id, 'prerequisite_step_id' => $steps['adviser']->id]);
        $simple = $management->publish($draft, $osaUser);

        $event = $this->createSubmittableEvent($organization, $organizer);
        $location = ['location_type' => 'online', 'venue_id' => null, 'location_details' => 'Online meeting'];
        $event->update($location);
        $event->canonicalPpaPacket()->update($location);
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $event = app(EventPermitService::class)->submit($event->fresh(), $organizer);

        $this->assertSame($simple->id, $event->workflowRun->template_version_id);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $event->workflowRun->tasks()->where('assigned_role', 'osa')->sole()->status);
        $this->approveByRole($event, 'adviser');
        $this->approveByRole($event, 'osa');
        $this->assertSame(Event::STATUS_APPROVED, $event->fresh()->status);
    }

    public function test_newly_published_version_takes_over_from_the_version_it_revises(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $workflow = app(ProposalWorkflowService::class);
        $management = app(ProposalProcessTemplateManagementService::class);
        $osaUser = User::role('Super Admin (OSA)')->sole();
        $event = $this->createSubmittableEvent($organization, $organizer);
        $version = $workflow->ensureDefaultPublishedTemplate();
        $olderVersions = collect();
        foreach (range(1, 4) as $revision) {
            $olderVersions->push($version);
            $version = $management->publish($management->createDraftFrom($version, $osaUser), $osaUser);
            $this->assertSame($version->id, $workflow->resolveApplicableTemplateVersion($event)->id);
            $this->assertSame('inactive', $olderVersions->last()->applicabilityRules()->sole()->status);
        }

        try {
            $management->retire($version, $osaUser);
            $this->fail('The final default version cannot retire.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }
        $this->assertSame($version->id, $workflow->resolveApplicableTemplateVersion($event)->id);

        $noDefault = $management->createDraftFrom($version, $osaUser);
        $noDefault->applicabilityRules()->update(['status' => 'inactive']);
        try {
            $management->publish($noDefault, $osaUser);
            $this->fail('Publishing cannot remove the final default route.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rules', $exception->errors());
        }
        $this->assertSame('draft', $noDefault->fresh()->status);
        $this->assertSame('active', $version->applicabilityRules()->sole()->status);

        $newTemplate = ProposalProcessTemplate::factory()->create(['status' => 'active']);
        $fallback = $management->createDraftFrom($version, $osaUser);
        $fallback->update(['template_id' => $newTemplate->id, 'version_number' => 1]);
        $this->travel(2)->seconds();
        $fallback = $management->publish($fallback, $osaUser);
        $this->assertSame($fallback->id, $workflow->resolveApplicableTemplateVersion($event)->id);
        $management->retire($version, $osaUser);
        $this->assertSame($fallback->id, $workflow->resolveApplicableTemplateVersion($event)->id);
        foreach ($olderVersions as $older) {
            $this->assertSame('inactive', $older->applicabilityRules()->sole()->status);
        }
    }

    public function test_last_default_organizer_version_cannot_be_retired_after_a_rename(): void
    {
        $version = app(ProposalWorkflowService::class)->ensureDefaultPublishedTemplate();
        $version->template->update(['name' => 'Renamed Organizer Workflow']);
        $this->expectException(ValidationException::class);
        app(ProposalProcessTemplateManagementService::class)->retire($version->fresh(), User::factory()->create());
    }

    public static function submissionChannels(): array
    {
        return ['Web' => ['web'], 'Livewire' => ['livewire'], 'API' => ['api']];
    }

    #[DataProvider('submissionChannels')]
    public function test_secretary_submission_only_exposes_president_review(string $channel): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('lsg');
        $secretary = $this->secretaryFor($organization, $president);
        $event = $this->createSubmittableEvent($organization, $president);
        $adviser = OrganizationOfficer::where('position_key', 'adviser')->sole()->user;
        $dean = AdminAssignment::where('role_name', 'College Dean')->sole()->user;
        $workflow = app(ProposalWorkflowService::class);
        $workflow->ensureDefaultPublishedTemplate();
        $this->assertSame('organization_head', $workflow->previewOrganizerRoute($event, $secretary)[0]['role_key']);
        $this->assertFalse($workflow->previewOrganizerRoute($event, $secretary)[0]['not_required']);
        $this->assertTrue($workflow->previewOrganizerRoute($event, $president)[0]['approved_on_submission']);

        match ($channel) {
            'web' => $this->actingAs($secretary)->post(route('dashboard.events.submit', $event))->assertRedirect()->assertSessionHasNoErrors(),
            'livewire' => Livewire::actingAs($secretary)->test(EventProposalWorkflow::class, ['eventId' => $event->id])
                ->assertSee('Submit to President')->call('submitProposal')->assertSet('errorNotice', null),
            'api' => $this->submitThroughApi($event, $secretary),
        };

        $event->refresh();
        $this->assertSame($president->id, $event->proponent_user_id);
        $this->assertSame($secretary->id, $event->organizerParticipationScope->submitted_by);
        $this->assertSame($secretary->id, $event->workflowRun->started_by);
        $tasks = $event->workflowRun->tasks()->get()->keyBy('assigned_role');
        $head = $tasks['organization_head'];
        $this->assertSame([$head->id], $tasks->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->pluck('id')->values()->all());
        $this->assertSame($president->id, $head->assigned_user_id);
        $this->assertSame([$head->id], $this->taskNotifications($president));
        $service = app(ProposalWorkflowTaskService::class);

        foreach ($tasks->where('status', ProposalWorkflowTask::STATUS_BLOCKED) as $task) {
            $this->assertNotContains($task->id, $this->taskNotifications($task->assignedUser));
            $this->assertFalse($service->inboxFor($task->assignedUser)->getCollection()->where('status', 'available')->contains('id', $task->id));
        }
        try {
            $service->decide($tasks['college_dean'], $dean, 'approved');
            $this->fail('The skipped Chair must carry the prerequisite chain through to President endorsement.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        try {
            $service->decide($head, $president, 'not_required');
            $this->fail('A reviewer cannot exempt the President endorsement.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('decision', $exception->errors());
        }

        $service->decide($head, $president, 'approved');
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $tasks['adviser']->fresh()->status);
        $this->assertContains($tasks['adviser']->id, $this->taskNotifications($adviser));
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $tasks['college_dean']->fresh()->status);
        $this->assertSame([], $this->taskNotifications($dean));
        $service->decide($tasks['adviser']->fresh(), $adviser, 'approved');
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $tasks['college_dean']->fresh()->status);
    }

    public static function endorsementResubmissions(): array
    {
        return [
            'President to Secretary' => [true, false],
            'Secretary to President' => [false, false],
            'legacy President to Secretary' => [true, true],
            'legacy Secretary to President' => [false, true],
        ];
    }

    #[DataProvider('endorsementResubmissions')]
    public function test_resubmission_recalculates_endorsement_and_holds_open_reviews(bool $firstIsPresident, bool $legacy): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('lsg');
        $secretary = $this->secretaryFor($organization, $president);
        $first = $firstIsPresident ? $president : $secretary;
        $second = $firstIsPresident ? $secretary : $president;
        $permit = app(EventPermitService::class);
        $event = $permit->submit($this->createSubmittableEvent($organization, $first), $first);
        $run = $event->workflowRun;
        $tasks = $run->tasks()->get()->keyBy('assigned_role');
        $service = app(ProposalWorkflowTaskService::class);
        $returned = $firstIsPresident ? $tasks['adviser'] : $tasks['organization_head'];
        $service->decide($returned, $returned->assignedUser, 'revision_requested', 'Update venue details.', ['type' => 'packet_section', 'key' => 'venue']);
        if ($legacy) {
            $run->revisionCycles()->delete();
        }
        $this->travel(2)->seconds();
        $event->canonicalPpaPacket()->update(['location_details' => 'New venue details']);
        $organization->update(['type' => 'administrative_office']);
        $head = $tasks['organization_head'];
        $returns = $this->taskNotifications($tasks['adviser']->assignedUser);

        $headApprover = $president;
        if ($firstIsPresident && ! $legacy) {
            $headApprover = $this->replacePresident($president);
        }

        $resubmitted = $permit->submit($event->fresh(), $second, legacyReturnedTasksAddressed: $legacy);
        $this->assertSame($run->id, $resubmitted->workflowRun->id);
        $this->assertSame('lsg', $resubmitted->workflowRun->metadata['organization_type']);
        $this->assertSame($second->id, $resubmitted->organizerParticipationScope->submitted_by);
        $this->assertSame(ProposalWorkflowTask::STATUS_NOT_REQUIRED, $tasks['dept_chair']->fresh()->status);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $tasks['college_dean']->fresh()->status);

        if ($firstIsPresident) {
            $this->assertSame([$head->id], $run->tasks()->where('status', 'available')->pluck('id')->all());
            $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $tasks['chief_security']->fresh()->status);
            $this->assertSame($returns, $this->taskNotifications($tasks['adviser']->assignedUser));
            $this->assertNull(data_get($run->fresh()->metadata, 'president_submission_trail_id'));
            $this->assertSame($first->id, $head->approvalTrails()->sole()->actor_id);
            $this->assertSame($headApprover->id, $head->fresh()->assigned_user_id);
            $service->decide($head->fresh(), $headApprover, 'approved');
        } else {
            $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $head->fresh()->status);
            $trail = $head->approvalTrails()->where('decision', 'approved')->sole();
            $this->assertSame($president->id, $trail->actor_id);
            $this->assertSame($trail->id, $run->fresh()->metadata['president_submission_trail_id']);
        }
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $tasks['adviser']->fresh()->status);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $tasks['college_dean']->fresh()->status);
    }

    public static function venueAmendmentEndorsements(): array
    {
        return ['President submission' => [true], 'President review decision' => [false]];
    }

    public function test_secretary_resubmits_a_workspace_revision_to_the_president_first(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('lsg');
        $secretary = $this->secretaryFor($organization, $president);
        $event = app(EventPermitService::class)->submit($this->createSubmittableEvent($organization, $president), $president);
        $run = $event->workflowRun;
        $tasks = $run->tasks()->get()->keyBy('assigned_role');
        $adviser = $tasks['adviser'];
        app(ProposalWorkflowTaskService::class)->decide(
            $adviser,
            $adviser->assignedUser,
            ProposalWorkflowTask::DECISION_REVISION_REQUESTED,
            'Clarify the funding source.',
            ['type' => 'packet_section', 'key' => 'budget'],
        );
        $item = $run->revisionCycles()->sole()->items()->sole();
        $editor = route('dashboard.proposal-drafts.edit', $event);

        // The editor link lives on the event page (docs/ux P3-01); the list row links there.
        $this->actingAs($secretary)
            ->get(route('dashboard.events', ['status' => Event::STATUS_REVISION_REQUESTED]))
            ->assertOk()
            ->assertSee('href="'.route('dashboard.events.show', $event).'"', false);
        // Revise opens the editor at the returned section, so the link carries a query string.
        $this->get(route('dashboard.events.show', $event))
            ->assertOk()
            ->assertSee($editor, false)
            ->assertSeeText('Revise');
        $this->get(route('dashboard.events', ['modal' => 'proposal-edit', 'event' => $event]))
            ->assertRedirect($editor);
        $this->get($editor)
            ->assertOk()
            ->assertSeeText($adviser->assignedUser->name)
            ->assertSeeText('Clarify the funding source.')
            ->assertSeeText('Budget and funding')
            ->assertSee('href="?section=4#budget-heading"', false)
            ->assertSee('name="revision_responses['.$item->id.']"', false);

        $responses = ['revision_responses' => [$item->id => 'Identified the funding account.']];
        $this->from($editor)
            ->post(route('dashboard.events.submit', $event), $responses)
            ->assertRedirect($editor)
            ->assertSessionHas('error', 'Edit the returned proposal before resubmitting the approval task.')
            ->assertSessionHasInput('revision_responses.'.$item->id, 'Identified the funding account.');
        $this->assertSame(Event::STATUS_REVISION_REQUESTED, $event->fresh()->status);

        $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'canonical_packet' => [
                'source_of_fund' => 'Student Development Account',
                'budget_cost' => 1750,
                'budget_breakdown' => [['item' => 'Workshop materials', 'amount' => 1750]],
            ],
        ])->assertOk()
            ->assertJsonPath('packet.source_of_fund', 'Student Development Account')
            ->assertJsonPath('packet.budget_breakdown.0.item', 'Workshop materials');
        $this->assertEquals(1750, $event->canonicalPpaPacket()->sole()->budget_breakdown[0]['amount']);

        $this->from($editor)
            ->post(route('dashboard.events.submit', $event), $responses)
            ->assertRedirect(route('dashboard.events.checklist', $event))
            ->assertSessionHasNoErrors();
        $this->assertSame(Event::STATUS_SUBMITTED, $event->fresh()->status);
        $this->assertSame('Identified the funding account.', $item->fresh()->organizer_response);
        $this->assertSame([$tasks['organization_head']->id], $run->tasks()->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)->pluck('id')->all());
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $adviser->fresh()->status);
    }

    #[DataProvider('venueAmendmentEndorsements')]
    public function test_secretary_venue_amendment_keeps_endorsement_after_president_is_replaced(bool $presidentSubmitted): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $secretary = $this->secretaryFor($organization, $president);
        $submitter = $presidentSubmitted ? $president : $secretary;
        $permit = app(EventPermitService::class);
        $event = $this->createSubmittableEvent($organization, $submitter);
        EventEvaluationForm::createForEvent($event, $submitter, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $event = $permit->submit($event, $submitter);
        if (! $presidentSubmitted) {
            $this->approveByRole($event, 'organization_head');
        }
        foreach (['adviser', 'chief_security', 'venue_custodian', 'osa'] as $role) {
            $this->approveByRole($event, $role);
        }
        $this->assertSame(1, $event->fresh()->permit_version);
        $head = $event->workflowRun->tasks()->where('assigned_role', 'organization_head')->sole();
        $before = $head->getAttributes();
        $this->replacePresident($president);

        $event = $permit->beginVenueAmendment($event->fresh(), $secretary, 'Move the event online.');
        $this->travel(2)->seconds();
        $location = ['location_type' => 'online', 'venue_id' => null, 'location_details' => 'Remote meeting'];
        $event->update($location);
        $event->canonicalPpaPacket()->update($location);
        $event = $permit->submit($event->fresh(), $secretary);
        $this->assertSame($secretary->id, $event->organizerParticipationScope->submitted_by);
        foreach (['chief_security', 'osa'] as $role) {
            $this->approveByRole($event, $role);
        }

        $this->assertSame(2, $event->fresh()->permit_version);
        $this->assertSame($before, $head->fresh()->getAttributes());
        $this->assertSame($president->id, $head->approvalTrails()->sole()->actor_id);
        $this->assertSame($secretary->name, $event->fresh()->currentPermitVersion->proposal_snapshot['submitted_by_name']);
    }

    public function test_permit_accepts_the_legacy_president_submission_trail(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $secretary = $this->secretaryFor($organization, $president);
        $event = $this->createSubmittableEvent($organization, $secretary);
        EventEvaluationForm::createForEvent($event, $secretary, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $event = app(EventPermitService::class)->submit($event, $secretary);
        $run = $event->workflowRun;
        $head = $run->tasks()->where('assigned_role', 'organization_head')->sole();

        // Seed the historical task and trail shape before exercising the live permit gate.
        $evidence = [
            'reason' => ProposalProcessStep::SUBMITTED_BY_ORGANIZATION_HEAD,
            'triggered_by' => $president->id,
            'recorded_at' => $run->submitted_at->toIso8601String(),
            'organization_type' => 'usg',
            'president_assignment' => $head->metadata['assignment'],
        ];
        $head->update([
            'status' => ProposalWorkflowTask::STATUS_NOT_REQUIRED,
            'decision' => ProposalWorkflowTask::DECISION_NOT_REQUIRED,
            'assigned_user_id' => null,
            'available_at' => null,
            'completed_at' => $run->submitted_at,
            'metadata' => ['system_not_required' => true] + $evidence,
        ]);
        $trail = $head->approvalTrails()->create([
            'proposal_id' => $event->id,
            'workflow_run_id' => $run->id,
            'actor_id' => $president->id,
            'decision' => ProposalWorkflowTask::DECISION_NOT_REQUIRED,
            'reference_id' => 'AT-legacy-president-submission',
            'previous_status' => ProposalWorkflowTask::STATUS_AVAILABLE,
            'resulting_status' => ProposalWorkflowTask::STATUS_NOT_REQUIRED,
            'assigned_role' => 'organization_head',
            'assigned_scope' => 'organization',
            'decided_at' => $run->submitted_at,
            'metadata' => ['actor_kind' => 'system'] + $evidence,
        ]);
        $run->update(['metadata' => ['president_submission_trail_id' => $trail->id] + $run->metadata]);
        $event->organizerParticipationScope->update(['submitted_by' => $president->id]);
        $run->tasks()->where('assigned_role', 'adviser')->update(['status' => ProposalWorkflowTask::STATUS_AVAILABLE]);

        foreach (['adviser', 'chief_security', 'venue_custodian', 'osa'] as $role) {
            $this->approveByRole($event, $role);
        }
        $this->assertSame(1, $event->fresh()->permit_version);
        $this->assertSame(ProposalWorkflowTask::DECISION_NOT_REQUIRED, $trail->fresh()->decision);
        $this->assertSame($trail->id, $run->fresh()->metadata['president_submission_trail_id']);
    }

    public function test_forged_president_submission_metadata_cannot_issue_a_permit(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $secretary = $this->secretaryFor($organization, $president);
        $event = $this->createSubmittableEvent($organization, $secretary);
        EventEvaluationForm::createForEvent($event, $secretary, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $event = app(EventPermitService::class)->submit($event, $secretary);
        $head = $event->workflowRun->tasks()->where('assigned_role', 'organization_head')->sole();
        $head->update([
            'status' => ProposalWorkflowTask::STATUS_NOT_REQUIRED,
            'metadata' => $head->metadata + [
                'system_not_required' => true,
                'reason' => ProposalProcessStep::SUBMITTED_BY_ORGANIZATION_HEAD,
                'triggered_by' => $president->id,
                'president_assignment' => $head->metadata['assignment'],
            ],
        ]);
        // Emulate an improperly opened downstream review with every other required task satisfied.
        $event->workflowRun->tasks()->where('assigned_role', '!=', 'organization_head')
            ->update(['status' => ProposalWorkflowTask::STATUS_APPROVED]);
        $event->workflowRun->tasks()->where('assigned_role', 'osa')->update(['status' => ProposalWorkflowTask::STATUS_AVAILABLE]);
        try {
            $this->approveByRole($event, 'osa');
            $this->fail('Forged task state must not unlock the permit.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Digital Permit is locked', $exception->getMessage());
        }
        $this->assertSame(0, $event->fresh()->permit_version);
        $this->assertSame(0, $head->approvalTrails()->count());
    }

    public function test_president_can_return_or_reject_before_any_other_reviewer_gets_work(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('lsg');
        $secretary = $this->secretaryFor($organization, $president);
        $permit = app(EventPermitService::class);
        $service = app(ProposalWorkflowTaskService::class);
        foreach (['revision_requested', 'rejected'] as $decision) {
            $event = $permit->submit($this->createSubmittableEvent($organization, $secretary), $secretary);
            $head = $event->workflowRun->tasks()->where('assigned_role', 'organization_head')->sole();
            $service->decide($head, $president, $decision, 'Proponent section needs corrections.', ['type' => 'packet_section', 'key' => 'proponent']);
            $this->assertSame($decision, $event->fresh()->status);
            $this->assertSame(0, $event->workflowRun->tasks()->where('status', 'available')->count());
            foreach ($event->workflowRun->tasks()->where('status', 'blocked')->with('assignedUser')->get() as $task) {
                $this->assertNotContains($task->id, $this->taskNotifications($task->assignedUser));
                $this->assertFalse($service->inboxFor($task->assignedUser)->getCollection()->where('status', 'available')->contains('id', $task->id));
            }
        }
    }

    public function test_paused_custodian_reassignment_cannot_bypass_endorsement_through_skipped_prerequisites(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('lsg');
        $secretary = $this->secretaryFor($organization, $president);
        $workflow = app(ProposalWorkflowService::class);
        $management = app(ProposalProcessTemplateManagementService::class);
        $osa = User::role('Super Admin (OSA)')->sole();
        $version = $management->createDraftFrom($workflow->ensureDefaultPublishedTemplate(), $osa);
        $steps = $version->steps()->get()->keyBy(fn ($step) => $step->condition_config['assigned_role']);
        $steps['dept_chair']->dependencies()->delete();
        $steps['dept_chair']->dependencies()->create(['prerequisite_step_id' => $steps['organization_head']->id]);
        $steps['chief_security']->dependencies()->delete();
        $steps['chief_security']->update(['condition_config' => $steps['chief_security']->condition_config + ['organization_types' => ['society']]]);
        $steps['chief_security']->dependencies()->create(['prerequisite_step_id' => $steps['dept_chair']->id]);
        $management->publish($version, $osa);

        $event = app(EventPermitService::class)->submit($this->createSubmittableEvent($organization, $president), $secretary);
        $custodian = $event->workflowRun->tasks()->where('assigned_role', 'venue_custodian')->sole();
        $oldAssignment = $event->venue->custodianAssignments()->sole();
        $oldAssignment->update(['term_end' => today()->subDay()]);
        $replacement = User::factory()->create();
        $assignment = app(AdminAssignmentService::class)->createAssignment($replacement, 'Venue Custodian', null, null, '2026-2027', null, null, 'Custodian', $osa, false);
        $event->venue->custodianAssignments()->attach($assignment);

        $service = app(ProposalWorkflowTaskService::class);
        $this->assertFalse($service->userCanViewTask($custodian->assignedUser, $custodian));
        $this->assertSame(ProposalWorkflowTask::STATUS_PAUSED, $custodian->fresh()->status);
        $service->reassign($custodian->fresh(), $replacement, $osa, 'The former custodian assignment expired.');
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $custodian->fresh()->status);
        $this->assertSame([], $this->taskNotifications($replacement));
        $this->approveByRole($event, 'organization_head');
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $custodian->fresh()->status);
        $this->assertSame([$custodian->id], $this->taskNotifications($replacement));
    }

    public function test_proponent_is_the_verified_officer_who_started_the_draft(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $secretary = $this->secretaryFor($organization, $president);
        $forgery = [
            'canonical_packet' => [
                'proponent_name' => 'Invented Proponent',
                'proponent_email' => 'ignored malformed identity',
                'proponent_position' => 'Vice President',
                'proponent_contact_number' => '09170009999',
            ],
        ];

        $this->actingAs($president)->post(route('dashboard.proposal-drafts.start'))->assertRedirect();
        $web = Event::query()->sole();
        $this->actingAs($secretary)->patch(route('dashboard.proposal-drafts.save', $web), $forgery)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($president->id, $web->proponent_user_id);
        $this->assertSame($president->id, $web->fresh()->canonicalPpaPacket->prepared_by_user_id);
        $this->assertSame('President', $web->fresh()->canonicalPpaPacket->proponent_position);
        $this->assertSame($president->email, $web->fresh()->canonicalPpaPacket->proponent_email);
        $this->get(route('dashboard.proposal-drafts.edit', $web))->assertOk()
            ->assertSee($president->name)->assertSee($president->email)->assertDontSee('Invented Proponent');

        Sanctum::actingAs($secretary);
        $id = $this->postJson('/api/v1/proposal-drafts')->assertCreated()->json('event.id');
        Sanctum::actingAs($president);
        $this->patchJson("/api/v1/proposal-drafts/{$id}", $forgery)->assertOk()
            ->assertJsonPath('event.canonical_ppa_packet.proponent_name', $secretary->name)
            ->assertJsonPath('event.canonical_ppa_packet.proponent_position', 'Secretary')
            ->assertJsonPath('event.canonical_ppa_packet.proponent_email', $secretary->email)
            ->assertJsonPath('event.canonical_ppa_packet.proponent_contact_number', '09170009999')
            ->assertJsonPath('event.canonical_ppa_packet.prepared_by_user_id', $secretary->id);
        $this->assertSame($secretary->id, Event::findOrFail($id)->proponent_user_id);

        // Completing the draft fixture leaves its actual creator and proponent in place.
        $event = $this->createSubmittableEvent($organization, $secretary);
        $this->submitThroughApi($event, $president);
        $this->assertSame($secretary->id, $event->fresh()->proponent_user_id);
        $this->assertSame($president->id, $event->fresh()->organizerParticipationScope->submitted_by);
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $event->fresh()->workflowRun->tasks()->where('assigned_role', 'organization_head')->sole()->status);
    }

    public function test_osa_override_cannot_substitute_for_a_verified_president(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer();
        $osa = User::role('Super Admin (OSA)')->sole();
        $event = $this->createSubmittableEvent($organization, $president);
        OrganizationOfficer::where('position_key', 'president')->update(['status' => OrganizationOfficer::STATUS_REVOKED]);
        $replacement = User::factory()->create(['user_type' => 'student', 'college_id' => $organization->college_id]);
        $this->actingAs($osa)->post(route('dashboard.osa-authority-overrides.store'), [
            'action' => OsaAuthorityOverride::ACTION_GRANT,
            'target_user_id' => $replacement->id,
            'role_name' => 'Society Admin',
            'organization_id' => $organization->id,
            'college_id' => $organization->college_id,
            'school_year_id' => $event->school_year_id,
            'academic_year' => $event->schoolYear->label,
            'term_start' => today()->subDay()->toDateString(),
            'term_end' => today()->addMonth()->toDateString(),
            'position_title' => 'Acting President',
            'is_primary_admin' => false,
            'reason' => 'OSA is restoring proposal drafting access while the roster is corrected.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('osa_authority_overrides', ['target_user_id' => $replacement->id]);

        try {
            app(EventPermitService::class)->submit($event, $replacement->fresh());
            $this->fail('Override-only administrative authority cannot endorse an organizer proposal.');
        } catch (WorkflowAssignmentResolutionException $exception) {
            $this->assertSame('organization_head', $exception->roleKey);
        }
        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertNull($event->workflowRun()->first());
        $this->assertTrue($osa->notifications()->where('data->role_key', 'organization_head')->exists());
    }

    public function test_an_applicable_draft_cannot_bind_a_route_without_a_president_step(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer();
        $workflow = app(ProposalWorkflowService::class);
        $management = app(ProposalProcessTemplateManagementService::class);
        $osa = User::role('Super Admin (OSA)')->sole();
        $version = $management->createDraftFrom($workflow->ensureDefaultPublishedTemplate(), $osa);
        $version->steps()->where('step_key', 'organization_head_endorsement')->sole()->delete();
        $version->update(['status' => 'published', 'published_at' => now()->addMinute()]);
        $event = $this->createSubmittableEvent($organization, $president);
        try {
            app(EventPermitService::class)->submit($event, $president);
            $this->fail('A route with no President task cannot bind.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('President endorsement', $exception->getMessage());
        }

        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertNull($event->workflowRun()->first());
    }

    public function test_combined_migration_rewires_proponent_dependents_and_keeps_existing_runs(): void
    {
        $migration = require database_path('migrations/2026_11_30_000000_publish_organization_endorsement_template_successors.php');
        $migration->up();
        $this->assertSame(0, ProposalProcessTemplateVersion::whereHas('template', fn ($query) => $query->where('name', '!=', 'Standard Participant PPA Workflow'))->count());

        [$organization, $president] = $this->setupOrganizationWithOrganizer();
        $secretary = $this->secretaryFor($organization, $president);
        $event = $this->createSubmittableEvent($organization, $president);
        $workflow = app(ProposalWorkflowService::class);
        $management = app(ProposalProcessTemplateManagementService::class);
        $osa = User::role('Super Admin (OSA)')->sole();
        $source = $management->createDraftFrom($workflow->ensureDefaultPublishedTemplate(), $osa);
        $steps = $source->steps()->get()->keyBy(fn ($step) => $step->condition_config['assigned_role']);
        $steps['chief_security']->dependencies()->delete();
        $steps['college_dean']->dependencies()->delete();
        $head = $steps['organization_head'];
        $head->update(['is_required' => false, 'condition_config' => $head->condition_config + [
            'organization_types' => ['usg'],
            'allow_not_required' => true,
        ]]);
        $proponent = $source->steps()->create([
            'step_key' => 'legacy_proponent',
            'title' => 'Proponent Confirmation',
            'step_type' => 'endorsement',
            'display_order' => 7,
            'condition_config' => ['assigned_role' => 'proponent', 'assigned_scope' => 'organization'],
        ]);
        $proponent->dependencies()->create(['prerequisite_step_id' => $steps['adviser']->id]);
        $steps['osa']->update(['display_order' => 8]);
        $steps['osa']->dependencies()->create(['prerequisite_step_id' => $proponent->id]);
        $source->update(['status' => 'published', 'published_at' => now()]);
        $run = ProposalWorkflowRun::factory()->for($event)->create(['template_version_id' => $source->id]);
        $legacyTask = ProposalWorkflowTask::factory()->for($run, 'workflowRun')->create([
            'process_step_id' => $head->id,
            'assigned_user_id' => $president->id,
            'assigned_role' => 'organization_head',
        ]);
        $participant = $workflow->ensureDefaultPublishedParticipantTemplate();
        $before = $legacyTask->fresh()->getAttributes();

        $migration->up();
        app(OrganizerStepApplicabilityTemplateCutover::class)->apply();
        $migration->up();
        $successor = $source->template->publishedVersion()->firstOrFail();
        $this->assertSame($source->version_number + 1, $successor->version_number);
        $this->assertSame($source->id, $run->fresh()->template_version_id);
        $this->assertSame($before, $legacyTask->fresh()->getAttributes());
        $this->assertFalse($head->fresh()->is_required);
        $this->assertSame(['usg'], $head->fresh()->condition_config['organization_types']);
        $this->assertSame(1, $participant->template->versions()->count());

        $copies = $successor->steps()->with('prerequisiteSteps')->get()->keyBy('step_key');
        $this->assertFalse($copies->has('legacy_proponent'));
        $this->assertTrue($copies[$head->step_key]->is_required);
        $this->assertSame(['assigned_role' => 'organization_head', 'assigned_scope' => 'organization'], $copies[$head->step_key]->condition_config);
        $this->assertTrue($copies[$head->step_key]->prerequisiteSteps->isEmpty());
        $this->assertTrue($copies[$steps['osa']->step_key]->prerequisiteSteps->contains('step_key', $steps['adviser']->step_key));

        $event->update(['status' => Event::STATUS_REVISION_REQUESTED]);
        $run->update(['status' => ProposalWorkflowRun::STATUS_REVISION_REQUESTED]);
        $legacyTask->update(['status' => ProposalWorkflowTask::STATUS_REVISION_REQUESTED, 'decided_at' => now()->subMinute()]);
        $event->canonicalPpaPacket()->update(['location_details' => 'Clarified historic venue']);
        app(EventPermitService::class)->submit($event->fresh(), $president, legacyReturnedTasksAddressed: true);
        $this->assertSame($president->id, $legacyTask->fresh()->assigned_user_id);
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $legacyTask->fresh()->status);
        $this->assertNull($run->fresh()->metadata);

        $bound = $workflow->bindFirstSubmission($this->createSubmittableEvent($organization, $president), $secretary);
        $this->assertSame($successor->id, $bound->template_version_id);
        $this->assertSame([$head->step_key], $bound->tasks()->where('status', 'available')->pluck('step_key')->all());
        $boundHead = $bound->tasks()->where('assigned_role', 'organization_head')->sole();
        app(ProposalWorkflowTaskService::class)->decide($boundHead, $president, 'approved');
        $this->assertEqualsCanonicalizing(
            ['adviser', 'chief_security', 'college_dean'],
            $bound->tasks()->where('status', 'available')->pluck('assigned_role')->all()
        );
    }

    public function test_cutover_keeps_the_order_around_a_president_step_that_was_mid_route(): void
    {
        [$version] = $this->publishedRoute(['adviser', 'organization_head', 'college_dean', 'venue_custodian', 'osa']);

        app(OrganizerStepApplicabilityTemplateCutover::class)->apply();

        $copies = $version->template->publishedVersion()->firstOrFail()->steps()->with('prerequisiteSteps')->get()->keyBy('step_key');
        $this->assertTrue($copies['organization_head_step']->prerequisiteSteps->isEmpty());
        $this->assertSame(['organization_head_step'], $copies['adviser_step']->prerequisiteSteps->pluck('step_key')->all());
        $this->assertContains('adviser_step', $copies['college_dean_step']->prerequisiteSteps->pluck('step_key')->all());
    }

    public function test_hr_event_on_a_shared_template_does_not_gain_a_president_review(): void
    {
        [$organization, $actor] = $this->setupOrganizationWithOrganizer('usg');
        $this->publishedRoute(['chief_security', 'venue_custodian', 'osa'], 2000);
        app(OrganizerStepApplicabilityTemplateCutover::class)->apply();

        $event = $this->createSubmittableEvent($organization, $actor);
        OrganizationOfficer::query()->delete();
        $organization->update(['type' => 'hr_unit']);
        $event->update(['event_domain' => 'hr', 'status' => Event::STATUS_SUBMITTED]);
        EventEvaluationForm::createForEvent($event, $actor, EvaluationQuestions::defaultSchema(), 'Evaluation');

        $run = app(ProposalWorkflowService::class)->bindFirstSubmission($event->fresh(), $actor);
        $tasks = $run->tasks()->get()->keyBy('assigned_role');
        $this->assertSame(ProposalWorkflowTask::STATUS_NOT_REQUIRED, $tasks['organization_head']->status);
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $tasks['chief_security']->status);
        $this->approveByRole($event->fresh(), 'chief_security');
        $this->approveByRole($event->fresh(), 'osa');
        $this->assertSame(1, $event->fresh()->permit_version);
    }

    public function test_publishing_any_version_leaves_only_that_version_active(): void
    {
        $management = app(ProposalProcessTemplateManagementService::class);
        $this->setupOrganizationWithOrganizer('usg');
        $osa = User::role('Super Admin (OSA)')->sole();
        $source = app(ProposalWorkflowService::class)->ensureDefaultPublishedTemplate();
        $older = $management->createDraftFrom($source, $osa);
        $newer = $management->createDraftFrom($source, $osa);
        $management->publish($newer, $osa);
        $management->publish($older, $osa);

        $this->assertSame([$older->id], ProposalTemplateApplicabilityRule::where('status', 'active')
            ->whereHas('templateVersion', fn ($query) => $query->where('template_id', $source->template_id))
            ->pluck('template_version_id')->unique()->values()->all());
    }

    public function test_reviews_interrupted_by_a_secretary_resubmission_reopen_after_the_president(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $secretary = $this->secretaryFor($organization, $president);
        $this->publishedRoute(['organization_head', 'adviser', 'chief_security', 'venue_custodian', 'osa'], 2000, ['chief_security']);
        $permit = app(EventPermitService::class);
        $event = $this->createSubmittableEvent($organization, $president);
        EventEvaluationForm::createForEvent($event, $president, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $event = $permit->submit($event, $president);
        $tasks = $event->workflowRun->tasks()->get()->keyBy('assigned_role');
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $tasks['chief_security']->status);
        app(ProposalWorkflowTaskService::class)->decide($tasks['adviser'], $tasks['adviser']->assignedUser, 'revision_requested', 'Fix venue.', ['type' => 'packet_section', 'key' => 'venue']);
        $this->travel(2)->seconds();
        $event->canonicalPpaPacket()->update(['location_details' => 'Corrected']);

        $permit->submit($event->fresh(), $secretary);
        $available = fn () => $event->workflowRun->tasks()->where('status', 'available')->pluck('assigned_role')->all();
        $this->assertSame(['organization_head'], $available());
        $this->approveByRole($event->fresh(), 'organization_head');
        $this->assertEqualsCanonicalizing(['adviser', 'chief_security'], $available());
        foreach (['adviser', 'chief_security', 'venue_custodian', 'osa'] as $role) {
            $this->approveByRole($event->fresh(), $role);
        }
        $this->assertSame(1, $event->fresh()->permit_version);
    }

    public function test_a_route_without_a_president_step_is_reported_instead_of_crashing_the_pages(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $this->publishedRoute(['adviser', 'venue_custodian', 'osa'], 2000);
        $event = $this->createSubmittableEvent($organization, $president);

        $this->actingAs($president);
        Livewire::test(EventProposalWorkflow::class, ['eventId' => $event->id])->assertOk();
        $this->get(route('dashboard.events.checklist', $event))->assertOk();
        $this->post(route('dashboard.events.submit', $event))->assertRedirect();
        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertNull($event->fresh()->workflowRun);
    }

    public function test_endorsement_guards_hold_when_the_bound_steps_are_tampered_with(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $event = app(EventPermitService::class)->submit($this->createSubmittableEvent($organization, $president), $this->secretaryFor($organization, $president));
        $tasks = $event->workflowRun->tasks()->get()->keyBy('assigned_role');
        $headStepId = $tasks['organization_head']->process_step_id;
        DB::table('proposal_process_steps')->where('id', $headStepId)->update(['condition_config' => json_encode([
            'assigned_role' => 'organization_head', 'assigned_scope' => 'organization', 'allow_not_required' => true,
        ])]);
        DB::table('proposal_process_step_dependencies')->where('step_id', $tasks['chief_security']->process_step_id)->delete();

        $run = $event->workflowRun->fresh();
        $this->assertTrue($run->organizationEndorsementIsPending($run->tasks()->get()->keyBy('process_step_id')));
        $open = new \ReflectionMethod(ProposalWorkflowService::class, 'openReactivatedTasks');
        $open->invoke(app(ProposalWorkflowService::class), $run, $run->tasks()->with('processStep.dependencies')->get(), collect(), now());
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $tasks['chief_security']->fresh()->status);

        $this->expectException(ValidationException::class);
        app(ProposalWorkflowTaskService::class)->decide($tasks['organization_head']->fresh(), $president, 'not_required', 'Skip it.');
    }

    public function test_legacy_secretary_resubmission_closes_reviews_that_were_still_open(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $secretary = $this->secretaryFor($organization, $president);
        $this->publishedRoute(['organization_head', 'adviser', 'chief_security', 'venue_custodian', 'osa'], 2000, ['chief_security']);
        $permit = app(EventPermitService::class);
        $event = $permit->submit($this->createSubmittableEvent($organization, $president), $president);
        $adviser = $event->workflowRun->tasks()->where('assigned_role', 'adviser')->sole();
        app(ProposalWorkflowTaskService::class)->decide($adviser, $adviser->assignedUser, 'revision_requested', 'Fix venue.', ['type' => 'packet_section', 'key' => 'venue']);
        $event->workflowRun->revisionCycles()->delete();
        $this->travel(2)->seconds();
        $event->canonicalPpaPacket()->update(['location_details' => 'Corrected']);

        $permit->submit($event->fresh(), $secretary, legacyReturnedTasksAddressed: true);
        $this->assertSame(['organization_head'], $event->workflowRun->tasks()->where('status', 'available')->pluck('assigned_role')->all());
    }

    public function test_reviewers_cannot_see_a_submission_until_the_president_endorses_it(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer();
        $secretary = $this->secretaryFor($organization, $president);
        $permit = app(EventPermitService::class);
        $service = app(ProposalWorkflowTaskService::class);
        $event = $permit->submit($this->createSubmittableEvent($organization, $secretary), $secretary);
        $tasks = $event->workflowRun->tasks()->get()->keyBy('assigned_role');
        $reviewers = $tasks->reject(fn ($task): bool => in_array($task->assigned_role, ['organization_head', 'osa'], true));
        $this->assertCount(5, $reviewers);
        Role::findOrCreate('Faculty', 'web');
        $reviewers->each(fn ($task) => $task->assignedUser->assignRole('Faculty'));

        $assertVisibility = function (bool $visible, $tasks) use ($event, $service): void {
            foreach ($tasks as $role => $task) {
                $user = $task->assignedUser->fresh();
                $status = $visible ? 200 : 403;
                $this->assertSame($visible, $service->inboxFor($user)->getCollection()->contains('id', $task->id), "inbox: {$role}");
                $this->actingAs($user);
                $this->assertSame($status, $this->get(route('dashboard.workflow-tasks.show', $task))->status(), "task: {$role}");
                foreach (['proposal-preview', 'permit-preview', 'checklist', 'proposal-document'] as $page) {
                    $this->assertSame($status, $this->get(route('dashboard.events.'.$page, $event))->getStatusCode(), "{$page}: {$role}");
                }
                $this->assertSame($visible ? 404 : 403, $this->get(route('dashboard.events.venue-evidence', $event))->getStatusCode(), "venue-evidence: {$role}");
            }
        };

        $assertVisibility(false, $reviewers);
        $osa = $tasks['osa']->assignedUser;
        $this->assertFalse($service->inboxFor($osa)->getCollection()->contains('id', $tasks['osa']->id));
        $this->actingAs($osa)->get(route('dashboard.workflow-tasks.show', $tasks['organization_head']))->assertOk();

        $this->approveByRole($event, 'organization_head');
        $assertVisibility(true, $reviewers);

        $service->decide($tasks['adviser']->fresh(), $tasks['adviser']->assignedUser, 'revision_requested', 'Fix venue.', ['type' => 'packet_section', 'key' => 'venue']);
        $this->travel(2)->seconds();
        $event->canonicalPpaPacket()->update(['location_details' => 'Corrected']);
        $permit->submit($event->fresh(), $secretary);
        $assertVisibility(false, $reviewers);
        $this->approveByRole($event->fresh(), 'organization_head');
        $assertVisibility(true, $reviewers);
    }

    public function test_security_loses_an_open_task_when_the_appointment_is_revoked(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $draft = $this->createSubmittableEvent($organization, $president);
        $osa = User::role('Super Admin (OSA)')->sole();
        $security = User::factory()->create()->assignRole('Faculty');
        $assignments = app(AdminAssignmentService::class);
        $appointment = $assignments->appointInstitutional($security, 'Chief Security', $draft->schoolYear, null, $osa);

        $event = app(EventPermitService::class)->submit($draft, $president);
        $this->approveByRole($event, 'adviser');
        $task = $event->workflowRun->tasks()->where('assigned_role', 'chief_security')->sole();
        $this->assertSame($security->id, $task->assigned_user_id);
        $this->actingAs($security)->get(route('dashboard.workflow-tasks.show', $task))->assertOk();

        $assignments->revokeInstitutional($appointment, $osa, 'Appointment revoked.');
        $this->get(route('dashboard.workflow-tasks.show', $task))->assertForbidden();
    }

    public function test_a_president_rejection_keeps_the_submission_hidden_from_reviewers(): void
    {
        [$organization, $president] = $this->setupOrganizationWithOrganizer('usg');
        $event = app(EventPermitService::class)->submit($this->createSubmittableEvent($organization, $president), $this->secretaryFor($organization, $president));
        $tasks = $event->workflowRun->tasks()->get()->keyBy('assigned_role');
        app(ProposalWorkflowTaskService::class)->decide($tasks['organization_head'], $president, 'rejected', 'Not ready.');
        Role::findOrCreate('Faculty', 'web');
        $tasks['adviser']->assignedUser->assignRole('Faculty');

        $this->actingAs($tasks['adviser']->assignedUser);
        $this->get(route('dashboard.workflow-tasks.show', $tasks['adviser']))->assertForbidden();
        $this->get(route('dashboard.events.proposal-preview', $event))->assertForbidden();
    }

    /** @return array{ProposalProcessTemplateVersion} */
    private function publishedRoute(array $roles, int $priority = 1000, array $afterFirst = []): array
    {
        $version = ProposalProcessTemplate::create(['name' => 'Custom route', 'status' => 'active'])
            ->versions()->create(['version_number' => 1, 'status' => 'draft']);
        $first = $previous = null;
        foreach ($roles as $index => $role) {
            $step = $version->steps()->create([
                'step_key' => $role.'_step',
                'title' => $role,
                'step_type' => 'approval',
                'display_order' => $index + 1,
                'is_required' => true,
                'is_gate' => in_array($role, ['venue_custodian', 'osa'], true),
                'condition_config' => ['assigned_role' => $role, 'assigned_scope' => 'organization'],
            ]);
            $prerequisite = in_array($role, $afterFirst, true) ? $first : $previous;
            if ($prerequisite) {
                $step->dependencies()->create(['prerequisite_step_id' => $prerequisite->id]);
            }
            $first ??= $step;
            $previous = $step;
        }
        if ($afterFirst !== []) {
            $step->dependencies()->create(['prerequisite_step_id' => $version->steps()->where('step_key', 'adviser_step')->sole()->id]);
        }
        $version->applicabilityRules()->create(['priority' => $priority, 'organizer_role' => null, 'is_default' => false, 'status' => 'active']);
        $version->update(['status' => 'published', 'published_at' => now()]);

        return [$version];
    }

    private function submitThroughApi(Event $event, User $actor): void
    {
        Sanctum::actingAs($actor);
        $this->postJson("/api/v1/events/{$event->id}/submit")->assertOk();
    }

    private function replacePresident(User $president): User
    {
        $officer = OrganizationOfficer::where('position_key', 'president')->where('user_id', $president->id)->sole();
        $officer->update(['status' => OrganizationOfficer::STATUS_REVOKED]);
        $replacement = User::factory()->create();
        OrganizationOfficer::factory()->for($officer->roster, 'roster')->create([
            'user_id' => $replacement->id,
            'position_key' => 'president',
            'status' => OrganizationOfficer::STATUS_ACTIVE,
        ]);

        return $replacement;
    }

    private function secretaryFor(Organization $organization, User $president): User
    {
        $secretary = OrganizationOfficer::where('position_key', 'secretary')->sole()->user;
        app(AdminAssignmentService::class)->createAssignment(
            $secretary, $president->getRoleNames()->first(), $organization, $organization->college,
            SchoolYear::where('status', SchoolYear::STATUS_ACTIVE)->value('label'), null, null, 'Secretary', $president, false,
        );

        return $secretary->fresh();
    }

    private function taskNotifications(User $user): array
    {
        return $user->notifications()->where('type', EventWorkflowNotification::class)->get()
            ->filter(fn ($notice): bool => filled($notice->data['workflow_task_id'] ?? null))
            ->pluck('data.workflow_task_id')->unique()->values()->all();
    }

    private function approveByRole(Event $event, string $role): void
    {
        $task = $event->workflowRun->tasks()->where('assigned_role', $role)->sole();
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $task->status);
        app(ProposalWorkflowTaskService::class)->decide($task, $task->assignedUser, ProposalWorkflowTask::DECISION_APPROVED);
    }

    public function test_custom_template_cutover_publishes_a_successor_without_changing_bound_runs(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer);
        $template = ProposalProcessTemplate::create(['name' => 'Custom cutover', 'status' => 'active']);
        $version = ProposalProcessTemplateVersion::create(['template_id' => $template->id, 'version_number' => 1, 'status' => 'draft']);
        $security = ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'security', 'title' => 'Security', 'step_type' => 'clearance', 'display_order' => 1, 'condition_config' => ['assigned_role' => 'chief_security']]);
        $osa = ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'osa', 'title' => 'OSA', 'step_type' => 'approval', 'display_order' => 2, 'is_gate' => true, 'condition_config' => ['assigned_role' => 'osa']]);
        ProposalProcessStepDependency::create(['step_id' => $osa->id, 'prerequisite_step_id' => $security->id]);
        $rule = ProposalTemplateApplicabilityRule::create(['template_version_id' => $version->id, 'priority' => 100, 'status' => 'active']);
        $version->update(['status' => 'published', 'published_at' => now()]);
        $run = ProposalWorkflowRun::create(['event_id' => $event->id, 'template_version_id' => $version->id, 'status' => 'in_progress', 'started_by' => $organizer->id]);

        $migration = require database_path('migrations/2026_11_24_011751_publish_venue_custodian_template_successors.php');
        $migration->up();

        $successor = $template->versions()->where('version_number', 2)->firstOrFail();
        $this->assertSame('published', $successor->status);
        $this->assertSame($version->id, $run->fresh()->template_version_id);
        $this->assertSame('inactive', $rule->fresh()->status);
        $this->assertCount(2, $version->fresh()->steps);
        $steps = $successor->steps->keyBy('step_key');
        $this->assertTrue($steps['osa']->prerequisiteSteps->contains('id', $steps['venue_custodian_approval']->id));
        $this->assertSame($successor->id, app(ProposalWorkflowService::class)->resolveApplicableTemplateVersion($event)->id);
        $migration->up();
        $this->assertSame(2, $template->versions()->count());
    }

    public function test_co_organizer_draft_uses_its_applicable_successor(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer);
        $event->canonicalPpaPacket->update(['activity_role' => CanonicalPpaPacket::ROLE_CO_ORGANIZER]);
        $template = ProposalProcessTemplate::create(['name' => 'Co-organizer cutover', 'status' => 'active']);
        $version = ProposalProcessTemplateVersion::create(['template_id' => $template->id, 'version_number' => 1, 'status' => 'draft']);
        ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'osa', 'title' => 'OSA', 'step_type' => 'approval', 'display_order' => 1, 'is_gate' => true, 'condition_config' => ['assigned_role' => 'osa']]);
        ProposalTemplateApplicabilityRule::create(['template_version_id' => $version->id, 'organizer_role' => 'co_organizer', 'priority' => 100, 'status' => 'active']);
        $version->update(['status' => 'published', 'published_at' => now()]);

        app(VenueCustodianTemplateCutover::class)->apply();

        $event->unsetRelation('canonicalPpaPacket');
        $successor = $template->versions()->where('version_number', 2)->firstOrFail();
        $this->assertSame($successor->id, app(ProposalWorkflowService::class)->resolveApplicableTemplateVersion($event)->id);
    }

    public function test_default_template_respects_organizer_role_and_co_organizer_falls_back_to_organizer(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer);
        $organizerTemplate = ProposalProcessTemplate::create(['name' => 'Organizer default', 'status' => 'active']);
        $organizerVersion = ProposalProcessTemplateVersion::create(['template_id' => $organizerTemplate->id, 'version_number' => 1, 'status' => 'draft']);
        ProposalTemplateApplicabilityRule::create(['template_version_id' => $organizerVersion->id, 'organizer_role' => 'organizer', 'is_default' => true, 'priority' => 1, 'status' => 'active']);
        $organizerVersion->update(['status' => 'published', 'published_at' => now()]);
        $coTemplate = ProposalProcessTemplate::create(['name' => 'Co-organizer default', 'status' => 'active']);
        $coVersion = ProposalProcessTemplateVersion::create(['template_id' => $coTemplate->id, 'version_number' => 1, 'status' => 'draft']);
        $coRule = ProposalTemplateApplicabilityRule::create(['template_version_id' => $coVersion->id, 'organizer_role' => 'co_organizer', 'is_default' => true, 'priority' => 10, 'status' => 'active']);
        $coVersion->update(['status' => 'published', 'published_at' => now()]);
        $otherTemplate = ProposalProcessTemplate::create(['name' => 'Off-campus default', 'status' => 'active']);
        $otherVersion = ProposalProcessTemplateVersion::create(['template_id' => $otherTemplate->id, 'version_number' => 1, 'status' => 'draft']);
        ProposalTemplateApplicabilityRule::create(['template_version_id' => $otherVersion->id, 'organizer_role' => 'organizer', 'location_type' => 'off-campus', 'is_default' => true, 'priority' => 100, 'status' => 'active']);
        $otherVersion->update(['status' => 'published', 'published_at' => now()]);
        $resolver = app(ProposalWorkflowService::class);

        $this->assertSame($organizerVersion->id, $resolver->resolveApplicableTemplateVersion($event)->id);
        $event->canonicalPpaPacket->update(['activity_role' => CanonicalPpaPacket::ROLE_CO_ORGANIZER]);
        $event->unsetRelation('canonicalPpaPacket');
        $this->assertSame($coVersion->id, $resolver->resolveApplicableTemplateVersion($event)->id);
        $coRule->update(['status' => 'inactive']);
        $this->assertSame($organizerVersion->id, $resolver->resolveApplicableTemplateVersion($event)->id);
    }

    public function test_cutover_handles_role_aliases_and_a_conflicting_gate_key(): void
    {
        $template = ProposalProcessTemplate::create(['name' => 'Alias cutover', 'status' => 'active']);
        $version = ProposalProcessTemplateVersion::create(['template_id' => $template->id, 'version_number' => 1, 'status' => 'draft']);
        ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'venue_custodian_approval', 'title' => 'Other step', 'step_type' => 'approval', 'display_order' => 1]);
        ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'security', 'title' => 'Security', 'step_type' => 'clearance', 'display_order' => 3, 'condition_config' => ['assigned_role' => 'Chief Security']]);
        ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'osa', 'title' => 'OSA', 'step_type' => 'approval', 'display_order' => 2, 'is_gate' => true, 'condition_config' => ['assigned_role' => 'OSA']]);
        ProposalTemplateApplicabilityRule::create(['template_version_id' => $version->id, 'status' => 'active']);
        $version->update(['status' => 'published', 'published_at' => now()]);

        app(VenueCustodianTemplateCutover::class)->apply();

        $steps = $template->versions()->where('version_number', 2)->firstOrFail()->steps->keyBy('step_key');
        $gate = $steps['venue_custodian_approval_2'];
        $this->assertTrue($gate->prerequisiteSteps->contains('id', $steps['security']->id));
        $this->assertLessThan($gate->display_order, $steps['security']->display_order);
        $this->assertLessThan($steps['osa']->display_order, $gate->display_order);
    }

    public function test_standard_template_requires_custodian_review_between_security_and_osa(): void
    {
        $version = app(ProposalWorkflowService::class)->ensureDefaultPublishedTemplate();
        $steps = $version->steps->keyBy('step_key');
        $custodian = $steps->get('venue_custodian_approval');

        $this->assertNotNull($custodian);
        $this->assertTrue($custodian->is_required);
        $this->assertSame('venue_custodian', data_get($custodian->condition_config, 'assigned_role'));
        $this->assertTrue($custodian->prerequisiteSteps->contains('id', $steps['security_clearance']->id));
        $this->assertTrue($steps['osa_review_and_approval']->prerequisiteSteps->contains('id', $custodian->id));
    }

    public function test_online_submission_marks_custodian_review_not_required(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer);
        $event->update(['location_type' => 'online', 'venue_id' => null, 'location_details' => 'Online meeting']);
        $event->canonicalPpaPacket->update(['location_type' => 'online', 'venue_id' => null, 'location_details' => 'Online meeting']);

        app(EventPermitService::class)->submit($event->fresh(), $organizer);

        $task = $event->fresh()->workflowRun->tasks->firstWhere('step_key', 'venue_custodian_approval');
        $this->assertSame(ProposalWorkflowTask::STATUS_NOT_REQUIRED, $task->status);
        $this->assertSame(ProposalWorkflowTask::DECISION_NOT_REQUIRED, $task->decision);
        $this->assertNull($task->assigned_user_id);
        $this->assertSame('system', data_get($task->approvalTrails()->sole()->metadata, 'actor_kind'));
    }

    public function test_standard_submission_remains_draft_until_venue_has_eligible_custodian(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer, false);

        try {
            app(EventPermitService::class)->submit($event, $organizer);
            $this->fail('An unconfigured managed venue must block submission.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Venue Custodian', $exception->getMessage());
        }

        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $custodian = User::factory()->create();
        $assignment = app(AdminAssignmentService::class)->createAssignment($custodian, 'Venue Custodian', null, null, '2026-2027', null, null, 'Custodian', $organizer, false);
        $event->venue->custodianAssignments()->attach($assignment);
        app(EventPermitService::class)->submit($event->fresh(), $organizer);

        $task = $event->fresh()->workflowRun->tasks->firstWhere('step_key', 'venue_custodian_approval');
        $this->assertSame($custodian->id, $task->assigned_user_id);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $task->status);
    }

    public function test_submission_requires_custodian_assigned_to_the_selected_venue(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer, false);
        $template = ProposalProcessTemplate::create(['name' => 'Venue test', 'status' => 'active']);
        $version = ProposalProcessTemplateVersion::create(['template_id' => $template->id, 'version_number' => 1, 'status' => 'draft']);
        $head = $version->steps()->create(OrganizerStepApplicabilityTemplateCutover::headAttributes());
        $custodianStep = ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'custodian', 'title' => 'Venue Custodian', 'step_type' => 'approval', 'display_order' => 2, 'is_required' => true, 'condition_config' => ['assigned_role' => 'venue_custodian', 'assigned_scope' => 'venue', 'allow_unassigned_required' => true]]);
        $osaStep = ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'osa', 'title' => 'OSA', 'step_type' => 'approval', 'display_order' => 3, 'is_gate' => true, 'condition_config' => ['assigned_role' => 'osa']]);
        $custodianStep->dependencies()->create(['prerequisite_step_id' => $head->id]);
        ProposalProcessStepDependency::create(['step_id' => $osaStep->id, 'prerequisite_step_id' => $custodianStep->id]);
        ProposalTemplateApplicabilityRule::create(['template_version_id' => $version->id, 'priority' => 100, 'status' => 'active']);
        $version->update(['status' => 'published', 'published_at' => now()]);
        $custodian = User::factory()->create();
        $assignment = app(AdminAssignmentService::class)->createAssignment($custodian, 'Venue Custodian', null, null, '2026-2027', null, null, 'Custodian', $organizer, false);
        $otherVenue = Venue::factory()->create();
        $otherVenue->custodianAssignments()->attach($assignment);

        try {
            app(EventPermitService::class)->submit($event, $organizer);
            $this->fail('Submission must fail when only another venue has a custodian.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Venue Custodian', $exception->getMessage());
        }
        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertDatabaseCount('proposal_workflow_runs', 0);

        $event->venue->custodianAssignments()->attach($assignment);
        app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $task = $event->fresh()->workflowRun->tasks->firstWhere('step_key', 'custodian');
        $this->assertSame($custodian->id, $task->assigned_user_id);
        $this->assertTrue(app(ProposalWorkflowTaskService::class)->userCanViewTask($custodian, $task));
        $this->actingAs($custodian->fresh())->get(route('dashboard.workflow-tasks.show', $task))->assertOk();
        $this->actingAs($custodian->fresh())->get(route('dashboard.events.proposal-preview', $event))->assertOk();
        $originalVenueId = $event->venue_id;
        $event->update(['venue_id' => $otherVenue->id]);
        $this->actingAs($custodian->fresh())->get(route('dashboard.events.proposal-preview', $event))->assertForbidden();
        $event->update(['venue_id' => $originalVenueId]);
        $this->actingAs($custodian->fresh())->post(route('dashboard.workflow-tasks.decide', $task), [
            'decision' => ProposalWorkflowTask::DECISION_REVISION_REQUESTED,
            'remarks' => 'Update the venue details.',
            'revision_target' => 'packet_section:venue',
        ])->assertSessionHasNoErrors();
        $event->canonicalPpaPacket()->update(['location_details' => 'Updated venue details']);
        $this->actingAs($organizer)->post(route('dashboard.events.submit', $event))->assertSessionHasNoErrors();
        $cycle = $event->fresh()->workflowRun->revisionCycles()->firstOrFail();
        $assignment->update(['term_end' => today()->subDay()]);
        $this->assertFalse(app(ProposalWorkflowTaskService::class)->userCanViewTask($custodian, $task));
        app(ProposalWorkflowTaskService::class)->eligibleReplacements($task);
        $this->assertSame(ProposalWorkflowTask::STATUS_PAUSED, $task->fresh()->status);
        $replacement = User::factory()->create();
        $replacementAssignment = app(AdminAssignmentService::class)->createAssignment($replacement, 'Venue Custodian', null, null, '2026-2027', null, null, 'Custodian', $organizer, false);
        $event->venue->custodianAssignments()->attach($replacementAssignment);
        $osa = User::role('Super Admin (OSA)')->firstOrFail();
        $this->actingAs($osa)->post(route('dashboard.workflow-tasks.reassign', $task), [
            'new_assignee_id' => $replacement->id,
            'reason' => 'Original assignment has expired.',
        ])->assertSessionHasNoErrors();
        $this->assertSame($replacement->id, $task->fresh()->assigned_user_id);
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $task->fresh()->status);
        $this->assertSame($replacement->id, $cycle->fresh()->confirmation_owner_id);
        $this->actingAs($replacement->fresh())->post(route('dashboard.workflow-tasks.decide', $task), [
            'decision' => ProposalWorkflowTask::DECISION_APPROVED,
        ])->assertSessionHasNoErrors();
        $this->assertSame(ProposalRevisionCycle::STATUS_COMPLETED, $cycle->fresh()->status);
        EventEvaluationForm::createForEvent($event->fresh(), $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $osaTask = $event->fresh()->workflowRun->tasks->firstWhere('assigned_role', 'osa');
        $this->actingAs($osa)->post(route('dashboard.workflow-tasks.decide', $osaTask), [
            'decision' => ProposalWorkflowTask::DECISION_APPROVED,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(Event::STATUS_APPROVED, $event->fresh()->status);
        $this->assertSame(1, $event->fresh()->permit_version);
        $this->assertDatabaseHas('workflow_task_assignment_history', ['workflow_task_id' => $task->id, 'new_assignee_id' => $replacement->id]);
    }

    public function test_first_submission_atomically_binds_to_seeded_workflow_run_and_creates_tasks(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer);

        $this->assertSame(Event::STATUS_DRAFT, $event->status);
        $this->assertDatabaseCount('proposal_workflow_runs', 0);
        $this->assertDatabaseCount('proposal_workflow_tasks', 0);

        $submittedEvent = app(EventPermitService::class)->submit($event, $organizer);

        // Assert event status vs workflow run status separation
        $this->assertSame(Event::STATUS_SUBMITTED, $submittedEvent->status);

        $run = ProposalWorkflowRun::where('event_id', $event->id)->first();
        $this->assertNotNull($run);
        $this->assertSame(ProposalWorkflowRun::STATUS_IN_PROGRESS, $run->status);
        $this->assertSame($organizer->id, $run->started_by);

        // Assert tasks were created with expected prerequisite states
        $tasks = $run->tasks()->orderBy('display_order')->get();
        $this->assertCount(7, $tasks);

        $head = $tasks->firstWhere('assigned_role', 'organization_head');
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $head->status);
        $this->assertSame(ProposalWorkflowTask::DECISION_APPROVED, $head->decision);
        $this->assertSame($organizer->id, $head->decided_by);
        $this->assertTrue($head->decided_at->equalTo($run->submitted_at));
        $this->assertTrue($head->completed_at->equalTo($run->submitted_at));
        $trail = $head->approvalTrails()->sole();
        $this->assertSame($organizer->id, $trail->actor_id);
        $this->assertSame('submission', $trail->metadata['actor_kind']);
        $this->assertSame($trail->id, $run->metadata['president_submission_trail_id']);

        // President submission endorses the proposal and opens Adviser review.
        $adviserTask = $tasks->firstWhere('step_key', 'adviser_endorsement');
        $this->assertNotNull($adviserTask);
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $adviserTask->status);
        $this->assertSame(2, $adviserTask->display_order);
        $this->assertSame(ProposalProcessStep::TYPE_ENDORSEMENT, $adviserTask->step_type);
        $this->assertNotNull($adviserTask->available_at);

        // Department Chair Endorsement (blocked by adviser)
        $chairTask = $tasks->firstWhere('step_key', 'dept_chair_endorsement');
        $this->assertNotNull($chairTask);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $chairTask->status);
        $this->assertSame(3, $chairTask->display_order);
        $this->assertSame(ProposalProcessStep::TYPE_ENDORSEMENT, $chairTask->step_type);
        $this->assertNull($chairTask->available_at);

        // College Dean Endorsement (blocked by chair)
        $deanTask = $tasks->firstWhere('step_key', 'college_dean_endorsement');
        $this->assertNotNull($deanTask);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $deanTask->status);
        $this->assertSame(4, $deanTask->display_order);
        $this->assertSame(ProposalProcessStep::TYPE_ENDORSEMENT, $deanTask->step_type);
        $this->assertNull($deanTask->available_at);

        // Security Clearance (blocked by adviser)
        $securityTask = $tasks->firstWhere('step_key', 'security_clearance');
        $this->assertNotNull($securityTask);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $securityTask->status);
        $this->assertSame(5, $securityTask->display_order);
        $this->assertSame(ProposalProcessStep::TYPE_CLEARANCE, $securityTask->step_type);
        $this->assertNull($securityTask->available_at);

        // OSA Review & Approval (blocked by dean & venue clearance)
        $osaTask = $tasks->firstWhere('step_key', 'osa_review_and_approval');
        $this->assertNotNull($osaTask);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $osaTask->status);
        $this->assertSame(7, $osaTask->display_order);
        $this->assertSame(ProposalProcessStep::TYPE_APPROVAL, $osaTask->step_type);
        $this->assertNull($osaTask->available_at);
    }

    public function test_organizer_can_complete_the_draft_to_revision_to_permit_journey(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $venue = Venue::factory()->create(['is_active' => true]);
        $this->configureVenueCustodian($venue, $organizer);

        $this->actingAs($organizer)
            ->post(route('dashboard.proposal-drafts.start'))
            ->assertRedirect();

        $event = Event::sole();

        $this->actingAs($organizer)
            ->get(route('dashboard.proposal-drafts.edit', $event))
            ->assertOk()
            ->assertSee('Basics')
            ->assertSee('Schedule &amp; venue', false)
            ->assertSee('Program &amp; beneficiaries', false)
            ->assertSee('Budget')
            ->assertSee('Evaluation &amp; files', false)
            ->assertSee('Review &amp; submit', false);

        $this->actingAs($organizer)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'title' => 'End-to-end Proposal Journey',
                'proposal_category' => 'activity',
                'location_type' => 'on-campus',
                'venue_id' => $venue->id,
                'start_date' => today()->addMonth()->toDateString(),
                'end_date' => today()->addMonth()->toDateString(),
                'event_days' => [[
                    'date' => today()->addMonth()->toDateString(),
                    'start_time' => '08:00',
                    'end_time' => '17:00',
                    'sessions' => [
                        ['name' => 'Morning workshop', 'start_time' => '08:30', 'end_time' => '11:30'],
                        ['name' => 'Prototype presentation', 'start_time' => '13:00', 'end_time' => '16:30'],
                    ],
                ]],
                'evaluation_questions' => [[
                    'label' => 'How would you rate this activity?',
                    'description' => 'Rate the overall delivery of the activity.',
                    'required' => true,
                ]],
                'canonical_packet' => [
                    'proponent_position' => 'President',
                    'proponent_contact_number' => '09123456789',
                    'implementing_office' => $organization->name,
                    'rationale' => 'Provide students with practical systems development experience.',
                    'general_objective' => 'Build the participants\' systems delivery skills.',
                    'specific_objectives' => ['Deliver a workshop', 'Present completed prototypes'],
                    'methodology' => 'Facilitated workshops and project presentations.',
                    'expected_output' => 'Completed student prototypes and workshop materials.',
                    'beneficiaries' => 'Information systems students',
                    'delegate_count' => 120,
                    'source_of_fund' => 'Student Development Fund',
                    'budget_cost' => 15000,
                    'resolution_number' => 'RES-2026-E2E',
                    'budget_breakdown' => [['item' => 'Workshop materials', 'amount' => 15000]],
                    'major_activities' => ['Workshop', 'Prototype presentation'],
                    'program_activities' => [
                        [
                            'date' => today()->addMonth()->toDateString(),
                            'session_start' => '08:30',
                            'session_end' => '11:30',
                            'start_time' => '08:30',
                            'end_time' => '11:30',
                            'session_name' => 'Morning workshop',
                            'time' => '08:30Ã¢â‚¬â€œ11:30',
                            'activity' => 'Workshop',
                            'person_in_charge' => 'Organizing committee',
                        ],
                        [
                            'date' => today()->addMonth()->toDateString(),
                            'session_start' => '13:00',
                            'session_end' => '16:30',
                            'start_time' => '13:00',
                            'end_time' => '16:30',
                            'session_name' => 'Prototype presentation',
                            'time' => '13:00Ã¢â‚¬â€œ16:30',
                            'activity' => 'Present prototypes',
                            'person_in_charge' => 'Organizing committee',
                        ],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('readiness.submittable', true);

        $event->refresh();
        $this->assertFalse($event->eventDays()->exists());
        $this->actingAs($organizer)
            ->get(route('dashboard.events'))
            ->assertOk()
            ->assertSee('8:00 AM')
            ->assertSee('5:00 PM')
            ->assertSee(route('dashboard.events.show', $event), false);
        $this->get(route('dashboard.events.show', $event))
            ->assertOk()
            ->assertSee(route('dashboard.proposal-drafts.edit', $event), false);
        $this->get(route('dashboard.events.checklist', $event))
            ->assertOk()
            ->assertSee(route('dashboard.proposal-drafts.edit', $event), false);
        $this->actingAs($organizer)
            ->get(route('dashboard.events.proposal-preview', $event))
            ->assertOk()
            ->assertSee('End-to-end Proposal Journey')
            ->assertSee('Morning workshop');

        $this->post(route('dashboard.events.submit', $event))
            ->assertRedirect(route('dashboard.events.checklist', $event));
        $this->actingAs(User::role('Super Admin (OSA)')->firstOrFail())
            ->get(route('dashboard.events.show', $event))
            ->assertOk()
            // The View Details modal retired in docs/ux P3-01; its facts are the event page's Proposal section.
            ->assertSeeText('Student Development Fund')
            ->assertSeeText('PHP 15,000.00')
            ->assertSeeText('Information systems students')
            ->assertSeeText('8:00 AM')
            ->assertSeeText('5:00 PM');
        $day = $event->eventDays()->sole();
        $this->assertSame(today()->addMonth()->toDateString(), $day->date->toDateString());
        $this->assertSame('08:00', substr($day->start_time, 0, 5));
        $this->assertSame('17:00', substr($day->end_time, 0, 5));
        $this->assertSame([
            ['Morning workshop', '08:30', '11:30'],
            ['Prototype presentation', '13:00', '16:30'],
        ], $day->sessions->map(fn ($session): array => [
            $session->name, substr($session->start_time, 0, 5), substr($session->end_time, 0, 5),
        ])->all());
        $run = $event->fresh()->workflowRun()->firstOrFail();
        $adviserTask = $run->tasks()->where('step_key', 'adviser_endorsement')->firstOrFail();

        app(ProposalWorkflowTaskService::class)->decide(
            $adviserTask,
            $adviserTask->assignedUser()->firstOrFail(),
            ProposalWorkflowTask::DECISION_REVISION_REQUESTED,
            'Please clarify the intended beneficiaries.',
            [
                ['type' => 'packet_section', 'key' => 'beneficiaries', 'note' => 'State the intended student cohort.'],
                ['type' => 'packet_section', 'key' => 'schedule', 'note' => 'Give the workshop a later start.'],
            ],
        );

        $cycle = $run->revisionCycles()->firstOrFail();
        $item = $cycle->items()->where('target_key', 'beneficiaries')->sole();
        $this->assertSame(ProposalRevisionCycle::STATUS_OPEN, $cycle->status);

        $this->actingAs($organizer)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'canonical_packet' => [
                    'beneficiaries' => 'Information systems students in their second through fourth years',
                    'program_activities' => [[
                        'date' => $day->date->toDateString(),
                        'session_start' => '09:00',
                        'session_end' => '12:00',
                        'start_time' => '09:00',
                        'end_time' => '12:00',
                        'session_name' => 'Revised workshop',
                        'time' => '09:00Ã¢â‚¬â€œ12:00',
                        'activity' => 'Workshop',
                        'person_in_charge' => 'Organizing committee',
                    ]],
                ],
                'event_days' => [[
                    'date' => $day->date->toDateString(),
                    'start_time' => '08:00',
                    'end_time' => '17:00',
                    'sessions' => [['name' => 'Revised workshop', 'start_time' => '09:00', 'end_time' => '12:00']],
                ]],
            ])
            ->assertOk();
        $this->assertSame('Morning workshop', $day->sessions()->firstOrFail()->name);

        $this->actingAs($organizer)
            ->from(route('dashboard.proposal-drafts.edit', $event))
            ->post(route('dashboard.events.submit', $event), [
                'revision_responses' => [$item->id => 'Clarified the intended student cohort.'],
            ])
            ->assertRedirect(route('dashboard.events.checklist', $event));
        $this->assertSame('Revised workshop', $event->eventDays()->sole()->sessions()->sole()->name);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $availableTasks = $run->tasks()
                ->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)
                ->with('assignedUser')
                ->get();

            if ($availableTasks->isEmpty()) {
                break;
            }

            foreach ($availableTasks as $availableTask) {
                app(ProposalWorkflowTaskService::class)->decide(
                    $availableTask,
                    $availableTask->assignedUser,
                    ProposalWorkflowTask::DECISION_APPROVED,
                    'Approved in the end-to-end proposal journey.',
                );
            }
        }

        $this->assertSame(ProposalWorkflowRun::STATUS_APPROVED, $run->fresh()->status);
        $this->assertSame(ProposalRevisionCycle::STATUS_COMPLETED, $cycle->fresh()->status);
        $this->assertSame(Event::STATUS_APPROVED, $event->fresh()->status);
        $this->assertDatabaseHas('event_permit_versions', ['event_id' => $event->id, 'version_number' => 1]);
    }

    public function test_subsequent_submissions_are_idempotent_and_do_not_duplicate_runs_or_tasks(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer);

        $permitService = app(EventPermitService::class);

        $firstSubmission = $permitService->submit($event, $organizer);
        $secondSubmission = $permitService->submit($event->fresh(), $organizer);
        $run1 = $firstSubmission->workflowRun()->firstOrFail();
        $run2 = $secondSubmission->workflowRun()->firstOrFail();

        $this->assertSame($run1->id, $run2->id);
        $this->assertSame(1, ProposalWorkflowRun::where('event_id', $event->id)->count());
        $this->assertSame(7, ProposalWorkflowTask::where('workflow_run_id', $run1->id)->count());
    }

    public function test_failed_first_submission_rolls_back_the_event_and_workflow_records(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();
        $event = $this->createSubmittableEvent($organization, $organizer);
        $initialScopeCount = EventParticipationScope::count();

        $this->mock(ProposalWorkflowService::class, function ($mock): void {
            $mock->shouldReceive('bindFirstSubmission')
                ->once()
                ->andThrow(new DomainException('Unable to bind workflow.'));
        });

        try {
            app(EventPermitService::class)->submit($event, $organizer);
            $this->fail('Expected first submission to fail.');
        } catch (DomainException $exception) {
            $this->assertSame('Unable to bind workflow.', $exception->getMessage());
        }

        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertDatabaseCount('proposal_workflow_runs', 0);
        $this->assertDatabaseCount('proposal_workflow_tasks', 0);
        $this->assertSame($initialScopeCount, EventParticipationScope::count());
    }

    public function test_published_template_version_is_immutable(): void
    {
        $version = app(ProposalWorkflowService::class)->ensureDefaultPublishedTemplate();
        $this->assertSame(ProposalProcessTemplateVersion::STATUS_PUBLISHED, $version->status);

        // Modifying published version properties fails
        try {
            $version->update(['summary' => 'Attempted unauthorized change']);
            $this->fail('Expected DomainException was not thrown when updating published template version.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // Deleting published version fails
        try {
            $version->delete();
            $this->fail('Expected DomainException was not thrown when deleting published template version.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('cannot be deleted', $e->getMessage());
        }

        // Modifying existing step of published version fails
        $step = $version->steps()->first();
        try {
            $step->update(['title' => 'Tampered Title']);
            $this->fail('Expected DomainException was not thrown when updating step of published version.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Cannot modify steps of a published approval route version', $e->getMessage());
        }

        // Creating new step in published version fails
        try {
            ProposalProcessStep::create([
                'template_version_id' => $version->id,
                'step_key' => 'unauthorized_step',
                'title' => 'Unauthorized Step',
                'step_type' => ProposalProcessStep::TYPE_APPROVAL,
                'display_order' => 99,
            ]);
            $this->fail('Expected DomainException was not thrown when creating step in published version.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Cannot modify steps of a published approval route version', $e->getMessage());
        }

        // Deleting step of published version fails
        try {
            $step->delete();
            $this->fail('Expected DomainException was not thrown when deleting step of published version.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Cannot delete steps of a published approval route version', $e->getMessage());
        }

        // Retiring a published version is allowed
        $retirer = User::factory()->create();
        $freshVersion = $version->fresh();
        $freshVersion->update([
            'status' => ProposalProcessTemplateVersion::STATUS_RETIRED,
            'retired_at' => now(),
            'retired_by' => $retirer->id,
        ]);
        $this->assertSame(ProposalProcessTemplateVersion::STATUS_RETIRED, $freshVersion->fresh()->status);
    }

    public function test_applicability_rules_route_to_specific_template_version(): void
    {
        [$organization, $organizer] = $this->setupOrganizationWithOrganizer();

        // Create an LSG specific template
        $customTemplate = ProposalProcessTemplate::create([
            'name' => 'College Student Council Fast-track Workflow',
            'status' => ProposalProcessTemplate::STATUS_ACTIVE,
        ]);

        $customVersion = ProposalProcessTemplateVersion::create([
            'template_id' => $customTemplate->id,
            'version_number' => 1,
            'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
            'summary' => 'Fast track workflow for college council.',
        ]);

        $customStep1 = ProposalProcessStep::create([
            'template_version_id' => $customVersion->id,
            'step_key' => 'council_internal_clearance',
            'title' => 'Council Internal Clearance',
            'step_type' => ProposalProcessStep::TYPE_INTAKE,
            'display_order' => 1,
            'is_required' => true,
            'condition_config' => ['assigned_role' => 'adviser', 'assigned_scope' => 'organization'],
        ]);

        $customStep2 = ProposalProcessStep::create([
            'template_version_id' => $customVersion->id,
            'step_key' => 'osa_direct_approval',
            'title' => 'OSA Direct Approval',
            'step_type' => ProposalProcessStep::TYPE_APPROVAL,
            'display_order' => 2,
            'is_required' => true,
            'is_gate' => true,
            'condition_config' => ['assigned_role' => 'osa'],
        ]);

        ProposalProcessStepDependency::create([
            'step_id' => $customStep2->id,
            'prerequisite_step_id' => $customStep1->id,
        ]);

        // Specific applicability rule for lsg organization type with priority 10
        ProposalTemplateApplicabilityRule::create([
            'template_version_id' => $customVersion->id,
            'priority' => 10,
            'organization_type' => 'lsg',
            'status' => ProposalTemplateApplicabilityRule::STATUS_ACTIVE,
        ]);

        $customVersion->update([
            'status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        app(VenueCustodianTemplateCutover::class)->apply();
        app(OrganizerStepApplicabilityTemplateCutover::class)->apply();
        $successor = $customTemplate->versions()->where('version_number', 3)->firstOrFail();

        // Event from an organization with organization_type = 'lsg'
        $organization->update(['type' => 'lsg']);
        $event = $this->createSubmittableEvent($organization, $organizer);

        $workflowService = app(ProposalWorkflowService::class);
        $run = $workflowService->bindFirstSubmission($event, $organizer);

        $this->assertSame($successor->id, $run->template_version_id);
        $tasks = $run->tasks()->orderBy('display_order')->get();
        $this->assertCount(4, $tasks);
        $this->assertSame('council_internal_clearance', $tasks[1]->step_key);
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $tasks[1]->status);
        $this->assertSame('osa_direct_approval', $tasks[3]->step_key);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $tasks[3]->status);
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function setupOrganizationWithOrganizer(string $type = 'society'): array
    {
        $schoolYear = SchoolYear::create([
            'label' => '2026-2027',
            'starts_on' => today()->subMonths(3),
            'ends_on' => today()->addMonths(9),
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
        $college = College::factory()->create();
        $department = Department::factory()->create([
            'college_id' => $college->id,
            'name' => 'Department of Computer Science',
            'code' => 'DCS'.mb_strtoupper(str()->random(5)),
        ]);
        $organization = Organization::create([
            'name' => 'Computer Students Society',
            'acronym' => 'CSS',
            'type' => $type,
            'college_id' => in_array($type, ['usg', 'administrative_office', 'hr_unit'], true) ? null : $college->id,
            'department_id' => in_array($type, ['society', 'academic_unit'], true) ? $department->id : null,
        ]);

        $organizer = User::factory()->create([
            'college_id' => $college->id,
            'department_id' => $department->id,
            'email' => 'organizer.'.uniqid().'@usm.edu.ph',
        ]);
        $secretary = User::factory()->create([
            'college_id' => $college->id,
            'department_id' => $department->id,
            'email' => 'secretary.'.uniqid().'@usm.edu.ph',
        ]);
        $adviser = User::factory()->create([
            'college_id' => $college->id,
            'department_id' => $department->id,
            'user_type' => 'faculty',
            'email' => 'adviser.'.uniqid().'@usm.edu.ph',
        ]);
        $chair = User::factory()->create([
            'college_id' => $college->id,
            'department_id' => $department->id,
            'user_type' => 'faculty',
            'email' => 'chair.'.uniqid().'@usm.edu.ph',
        ]);
        $dean = User::factory()->create([
            'college_id' => $college->id,
            'user_type' => 'faculty',
            'email' => 'dean.'.uniqid().'@usm.edu.ph',
        ]);
        $security = User::factory()->create(['email' => 'security.'.uniqid().'@usm.edu.ph']);
        $security->assignRole('Chief Security');
        $osa = User::factory()->create(['email' => 'osa.'.uniqid().'@usm.edu.ph']);
        $osa->assignRole('Super Admin (OSA)');

        app(AdminAssignmentService::class)->createAssignment(
            user: $organizer,
            roleName: match ($type) {
                'usg' => 'USG Admin',
                'lsg' => 'LSG Admin',
                'academic_unit' => 'Academic Unit Admin',
                'administrative_office' => 'Office Event Admin',
                'hr_unit' => 'HR Admin',
                default => 'Society Admin',
            },
            organization: $organization,
            college: $organization->college,
            academicYear: $schoolYear->label,
            termStart: today()->subMonth()->toDateString(),
            termEnd: today()->addYear()->toDateString(),
            positionTitle: 'President',
            approvedBy: $organizer,
            isPrimaryAdmin: true,
        );

        AdminAssignment::create([
            'user_id' => $chair->id,
            'role_name' => 'Department Chairperson',
            'position_title' => 'Chairperson, Department of Computer Science',
            'college_id' => $college->id,
            'department_id' => $department->id,
            'school_year_id' => $schoolYear->id,
            'academic_year' => $schoolYear->label,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => true,
            'approved_at' => now(),
        ]);

        AdminAssignment::create([
            'user_id' => $dean->id,
            'role_name' => 'College Dean',
            'position_title' => 'Dean',
            'college_id' => $college->id,
            'school_year_id' => $schoolYear->id,
            'academic_year' => $schoolYear->label,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => true,
            'approved_at' => now(),
        ]);

        AdminAssignment::create([
            'user_id' => $security->id,
            'role_name' => 'Chief Security',
            'position_title' => 'Chief Security Officer',
            'school_year_id' => $schoolYear->id,
            'academic_year' => $schoolYear->label,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => true,
            'approved_at' => now(),
        ]);

        AdminAssignment::create([
            'user_id' => $osa->id,
            'role_name' => 'Super Admin (OSA)',
            'position_title' => 'OSA Workflow Approver',
            'school_year_id' => $schoolYear->id,
            'academic_year' => $schoolYear->label,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => true,
            'approved_at' => now(),
        ]);

        $roster = OrganizationOfficerRoster::create([
            'organization_id' => $organization->id,
            'school_year_id' => $schoolYear->id,
            'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
            'submitted_by' => $organizer->id,
            'submitted_at' => now()->subDays(4),
            'verified_by' => $adviser->id,
            'verified_at' => now()->subDays(3),
        ]);

        foreach ([
            [$organizer, OrganizationOfficer::POSITION_PRESIDENT, 'President'],
            [$secretary, OrganizationOfficer::POSITION_SECRETARY, 'Secretary'],
            [$adviser, OrganizationOfficer::POSITION_ADVISER, 'Faculty Adviser'],
        ] as [$user, $positionKey, $positionTitle]) {
            OrganizationOfficer::create([
                'officer_roster_id' => $roster->id,
                'user_id' => $user->id,
                'position_key' => $positionKey,
                'position_title' => $positionTitle,
                'status' => OrganizationOfficer::STATUS_ACTIVE,
                'effective_start' => $schoolYear->starts_on,
            ]);
        }

        return [$organization, $organizer->fresh()];
    }

    private function configureVenueCustodian(Venue $venue, User $actor): void
    {
        $custodian = User::factory()->create();
        $assignment = app(AdminAssignmentService::class)->createAssignment($custodian, 'Venue Custodian', null, null, '2026-2027', null, null, 'Custodian', $actor, false);
        $venue->custodianAssignments()->attach($assignment);
    }

    private function createSubmittableEvent(Organization $organization, User $organizer, bool $withCustodian = true): Event
    {
        $venue = Venue::factory()->create(['managing_office' => 'Campus Facilities Office']);
        if ($withCustodian) {
            $this->configureVenueCustodian($venue, $organizer);
        }

        Storage::put('proposal-documents/proposal.pdf', 'dummy-ppa');
        Storage::put('venue-confirmations/confirmation.pdf', 'dummy-confirmation');

        $event = Event::create([
            'organization_id' => $organization->id,
            'school_year_id' => SchoolYear::where('status', SchoolYear::STATUS_ACTIVE)->value('id'),
            'department_id' => $organization->department_id,
            'title' => 'Annual Coding Summit',
            'proposal_category' => 'activity',
            'status' => Event::STATUS_DRAFT,
            'lifecycle_phase' => 'scheduled',
            'event_domain' => 'student_affairs',
            'start_date' => today()->addMonth(),
            'end_date' => today()->addMonth(),
            'location_type' => 'on-campus',
            'venue_id' => $venue->id,
            'location_details' => $venue->displayName(),
            'venue_confirmation_office' => $venue->managing_office,
            'venue_confirmation_date' => today(),
            'venue_confirmation_reference_number' => 'VC-101',
            'venue_confirmation_document_path' => 'venue-confirmations/confirmation.pdf',
            'venue_confirmation_document_original_name' => 'confirmation.pdf',
            'proposal_document_path' => 'proposal-documents/proposal.pdf',
            'proposal_document_original_name' => 'proposal.pdf',
            'college_name_snapshot' => $organization->resolvedCollege()?->name,
            'department_name_snapshot' => $organization->department?->name,
            'organization_name_snapshot' => $organization->name,
            'proponent_name_snapshot' => $organizer->name,
            'proponent_user_id' => $organizer->id,
            'org_head_user_id' => $organizer->id,
            'dept_chair_user_id' => AdminAssignment::where('role_name', 'Department Chairperson')->where('department_id', $organization->department_id)->value('user_id'),
            'college_dean_user_id' => AdminAssignment::where('role_name', 'College Dean')->where('college_id', $organization->college_id)->value('user_id'),
        ]);

        EventDay::create([
            'event_id' => $event->id,
            'day_number' => 1,
            'date' => today()->addMonth(),
            'start_time' => '08:00',
            'end_time' => '17:00',
        ]);

        EventParticipationScope::create([
            'event_id' => $event->id,
            'organization_id' => $organization->id,
            'college_id' => $organization->college_id,
            'participation_role' => EventParticipationScope::ROLE_ORGANIZER,
            'ppa_status' => EventParticipationScope::PPA_DRAFT,
            'requires_fee' => false,
            'fee_amount' => null,
            'submitted_by' => null,
            'submitted_at' => null,
        ]);

        CanonicalPpaPacket::factory()->for($event)->create([
            'proposal_category' => 'activity',
            'title' => $event->title,
            'proponent_name' => 'Organizer Lead',
            'proponent_position' => 'President',
            'proponent_organization' => $organization->name,
            'proponent_email' => $organizer->email,
            'proponent_contact_number' => '09170000000',
            'implementing_office' => $organization->name,
            'source_of_fund' => 'Organization fund',
            'budget_cost' => 1500,
            'start_date' => $event->start_date,
            'end_date' => $event->end_date,
            'location_type' => $event->location_type,
            'venue_id' => $event->venue_id,
            'location_details' => $event->location_details,
            'venue_confirmation_office' => $event->venue_confirmation_office,
            'venue_confirmation_date' => $event->venue_confirmation_date,
            'venue_confirmation_reference_number' => $event->venue_confirmation_reference_number,
            'venue_confirmation_document_path' => $event->venue_confirmation_document_path,
            'venue_confirmation_document_original_name' => $event->venue_confirmation_document_original_name,
            'rationale' => 'Annual Coding Summit for tech students.',
            'general_objective' => 'Promote technology awareness.',
            'specific_objectives' => ['Learn new technologies', 'Network with peers'],
            'methodology' => 'Conduct workshops and coding competitions.',
            'program_activities' => [[
                'date' => today()->addMonth()->toDateString(),
                'start_time' => '08:00',
                'end_time' => '17:00',
                'session_name' => 'Session 1',
                'time' => '08:00Ã¢â‚¬â€œ17:00',
                'activity' => $event->title,
                'person_in_charge' => 'Organizer Lead',
            ]],
            'expected_output' => 'Completed software projects.',
            'beneficiaries' => 'Computer science students',
            'budget_breakdown' => [['item' => 'Total budget', 'amount' => '1500.00']],
        ]);

        return $event;
    }
}
