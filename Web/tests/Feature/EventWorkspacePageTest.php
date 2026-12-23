<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\EventAttendanceRules;
use App\Livewire\Dashboard\EventScannerAccess;
use App\Models\AdminAssignment;
use App\Models\CanonicalPpaPacket;
use App\Models\College;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventPermitVersion;
use App\Models\Organization;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use App\Services\ParticipationScopeService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class EventWorkspacePageTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->organizer = $this->organization('Organizer', College::factory()->create());
    }

    public function test_organizer_gets_a_single_primary_action_in_priority_order(): void
    {
        $event = Event::factory()->for($this->organizer)->create(['title' => 'Eventia Workshop']);
        $this->actingAs($this->admin($this->organizer));

        $this->workspace($event)->assertOk()
            ->assertSee('id="proposal-heading"', false)
            ->assertSee('Approval record')
            ->assertSeeLivewire('dashboard.event-participant-scopes')
            ->assertSeeLivewire('dashboard.event-attendance-rules')
            ->assertSee('Attendance PDF')
            ->assertSee('data-event-primary-action href="'.route('dashboard.proposal-drafts.edit', $event).'"', false)
            ->assertSee('Continue draft');
        $this->assertDatabaseMissing('event_participation_scopes', ['event_id' => $event->id]);

        $scope = app(ParticipationScopeService::class)->ensureOrganizerScope($event);
        $scope->update(['review_remarks' => 'Correct the schedule.']);
        $event->update(['status' => Event::STATUS_REVISION_REQUESTED]);

        $this->workspace($event)->assertOk()
            ->assertSee('Correct the schedule.')
            ->assertSee('>Revise</a>', false);

        $event->update(['status' => Event::STATUS_SUBMITTED]);
        $this->workspace($event)->assertOk()
            ->assertSee('data-event-primary-action href="#attendance"', false);

        $event->update(['status' => Event::STATUS_APPROVED]);
        $scope->update(['ppa_status' => EventParticipationScope::PPA_APPROVED]);
        $this->workspace($event)->assertOk()
            ->assertSeeLivewire('dashboard.event-scanner-access')
            ->assertSee('data-event-primary-action href="#attendance"', false);

        $event->update(['event_late_cutoff_min' => 15]);
        CanonicalPpaPacket::factory()->for($event)->create();
        $run = ProposalWorkflowRun::factory()->for($event)->create();
        EventPermitVersion::factory()->for($event)->for($run, 'workflowRun')->create([
            'verification_reference' => 'WORKSPACE-PERMIT-1',
        ]);
        $response = $this->workspace($event)->assertOk()
            ->assertSee('data-event-primary-action href="'.route('dashboard.events.analytics', $event).'"', false)
            ->assertSee('View results')
            ->assertSee('href="'.route('dashboard.events.permit-preview', $event).'"', false)
            ->assertSee('href="'.route('dashboard.events.permit-certificate', $event).'"', false)
            ->assertSee('href="'.route('dashboard.events.permit-history', $event).'"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'data-event-primary-action'));
    }

    public function test_invited_admin_sees_only_their_participation_and_parent_routes_stay_restricted(): void
    {
        $event = Event::factory()->for($this->organizer)->create(['status' => Event::STATUS_SUBMITTED]);
        $partner = $this->organization('Partner', $this->organizer->college);
        $user = $this->admin($partner);
        $scope = $event->participationScopes()->create([
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'participant_type' => 'society',
            'organization_id' => $partner->id,
            'participant_name_snapshot' => $partner->name,
            'ppa_required' => true,
            'ppa_status' => EventParticipationScope::PPA_DRAFT,
            'capture_mode' => 'self_scanning',
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);

        CanonicalPpaPacket::factory()->for($event)->create(['implementing_office' => 'Private organizer proposal facts']);
        ProposalWorkflowRun::factory()->for($event)->create();
        $other = $this->organization('Other Participant', $this->organizer->college);
        $otherScope = $event->participationScopes()->create([
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'participant_type' => 'society',
            'organization_id' => $other->id,
            'participant_name_snapshot' => $other->name,
            'ppa_status' => EventParticipationScope::PPA_APPROVED,
            'capture_mode' => 'self_scanning',
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);

        $this->actingAs($user);
        $this->workspace($event)->assertOk()
            ->assertSee('Your participation')
            ->assertSee('href="'.route('dashboard.events', ['workspace' => 'participating']).'"', false)
            ->assertSeeLivewire('dashboard.event-proposal-workflow')
            ->assertSeeLivewire('dashboard.event-attendance-rules')
            ->assertDontSeeLivewire('dashboard.event-participant-scopes')
            ->assertDontSeeLivewire('dashboard.event-scanner-access')
            ->assertSee('data-event-primary-action href="#invitation"', false)
            ->assertDontSee('id="proposal-heading"', false)
            ->assertDontSee('id="approval-heading"', false)
            ->assertDontSee('id="participants-heading"', false)
            ->assertDontSee('id="results-heading"', false)
            ->assertDontSee('id="permit-heading"', false)
            ->assertDontSee('Private organizer proposal facts')
            ->assertDontSee('Other Participant')
            ->assertDontSee(route('dashboard.events.checklist', $event), false)
            ->assertDontSee(route('dashboard.events.proposal-preview', $event), false)
            ->assertDontSee(route('dashboard.events.permit-preview', $event), false)
            ->assertDontSee(route('dashboard.events.exports.attendance.pdf', $event), false);

        $this->get(route('dashboard.events.checklist', $event))->assertForbidden();
        $this->get(route('dashboard.events.proposal-preview', $event))->assertForbidden();
        $this->get(route('dashboard.events.permit-preview', $event))->assertForbidden();
        $this->get(route('dashboard.events.exports.attendance.pdf', $event))->assertForbidden();

        $uninvited = $this->organization('Uninvited Society', $this->organizer->college);
        $this->actingAs($this->admin($uninvited));
        $this->workspace($event)->assertForbidden();
        $this->actingAs($user);

        $url = route('dashboard.events.show', $event);
        $this->get(route('dashboard.events', ['workspace' => 'participating']))->assertOk()
            ->assertSee('href="'.$url.'">'.$event->title.'</a>', false)
            ->assertSee('href="'.$url.'">Open</a>', false)
            ->assertSee("openModal('workflow', '{$event->id}')", false)
            ->assertDontSee('Submit PPA')
            ->assertDontSee("openModal('participant-scopes'", false)
            ->assertDontSee("openModal('attendance-rules'", false)
            ->assertDontSee("openModal('scanner-access'", false);

        $scope->update(['invitation_acknowledged_at' => now()]);
        $this->workspace($event)->assertOk()
            ->assertDontSeeLivewire('dashboard.event-proposal-workflow')
            ->assertSee('data-event-primary-action href="'.route('dashboard.events.participant-scopes.edit', [$event, $scope]).'"', false)
            ->assertSee('Submit PPA');

        $scope->update(['ppa_status' => EventParticipationScope::PPA_APPROVED]);
        $event->update(['status' => Event::STATUS_APPROVED]);
        $this->workspace($event)->assertOk()
            ->assertSeeLivewire('dashboard.event-scanner-access')
            ->assertSee('data-event-primary-action href="#attendance"', false)
            ->assertDontSee(route('dashboard.events.permit-certificate', $event), false)
            ->assertDontSee('Other Participant');

        $componentParams = ['eventId' => $event->id, 'isParticipatingWorkspace' => true];
        Livewire::test(EventAttendanceRules::class, $componentParams)->call('saveScopeCutoff', $otherScope->id)->assertForbidden();
        Livewire::test(EventScannerAccess::class, $componentParams)
            ->set('scopeId', $otherScope->id)
            ->call('addScanner', $user->id)
            ->assertForbidden();

        $scope->update(['late_cutoff_min' => 10]);
        $this->workspace($event)->assertOk()->assertDontSee('data-event-primary-action', false);

        $event->update(['status' => Event::STATUS_DRAFT]);
        $this->workspace($event)->assertForbidden();
    }

    public function test_osa_can_review_submitted_proposals_and_cannot_open_drafts(): void
    {
        $event = Event::factory()->for($this->organizer)->create(['status' => Event::STATUS_SUBMITTED]);
        $this->actingAs($this->grantOsaAuthority(User::factory()->create()));

        $this->workspace($event)->assertOk()
            ->assertSeeLivewire('dashboard.event-participant-scopes')
            ->assertDontSeeLivewire('dashboard.event-attendance-rules')
            ->assertSee('data-event-primary-action href="'.route('dashboard.events.checklist', $event).'"', false)
            ->assertSee('>Review</a>', false);

        $event->update(['status' => Event::STATUS_DRAFT]);
        $this->workspace($event)->assertForbidden();
    }

    public function test_assigned_approver_gets_read_only_workspace_and_task_title_links(): void
    {
        // A fixed title, because the breadcrumb shortens titles over 40 characters.
        $event = Event::factory()->for($this->organizer)->create(['status' => Event::STATUS_SUBMITTED, 'title' => 'Leadership forum']);
        $run = ProposalWorkflowRun::factory()->for($event)->create();
        $approver = User::factory()->create()->assignRole('Faculty');
        $task = ProposalWorkflowTask::factory()->for($run, 'workflowRun')->create([
            'assigned_user_id' => $approver->id,
            'assigned_role' => 'approver',
            'title' => 'Review plan',
        ]);

        $this->actingAs($approver);
        $this->workspace($event)->assertOk()
            ->assertSee('Approvals')
            ->assertSee($task->title)
            ->assertSee('Approval record')
            ->assertDontSee('data-event-primary-action', false)
            ->assertDontSee('id="participants-heading"', false)
            ->assertDontSee('id="attendance-heading"', false)
            ->assertDontSeeLivewire('dashboard.event-scanner-access');

        $link = 'href="'.route('dashboard.events.show', $event).'">'.$event->title.'</a>';
        $this->get(route('dashboard.workflow-tasks.index'))->assertOk()->assertSee($link, false);
        $this->get(route('dashboard.workflow-tasks.show', $task))->assertOk()->assertSee($link, false);
    }

    public function test_other_organization_and_venue_custodian_cannot_open_the_workspace(): void
    {
        $event = Event::factory()->for($this->organizer)->create(['status' => Event::STATUS_SUBMITTED]);
        $other = $this->organization('Other', $this->organizer->college);

        $this->actingAs($this->admin($other));
        $this->workspace($event)->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Venue Custodian'));
        $this->workspace($event)->assertForbidden();
    }

    public function test_events_row_and_checklist_link_to_workspace(): void
    {
        $event = Event::factory()->for($this->organizer)->create(['title' => 'Workshop']);
        $url = route('dashboard.events.show', $event);
        $this->actingAs($this->admin($this->organizer));

        $this->get(route('dashboard.events'))->assertOk()
            ->assertSee('href="'.$url.'">Workshop</a>', false)
            ->assertSee('href="'.$url.'">Open</a>', false)
            ->assertSee('data-export-trigger', false)
            ->assertDontSee('data-detail-trigger', false)
            ->assertDontSee('More actions')
            ->assertDontSee("openModal('participant-scopes'", false)
            ->assertDontSee("openModal('attendance-rules'", false)
            ->assertDontSee("openModal('scanner-access'", false);

        $this->get(route('dashboard.events.checklist', $event))->assertOk()
            ->assertSeeInOrder(['href="'.$url.'">Workshop</a>', 'aria-current="page">Approval record'], false);
    }

    private function workspace(Event $event): TestResponse
    {
        return $this->get(route('dashboard.events.show', $event));
    }

    private function organization(string $name, College $college): Organization
    {
        return Organization::create([
            'name' => $name,
            'acronym' => strtoupper($name),
            'type' => 'society',
            'college_id' => $college->id,
        ]);
    }

    private function admin(Organization $organization): User
    {
        $user = User::factory()->create()->assignRole('Society Admin');
        AdminAssignment::create([
            'user_id' => $user->id,
            'role_name' => 'Society Admin',
            'organization_id' => $organization->id,
            'college_id' => $organization->college_id,
            'academic_year' => AdminAssignment::YEAR_UNASSIGNED,
            'status' => AdminAssignment::STATUS_ACTIVE,
        ]);

        return $user;
    }
}
