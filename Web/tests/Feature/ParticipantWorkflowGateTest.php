<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\EventParticipantScopes;
use App\Models\AttendanceRecord;
use App\Models\CanonicalPpaPacket;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Program;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\EventAnalyticsCache;
use App\Services\EventAnalyticsService;
use App\Services\ParticipantPpaPacketService;
use App\Services\ParticipationScopeService;
use App\Services\ProposalWorkflowService;
use App\Services\ProposalWorkflowTaskService;
use App\Services\ScannerAssignmentService;
use App\Services\ScannerSessionService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\BuildsParticipantReviewers;
use Tests\TestCase;

class ParticipantWorkflowGateTest extends TestCase
{
    use BuildsParticipantReviewers, RefreshDatabase;

    protected SchoolYear $schoolYear;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake();

        $this->schoolYear = SchoolYear::factory()->create([
            'label' => '2026-2027',
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-06-30',
            'status' => SchoolYear::STATUS_ACTIVE,
        ]);
    }

    public function test_participant_packet_submission_binds_and_completes_participant_workflow(): void
    {
        $fixture = $this->createWorkflowFixture();
        $templateVersion = $this->createParticipantTemplate();

        app(ParticipantPpaPacketService::class)->submitPacket(
            $fixture['scope'],
            $fixture['participantAdmin'],
            $this->validParticipantPacketData($fixture['participantOrg']),
            UploadedFile::fake()->create('participant-checklist.pdf', 100, 'application/pdf')
        );

        $run = ProposalWorkflowRun::with(['tasks', 'participationScope'])
            ->where('event_participation_scope_id', $fixture['scope']->id)
            ->firstOrFail();

        $this->assertSame($fixture['event']->id, $run->event_id);
        $this->assertSame($fixture['scope']->id, $run->event_participation_scope_id);
        $this->assertSame($templateVersion->id, $run->template_version_id);
        $this->assertNull($fixture['event']->fresh()->workflowRun);
        $this->assertSame(EventParticipationScope::PPA_SUBMITTED, $fixture['scope']->fresh()->ppa_status);

        $head = $run->tasks->firstWhere('assigned_role', 'organization_head');
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $head->status);
        $this->assertSame($fixture['participantAdmin']->id, $head->decided_by);
        $task = $this->approveParticipantReviewsBeforeOsa($run);
        $this->assertNotNull($task);
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $task->status);
        $this->assertSame($fixture['osa']->id, $task->assigned_user_id);

        $this->actingAs($fixture['osa'])
            ->get(route('dashboard.workflow-tasks.index'))
            ->assertOk()
            ->assertSeeInOrder(['<td data-label="Event">', e($fixture['participantOrg']->name).' · participant approval', '<td data-label="Your step">'], false);
        $this->get(route('dashboard.workflow-tasks.show', $task))
            ->assertOk()
            ->assertSeeTextInOrder([
                $fixture['event']->title,
                $fixture['participantOrg']->name.', participating in an event organized by '.$fixture['event']->organization->name,
            ])
            ->assertSeeText('Participating organization')
            ->assertSeeText($fixture['participantAdmin']->name);

        $this->actingAs($fixture['osa'])
            ->from(route('dashboard.events'))
            ->post(route('dashboard.events.participant-scopes.approve', [$fixture['event']->id, $fixture['scope']->id]))
            ->assertRedirect(route('dashboard.events'))
            ->assertSessionHas('error', 'Participant PPA review must be completed through the assigned approval task.');

        Livewire::actingAs($fixture['osa'])
            ->test(EventParticipantScopes::class, ['eventId' => $fixture['event']->id])
            ->call('approveParticipantPpa', $fixture['scope']->id)
            ->assertSet('errorNotice', 'Participant PPA review must be completed through the assigned approval task.');

        app(ProposalWorkflowTaskService::class)->decide(
            $task,
            $fixture['osa'],
            ProposalWorkflowTask::DECISION_APPROVED, 'Reviewed before the event started.'
        );

        $this->assertSame(ProposalWorkflowRun::STATUS_APPROVED, $run->fresh()->status);
        $this->assertSame(EventParticipationScope::PPA_APPROVED, $fixture['scope']->fresh()->ppa_status);
        $this->assertNotNull($fixture['scope']->fresh()->approved_at);

        $this->get(route('dashboard.workflow-tasks.index', ['tab' => 'reviewed']))
            ->assertOk()
            ->assertSeeText($fixture['participantOrg']->name);
    }

    public function test_participant_ppa_editor_saves_and_submits_an_itemized_contribution_without_a_file(): void
    {
        ['event' => $event, 'scope' => $scope, 'participantAdmin' => $admin, 'participantOrg' => $organization] = $this->createWorkflowFixture();
        $version = $this->createParticipantTemplate();
        $routes = [$event, $scope];
        $editor = route('dashboard.events.participant-scopes.edit', $routes);

        $event->update(['target_demographics' => ['event_days' => [[
            'date' => today()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
            'sessions' => [['name' => 'Opening session', 'start_time' => '09:30', 'end_time' => '10:30']],
        ]]]]);

        $this->actingAs($admin)->get(route('dashboard.events', ['workspace' => 'participating']))
            ->assertOk()
            ->assertSee(route('dashboard.events.show', $event));
        $this->get(route('dashboard.events.show', $event))
            ->assertOk()
            ->assertSee($editor);
        $this->get($editor)
            ->assertOk()
            ->assertSeeInOrder([$event->title, $organization->name, 'Draft', 'From the parent event'])
            ->assertSee('Opening session')
            ->assertSee('Main Campus Ground')
            ->assertSee('Supporting file (optional)');
        $this->assertNull($scope->fresh()->canonicalPpaPacket);
        $this->post(route('dashboard.events.participant-scopes.acknowledge', $routes), ['return_to_packet' => 1])
            ->assertRedirect($editor);
        $this->assertNotNull($scope->fresh()->invitation_acknowledged_at);

        $draft = array_replace($this->validParticipantPacketData($organization), [
            'title' => 'Forged title',
            'location_details' => 'Forged venue',
            'start_date' => '2099-01-01',
            'program_activities' => [['activity' => 'Forged program']],
            'budget_cost' => '12.30',
            'budget_breakdown' => [['item' => 'Transport', 'amount' => '12.29']],
        ]);
        $this->post(route('dashboard.events.participant-scopes.draft', $routes), $draft)
            ->assertRedirect($editor)
            ->assertSessionHasNoErrors();
        $packet = $scope->fresh()->canonicalPpaPacket;
        $this->assertSame($event->title, $packet->title);
        $this->assertSame('Main Campus Ground', $packet->location_details);
        $this->assertSame($event->start_date->toDateString(), $packet->start_date->toDateString());
        $this->assertNull($packet->program_activities);

        $submit = route('dashboard.events.participant-scopes.submit', $routes);
        $this->post($submit, $draft)
            ->assertRedirect($editor.'#participant-submit')
            ->assertSessionHasErrors(['budget_breakdown' => 'Budget item amounts must add up to the budget contribution.']);
        $this->get($editor)
            ->assertSee('aria-describedby="participant-budget-breakdown-error"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('data-error-summary', false)
            ->assertSee('data-error-target="participant-budget-breakdown"', false);
        $this->assertSame(EventParticipationScope::PPA_DRAFT, $scope->fresh()->ppa_status);

        $this->post($submit, ['proponent_position' => ''])
            ->assertSessionHasErrors('proponent_position');
        $this->get($editor)->assertSee('aria-describedby="participant-proponent-position-error"', false);

        $this->post($submit, array_replace($draft, [
            'budget_breakdown' => [
                ['item' => 'Transport', 'amount' => '12.10', 'notes' => 'Bus'],
                ['item' => 'Printing', 'amount' => '0.20'],
            ],
        ]))->assertRedirect($editor)->assertSessionHasNoErrors();

        $scope->refresh();
        $this->assertSame(EventParticipationScope::PPA_SUBMITTED, $scope->ppa_status);
        $this->assertSame('Bus', $scope->canonicalPpaPacket->budget_breakdown[0]['notes']);
        $this->assertCount(0, $scope->canonicalPpaPacket->attachments);
        $this->assertSame($version->id, $scope->workflowRun->template_version_id);
        $this->assertSame('participant_osa_approval', $scope->workflowRun->tasks()->where('assigned_role', 'osa')->sole()->processStep->step_key);
        $this->post(route('dashboard.events.participant-scopes.draft', $routes), ['delegate_count' => 99])
            ->assertSessionHasErrors('submission');
        $this->assertSame(12, $scope->fresh()->canonicalPpaPacket->delegate_count);
    }

    public function test_parent_scanning_does_not_grant_participant_ppa_editor_access_to_the_organizer(): void
    {
        $fixture = $this->createWorkflowFixture();
        $scope = $fixture['scope'];
        $scope->update(['capture_mode' => 'parent_scanning']);
        $routes = [$fixture['event'], $scope];
        $editor = route('dashboard.events.participant-scopes.edit', $routes);
        $organizerAdmin = $this->createAdmin('Society Admin', $fixture['organizerOrg']);

        $this->actingAs($organizerAdmin)->get($editor)->assertOk()->assertDontSee('Save draft');
        foreach ([$organizerAdmin, $fixture['osa'], $fixture['scanner']] as $actor) {
            $this->actingAs($actor)
                ->post(route('dashboard.events.participant-scopes.draft', $routes), ['delegate_count' => 15])
                ->assertForbidden();
            $this->post(route('dashboard.events.participant-scopes.submit', $routes), ['budget_cost' => -1])
                ->assertForbidden();
        }
        $this->get($editor)->assertForbidden();
        $this->assertNull($scope->fresh()->canonicalPpaPacket);
        $this->actingAs($fixture['participantAdmin'])->get($editor)->assertOk()->assertSee('Save draft');
    }

    public function test_participant_ppa_editor_resubmits_a_returned_workflow_on_the_same_run(): void
    {
        ['event' => $event, 'scope' => $scope, 'participantAdmin' => $admin, 'participantOrg' => $organization, 'osa' => $osa] = $this->createWorkflowFixture();
        $this->createParticipantTemplate();
        $routes = [$event, $scope];
        $editor = route('dashboard.events.participant-scopes.edit', $routes);
        $submit = route('dashboard.events.participant-scopes.submit', $routes);

        $this->actingAs($admin)->post($submit, $this->validParticipantPacketData($organization))
            ->assertRedirect($editor)->assertSessionHasNoErrors();
        $run = $scope->fresh()->workflowRun;
        $task = $this->approveParticipantReviewsBeforeOsa($run);
        app(ProposalWorkflowTaskService::class)->decide(
            $task,
            $osa,
            ProposalWorkflowTask::DECISION_REVISION_REQUESTED,
            'Please correct the delegate count.',
            [['type' => 'packet_section', 'key' => 'beneficiaries']],
        );
        $notification = $admin->notifications()->get()->firstWhere('data.kind', 'workflow_task_revision_requested');
        $this->assertSame($editor, $notification?->data['action_url']);
        $this->get($editor)->assertOk()->assertSeeInOrder(['Revision requested', 'Please correct the delegate count.'])->assertSee('Resubmit for review');

        $this->post($submit, ['delegate_count' => 14])
            ->assertRedirect($editor)->assertSessionHasNoErrors();
        $this->assertSame($run->id, $scope->fresh()->workflowRun->id);
        $this->assertSame(EventParticipationScope::PPA_SUBMITTED, $scope->fresh()->ppa_status);
        $this->assertSame(14, $scope->fresh()->canonicalPpaPacket->delegate_count);
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $task->fresh()->status);
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $run->tasks()->where('assigned_role', 'organization_head')->sole()->status);
        $adviserTask = $run->tasks()->where('assigned_role', 'adviser')->sole();
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $adviserTask->status);

        $this->actingAs($adviserTask->assignedUser)
            ->get(route('dashboard.workflow-tasks.show', $adviserTask))
            ->assertOk()
            ->assertSeeInOrder(['What changed</h2>', 'Please correct the delegate count.', 'Proposal summary</h2>'], false);
    }

    public function test_participant_workflow_approval_controls_scanner_runtime_gates(): void
    {
        $fixture = $this->createWorkflowFixture();
        $this->createParticipantTemplate();

        app(ParticipantPpaPacketService::class)->submitPacket(
            $fixture['scope'],
            $fixture['participantAdmin'],
            $this->validParticipantPacketData($fixture['participantOrg']),
            UploadedFile::fake()->create('participant-checklist.pdf', 100, 'application/pdf')
        );

        $fixture['scope']->forceFill([
            'ppa_softcopy_path' => 'participant-ppa-documents/spoofed.pdf',
            'ppa_softcopy_original_name' => 'spoofed.pdf',
        ])->save();

        try {
            app(ScannerAssignmentService::class)->assign(
                event: $fixture['event'],
                scannerUser: $fixture['scanner'],
                assignedBy: $fixture['participantAdmin'],
                label: 'Participant Gate',
                participationScope: $fixture['scope']->fresh()
            );
            $this->fail('Submitted participant workflow should still block scanner assignment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('event_participation_scope_id', $exception->errors());
        }

        $legacyAssignment = EventScannerAssignment::create([
            'event_id' => $fixture['event']->id,
            'event_participation_scope_id' => $fixture['scope']->id,
            'audience_scope_type' => 'society',
            'scanner_user_id' => $fixture['scanner']->id,
            'assigned_by_user_id' => $fixture['participantAdmin']->id,
            'label' => 'Legacy Participant Gate',
            'status' => EventScannerAssignment::STATUS_ACTIVE,
            'max_devices' => 1,
        ]);

        $mobileToken = $fixture['scanner']->createToken('scanner-phone', ['scanner-assignments'])->plainTextToken;
        $this->withHeaders(['Authorization' => 'Bearer '.$mobileToken])
            ->postJson("/api/v1/scanner/assignments/{$legacyAssignment->id}/activate", [
                'device_id' => 'participant-device',
            ])
            ->assertStatus(423)
            ->assertJsonFragment(['reason' => 'participant_ppa_locked']);

        [, $scannerToken] = app(ScannerSessionService::class)->createSession(
            event: $fixture['event'],
            scannerUser: $fixture['scanner'],
            issuedBy: $fixture['participantAdmin'],
            label: 'Stale participant device',
            assignment: $legacyAssignment
        );

        Auth::forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$scannerToken])
            ->getJson("/api/v1/events/{$fixture['event']->id}/hydrate")
            ->assertStatus(423)
            ->assertJsonFragment(['reason' => 'participant_ppa_locked']);

        Auth::forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$scannerToken])
            ->postJson('/api/v1/attendance/sync', [
                'event_id' => $fixture['event']->id,
                'scans' => [[
                    'dedup_key' => 'locked-participant-scan',
                    'scan_type' => 'time_in',
                    'scanned_at' => now()->toIso8601String(),
                    'device_id' => 'participant-device',
                    'manual_entry' => false,
                    'qr_code_value' => $fixture['scanner']->qr_code_value,
                ]],
            ])
            ->assertStatus(423)
            ->assertJsonFragment(['reason' => 'participant_ppa_locked']);

        $task = $this->approveParticipantReviewsBeforeOsa($fixture['scope']->fresh()->workflowRun);

        app(ProposalWorkflowTaskService::class)->decide(
            $task,
            $fixture['osa'],
            ProposalWorkflowTask::DECISION_APPROVED, 'Reviewed before the event started.'
        );

        $this->assertSame(EventParticipationScope::PPA_APPROVED, $fixture['scope']->fresh()->ppa_status);

        $assignment = app(ScannerAssignmentService::class)->assign(
            event: $fixture['event'],
            scannerUser: $fixture['scanner'],
            assignedBy: $fixture['participantAdmin'],
            label: 'Participant Gate',
            participationScope: $fixture['scope']->fresh()
        );

        $this->assertSame(EventScannerAssignment::STATUS_ACTIVE, $assignment->status);
    }

    public function test_analytics_rollup_excludes_unapproved_participant_scope_until_workflow_approval(): void
    {
        $fixture = $this->createWorkflowFixture();
        $this->createParticipantTemplate();

        app(ParticipantPpaPacketService::class)->submitPacket(
            $fixture['scope'],
            $fixture['participantAdmin'],
            $this->validParticipantPacketData($fixture['participantOrg']),
            UploadedFile::fake()->create('participant-checklist.pdf', 100, 'application/pdf')
        );

        AttendanceRecord::create([
            'event_id' => $fixture['event']->id,
            'event_participation_scope_id' => $fixture['scope']->id,
            'student_id' => $fixture['scanner']->id,
            'time_in' => Carbon::now(),
            'society_status' => 'present_on_time',
            'competition_status' => 'present_on_time',

        ]);

        $summaryBeforeApproval = app(EventAnalyticsService::class)->summary($fixture['event']->fresh());
        $this->assertFalse(
            collect($summaryBeforeApproval['participant_scopes'])->contains('id', $fixture['scope']->id)
        );

        $task = $this->approveParticipantReviewsBeforeOsa($fixture['scope']->fresh()->workflowRun);

        app(ProposalWorkflowTaskService::class)->decide(
            $task,
            $fixture['osa'],
            ProposalWorkflowTask::DECISION_APPROVED, 'Reviewed before the event started.'
        );

        app(EventAnalyticsCache::class)->invalidateEvent($fixture['event']->id);

        $summaryAfterApproval = app(EventAnalyticsService::class)->summary($fixture['event']->fresh());
        $participantScope = collect($summaryAfterApproval['participant_scopes'])
            ->firstWhere('id', $fixture['scope']->id);

        $this->assertNotNull($participantScope);
        $this->assertSame(1, $participantScope['expected_audience']);
        $this->assertSame(1, $participantScope['attended']);
    }

    private function createParticipantTemplate(): ProposalProcessTemplateVersion
    {
        return app(ProposalWorkflowService::class)->ensureDefaultPublishedParticipantTemplate();
    }

    /**
     * @return array{
     *     organizerOrg: Organization,
     *     participantOrg: Organization,
     *     participantAdmin: User,
     *     osa: User,
     *     scanner: User,
     *     event: Event,
     *     scope: EventParticipationScope
     * }
     */
    private function createWorkflowFixture(): array
    {
        $university = University::create([
            'name' => 'University of Southern Mindanao',
            'domain' => 'usm.edu.ph',
        ]);
        $college = College::create([
            'university_id' => $university->id,
            'name' => 'College of Workflow Tests',
            'code' => 'CWT',
        ]);
        $department = Department::create([
            'college_id' => $college->id,
            'name' => 'Department of Workflow Tests',
            'code' => 'DWT',
            'status' => 'active',
        ]);
        $program = Program::create([
            'department_id' => $department->id,
            'name' => 'BS Workflow',
            'code' => 'BSWF',
        ]);

        $organizerOrg = Organization::create([
            'college_id' => $college->id,
            'department_id' => $department->id,
            'name' => 'Organizer Workflow Society',
            'acronym' => 'OWS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $organizerOrg->programs()->attach($program->id);

        $participantOrg = Organization::create([
            'college_id' => $college->id,
            'department_id' => $department->id,
            'name' => 'Participant Workflow Society',
            'acronym' => 'PWS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $participantOrg->programs()->attach($program->id);

        $participantAdmin = $this->createAdmin('Society Admin', $participantOrg);
        $this->participantReviewers($participantOrg, $this->schoolYear, $participantAdmin);
        $osa = $this->createAdmin('Super Admin (OSA)');
        $scanner = $this->createStudent($participantOrg, $program);

        $event = Event::create([
            'organization_id' => $organizerOrg->id,
            'school_year_id' => $this->schoolYear->id,
            'title' => 'Participant Workflow Evidence Event',
            'proposal_category' => 'activity',
            'status' => Event::STATUS_APPROVED,
            'lifecycle_phase' => 'scheduled',
            'event_domain' => 'student_affairs',
            'start_date' => today(),
            'end_date' => today(),
            'location_type' => 'on-campus',
            'location_details' => 'Main Campus Ground',

        ]);

        CanonicalPpaPacket::factory()->for($event)->create([
            'activity_role' => CanonicalPpaPacket::ROLE_ORGANIZER,
            'title' => $event->title,
            'location_type' => 'on-campus',
            'location_details' => 'Main Campus Ground',
            'start_date' => today(),
            'end_date' => today(),
        ]);

        $organizerScope = app(ParticipationScopeService::class)->ensureOrganizerScope($event->fresh(['organization']));
        $scope = EventParticipationScope::create([
            'event_id' => $event->id,
            'school_year_id' => $this->schoolYear->id,
            'parent_scope_id' => $organizerScope->id,
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'participant_type' => 'society',
            'organization_id' => $participantOrg->id,
            'college_id' => $participantOrg->college_id,
            'participant_name_snapshot' => $participantOrg->name,
            'ppa_required' => true,
            'ppa_status' => EventParticipationScope::PPA_DRAFT,
            'capture_mode' => 'self_scanning',
            'analytics_rollup_enabled' => true,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);

        return compact('organizerOrg', 'participantOrg', 'participantAdmin', 'osa', 'scanner', 'event', 'scope');
    }

    private function createAdmin(string $roleName, ?Organization $organization = null): User
    {
        $user = User::factory()->create([
            'name' => $roleName.' User',
            'email' => strtolower(str_replace([' ', '(', ')'], '', $roleName)).uniqid().'@usm.edu.ph',
            'organization_id' => $organization?->id,
            'college_id' => $organization?->college_id,
        ]);

        if ($roleName === 'Super Admin (OSA)') {
            $this->grantOsaAuthority($user);

            return $user;
        }

        app(AdminAssignmentService::class)->createAssignment(
            user: $user,
            roleName: $roleName,
            organization: $organization,
            college: $organization?->college,
            academicYear: $this->schoolYear->label,
            termStart: $this->schoolYear->starts_on?->toDateString(),
            termEnd: $this->schoolYear->ends_on?->toDateString(),
            positionTitle: 'Test admin',
            approvedBy: $user,
            isPrimaryAdmin: true,
        );

        return $user;
    }

    private function createStudent(Organization $organization, Program $program): User
    {
        $studentId = '2026-'.fake()->unique()->numberBetween(10000, 99999);
        $user = User::factory()->create([
            'name' => 'Participant Scanner',
            'email' => 'participant-scanner-'.uniqid().'@usm.edu.ph',
            'organization_id' => $organization->id,
            'college_id' => $organization->college_id,
            'program_id' => $program->id,
            'student_id_number' => $studentId,
            'qr_code_value' => 'QR-'.$studentId,
            'program_code' => $program->code,
            'user_type' => 'student',
        ]);
        $user->assignRole('Student');

        OrganizationMembership::create([
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'school_year_id' => $this->schoolYear->id,
            'academic_year' => $this->schoolYear->label,
            'college_id' => $organization->college_id,
            'program_id' => $program->id,
            'membership_type' => 'primary_academic',
            'status' => OrganizationMembership::STATUS_ACTIVE,
            'source' => 'test',
            'verified_at' => now(),
        ]);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function validParticipantPacketData(Organization $organization): array
    {
        return [
            'proponent_name' => 'Participant Lead',
            'proponent_position' => 'President',
            'proponent_organization' => $organization->name,
            'proponent_email' => 'participant.lead@usm.edu.ph',
            'delegate_count' => 12,
            'source_of_fund' => 'Organization funds',
            'budget_cost' => 0,
        ];
    }
}
