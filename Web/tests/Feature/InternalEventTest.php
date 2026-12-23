<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Event;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PendingStudentLink;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Models\Venue;
use App\Services\EmailDeliveryService;
use App\Services\EventLifecycleService;
use App\Services\EventNotificationService;
use App\Services\OrganizationAnalyticsService;
use App\Services\ParticipationScopeService;
use App\Services\VenueAvailabilityService;
use App\Support\EvaluationQuestions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class InternalEventTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private SchoolYear $year;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(8, 5));
        $this->seed(RolePermissionSeeder::class);
        $college = College::create([
            'university_id' => University::create(['name' => 'USM', 'domain' => 'usm.edu.ph'])->id,
            'name' => 'Computing', 'code' => 'CIT',
        ]);
        $this->year = SchoolYear::factory()->create(['status' => 'active']);
        $this->org = Organization::create([
            'college_id' => $college->id, 'name' => 'Local Society', 'acronym' => 'LS',
            'type' => 'society', 'status' => 'active',
        ]);
        $this->admin = $this->adminFor($this->org, 'Society Admin');
        $this->member = User::factory()->create(['qr_code_value' => 'member-qr'])->assignRole('Student');
        OrganizationMembership::create([
            'user_id' => $this->member->id, 'school_year_id' => $this->year->id,
            'organization_id' => $this->org->id, 'status' => 'active',
        ]);
    }

    private function adminFor(Organization $org, string $role): User
    {
        $user = User::factory()->create(['organization_id' => $org->id, 'college_id' => $org->college_id]);
        $user->adminAssignments()->create([
            'role_name' => $role, 'organization_id' => $org->id, 'college_id' => $org->college_id,
            'school_year_id' => $this->year->id, 'academic_year' => $this->year->label, 'status' => 'active',
        ]);

        return $user->assignRole($role);
    }

    private function payload(): array
    {
        return [
            'title' => 'Private assembly', 'location_type' => 'on-campus', 'location_details' => 'Library Hall',
            'action' => 'publish', 'confirmation' => '1', 'event_late_cutoff_min' => 10, 'left_early_buffer_min' => 5,
            'sessions' => [['date' => today()->toDateString(), 'start_time' => '08:00', 'end_time' => '10:00']],
        ];
    }

    public function test_internal_draft_rejects_spaces_in_retired_buildings(): void
    {
        $venue = Venue::factory()->create();
        $payload = ['action' => 'draft', 'location_type' => 'on-campus', 'venue_id' => $venue->id];
        $this->actingAs($this->admin)->postJson('/api/v1/internal-events', $payload)->assertCreated();
        $venue->building->update(['is_active' => false]);
        $this->postJson('/api/v1/internal-events', $payload)->assertUnprocessable()->assertJsonValidationErrors('venue_id');
        $this->assertSame($venue->id, Event::sole()->venue_id);
    }

    private function publish(): Event
    {
        $this->actingAs($this->admin)->post(route('dashboard.internal-events.store'), $this->payload())
            ->assertSessionHasNoErrors()->assertRedirect();

        return Event::where('status', 'approved')->sole();
    }

    public function test_draft_can_be_saved_resumed_deleted_and_published_only_with_confirmation(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()->assertSee('Create internal event');
        $this->get(route('dashboard.internal-events.create'))->assertOk()->assertSee('Save draft')->assertSee('Publish event');
        $this->postJson('/api/v1/internal-events', ['action' => 'draft'])->assertCreated();
        $draft = Event::sole();
        $this->get(route('dashboard.internal-events.edit', $draft))->assertOk();
        $this->patchJson("/api/v1/internal-events/$draft->id", ['action' => 'draft', 'title' => 'Renamed'])->assertOk();
        $this->assertSame('Renamed', $draft->fresh()->title);
        $this->patchJson("/api/v1/internal-events/$draft->id", ['approval_mode' => 'ppa'] + $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('approval_mode');
        $this->post(route('dashboard.events.submit', $draft))->assertForbidden();
        $this->delete(route('dashboard.internal-events.destroy', $draft))->assertRedirect();
        $this->assertModelMissing($draft);
        $this->postJson('/api/v1/internal-events', ['action' => 'publish'])->assertJsonValidationErrors([
            'title', 'location_type', 'location_details', 'sessions', 'confirmation', 'event_late_cutoff_min', 'left_early_buffer_min',
        ]);
        $this->postJson('/api/v1/internal-events', ['sessions' => [['date' => today()->toDateString(), 'start_time' => '10:00', 'end_time' => '09:00']]] + $this->payload())->assertUnprocessable();
        OrganizationMembership::query()->update(['status' => 'inactive']);
        $this->postJson('/api/v1/internal-events', $this->payload())->assertJsonValidationErrors('members');
        $this->assertDatabaseCount('events', 0);
        $this->year->update(['status' => 'closed']);
        $this->postJson('/api/v1/internal-events', $this->payload())->assertForbidden();
    }

    public function test_publication_is_attendance_only_and_lifecycle_skips_evaluation(): void
    {
        $event = $this->publish();
        $this->assertTrue($event->isInternal());
        $this->assertSame('student_affairs', $event->event_domain);
        $this->assertSame($this->admin->id, $event->internal_confirmed_by);
        $this->assertNotNull($event->internal_confirmed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'internal-event-confirmed', 'target_id' => $event->id, 'admin_id' => $this->admin->id]);
        $this->assertFalse($event->participationScopes()->sole()->ppa_required);
        $this->assertSame('not_required', $event->organizerParticipationScope->ppa_status);
        foreach (['workflowRuns', 'canonicalPpaPackets', 'permitVersions', 'evaluationFormVersions', 'subEvents'] as $relation) {
            $this->assertFalse($event->$relation()->exists());
        }
        $this->get(route('dashboard.events'))->assertOk()->assertSee('Internal')->assertSee('Create internal event');
        $this->get(route('dashboard.events.show', $event))->assertOk()->assertSee('Internal')
            ->assertDontSee('Evaluation questions')->assertDontSee('Proposal preview')->assertDontSee('Participant fallback cutoffs')->assertDontSee('Participating organization')->assertSee('Attendance Excel');
        $this->delete(route('dashboard.internal-events.destroy', $event))->assertForbidden();
        $sessionId = $event->eventDays()->sole()->sessions()->sole()->id;
        $this->patch(route('dashboard.internal-events.update', $event), [
            'action' => 'update', 'title' => 'Revised assembly', 'location_type' => 'online',
            'location_details' => 'Private meeting room', 'confirmation' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Revised assembly', $event->fresh()->title);
        $this->assertSame($sessionId, $event->eventDays()->sole()->sessions()->sole()->id);
        foreach (['checklist', 'permit-history', 'exports.evaluations.pdf', 'exports.evaluations.excel'] as $route) {
            $this->get(route('dashboard.events.'.$route, $event))->assertForbidden();
        }
        $this->post(route('dashboard.events.participant-scopes.store', $event))->assertForbidden();
        $this->getJson("/api/v1/events/$event->id/analytics")->assertOk()->assertJsonPath('attendance.expected_audience', 1)->assertJsonMissingPath('evaluations');
        $this->get(route('dashboard.events.analytics', $event))->assertOk()->assertDontSee('Evaluations PDF');
        $this->get(route('dashboard.events.exports.attendance.excel', $event))->assertOk();
        $this->get(route('dashboard.events.exports.attendance.pdf', $event))->assertOk();
        $this->actingAs($this->member)->postJson('/api/v1/evaluations', ['event_id' => $event->id])->assertForbidden();
        $lifecycle = app(EventLifecycleService::class);
        $lifecycle->update($event, today()->setTime(10, 1));
        $this->assertSame('completed', $event->fresh()->status);
        $this->assertSame(0, app(OrganizationAnalyticsService::class)->organizationMetrics($this->org)['total_events']);
        $this->assertFalse($event->fresh()->evaluation_open);
        $this->assertNull($lifecycle->evaluationClosesAt($event));
        $this->assertTrue($lifecycle->syncGraceEndsAt($event)->gt(today()->setTime(10, 1)));
    }

    public function test_osa_and_wider_authority_have_no_list_or_direct_access_and_venue_is_redacted(): void
    {
        $event = $this->publish();
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $this->actingAs($osa)->get(route('dashboard.organizations.show', $this->org))->assertOk()
            ->assertViewHas('internalCount', 1)->assertDontSee($event->title)->assertDontSee($event->id);
        $this->postJson('/api/v1/internal-events', $this->payload())->assertForbidden();
        $warnings = app(VenueAvailabilityService::class)->warningsForVenueSchedule('Library Hall', $this->payload()['sessions']);
        $usage = $warnings['confirmed'][0];
        $this->assertSame('Used', $usage['title']);
        $this->assertSame('08:00', $usage['start_time']);
        $this->assertNull($usage['organization']);
        $this->assertNull($usage['id']);
        $adviser = User::factory()->create(['email' => 'adviser@usm.edu.ph'])->assignRole('Faculty');
        $adviser->adminAssignments()->create([
            'role_name' => 'Organization Adviser', 'organization_id' => $this->org->id,
            'school_year_id' => $this->year->id, 'academic_year' => $this->year->label, 'status' => 'active',
            'source_type' => AdminAssignment::SOURCE_OSA_DESIGNATION,
        ]);
        $users = [$osa, $adviser];
        foreach (['lsg' => 'LSG Admin', 'usg' => 'USG Admin', 'society' => 'Society Admin'] as $type => $role) {
            $users[] = $this->adminFor(Organization::create([
                'college_id' => $this->org->college_id, 'name' => $role, 'type' => $type, 'acronym' => $type, 'status' => 'active',
            ]), $role);
        }
        foreach ($users as $user) {
            Auth::forgetGuards();
            $this->actingAs($user, 'web');
            foreach (['show', 'analytics', 'exports.attendance.pdf', 'scanner-candidates'] as $route) {
                $this->get(route('dashboard.events.'.$route, $event))->assertForbidden();
            }
            $this->getJson("/api/v1/events/$event->id/analytics")->assertForbidden();
            $this->getJson("/api/v1/events/$event->id/permit-history")->assertForbidden();
            $this->getJson("/api/v1/events/$event->id/hydrate")->assertForbidden();
            $this->getJson('/api/v1/events')->assertDontSee($event->title);
            $this->get(route('dashboard.events', ['search' => $event->title]))->assertDontSee($event->id);
        }
    }

    public function test_assigned_scanner_hydrates_only_members_and_rejects_non_member_scans(): void
    {
        $this->org->update(['type' => 'usg']);
        $this->admin = $this->adminFor($this->org, 'USG Admin');
        $event = $this->publish();
        $outsider = User::factory()->create(['organization_id' => $this->org->id, 'qr_code_value' => 'outside-qr', 'student_id_number' => '2026-98765']);
        $scope = $event->organizerParticipationScope;
        $this->assertFalse(app(ParticipationScopeService::class)->userBelongsToScope($outsider, $scope));
        $assignment = $event->scannerAssignments()->create([
            'event_participation_scope_id' => $scope->id, 'scanner_user_id' => $this->member->id,
            'assigned_by_user_id' => $this->admin->id, 'label' => 'Door', 'status' => 'active',
            'school_year_id' => $this->year->id, 'expires_at' => now()->addHours(4),
        ]);
        Auth::forgetGuards();
        $token = $this->member->createToken('phone', ['scanner-assignments'])->plainTextToken;
        $activation = $this->withToken($token)->postJson("/api/v1/scanner/assignments/$assignment->id/activate", [
            'app_version' => '1.1.0', 'device_id' => 'device-test-1',
        ])->assertOk();
        Auth::forgetGuards();
        $this->withToken($activation->json('token'))->getJson("/api/v1/events/$event->id/hydrate?device_id=device-test-1")
            ->assertOk()->assertJsonCount(1, 'roster')->assertJsonPath('roster.0.student_id', $this->member->id);
        $scan = [
            'scan_type' => 'time_in', 'scanned_at' => $activation->json('server_time_utc'),
            'time_anchor_id' => $activation->json('time_anchor_id'), 'elapsed_ms_since_anchor' => 0,
            'device_id' => 'device-test-1', 'qr_code_value' => $outsider->qr_code_value,
        ];
        $this->postJson('/api/v1/attendance/sync', ['event_id' => $event->id, 'scans' => [
            ['dedup_key' => 'outside', 'manual_entry' => false] + $scan,
            ['dedup_key' => 'manual', 'manual_entry' => true, 'qr_code_value' => $outsider->student_id_number] + $scan,
            ['dedup_key' => 'member', 'manual_entry' => false, 'qr_code_value' => $this->member->qr_code_value] + $scan,
        ]])->assertOk()->assertJsonPath('rejected_count', 2)->assertJsonPath('ingested_count', 1);
        $this->assertDatabaseMissing('raw_scans', ['student_id' => $outsider->id]);
        $this->assertDatabaseHas('attendance_records', ['event_id' => $event->id, 'student_id' => $this->member->id]);
        $this->travelTo(today()->setTime(10, 10));
        $this->assertSame('processing', app(EventLifecycleService::class)->determinePhase($event));
        $this->postJson('/api/v1/attendance/sync', ['event_id' => $event->id, 'scans' => [
            ['dedup_key' => 'delayed', 'manual_entry' => false, 'qr_code_value' => $this->member->qr_code_value] + $scan,
        ]])->assertOk()->assertJsonPath('ingested_count', 1);
        $this->assertDatabaseMissing('attendance_records', ['student_id' => $outsider->id]);
        $this->getJson("/api/v1/events/$event->id/analytics")->assertForbidden();
    }

    public function test_ppa_and_hr_creation_keep_their_original_contracts_and_ignore_type_tampering(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/proposal-drafts', ['approval_mode' => 'internal'])->assertCreated();
        $ppa = Event::sole();
        $this->assertSame('ppa', $ppa->approval_mode);
        $this->assertNotNull($ppa->canonicalPpaPacket);
        $this->postJson('/api/v1/internal-events', ['parent_event_id' => $ppa->id, 'participant_scopes' => ['extra']] + $this->payload())
            ->assertJsonValidationErrors(['parent_event_id', 'participant_scopes']);
        $this->patchJson("/api/v1/internal-events/$ppa->id", $this->payload())->assertForbidden();
        $this->patchJson("/api/v1/proposal-drafts/$ppa->id", ['approval_mode' => 'internal', 'title' => 'PPA']);
        $this->assertSame('ppa', $ppa->fresh()->approval_mode);
        $hr = Organization::create(['name' => 'HR Office', 'acronym' => 'HR', 'type' => 'hr_unit']);
        $admin = $this->adminFor($hr, 'HR Admin');
        Auth::forgetGuards();
        $this->actingAs($admin, 'web')->get(route('dashboard'))->assertOk()->assertDontSee('Create internal event');
        $this->get(route('dashboard.internal-events.create'))->assertForbidden();
        $this->postJson('/api/v1/internal-events', $this->payload())->assertForbidden();
        $this->postJson('/api/v1/events', [
            'title' => 'Staff meeting', 'proposal_category' => 'activity', 'approval_mode' => 'internal',
            'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(),
            'location_type' => 'on-campus', 'location_details' => 'HR Office',
            'evaluation_questions' => EvaluationQuestions::defaultSchema(),
            'event_days' => [['day_number' => 1] + $this->payload()['sessions'][0]],
        ])->assertCreated()->assertJsonPath('event.event_domain', 'hr')->assertJsonPath('event.status', 'approved');
        $this->assertFalse(Event::where('organization_id', $hr->id)->sole()->isInternal());
    }

    public function test_only_same_year_members_can_be_linked_and_osa_sees_only_the_selected_year_count(): void
    {
        $event = $this->publish();
        $year = SchoolYear::factory()->closed($this->admin)->create();
        $former = User::factory()->create(['organization_id' => $this->org->id])->assignRole('Student');
        OrganizationMembership::create([
            'organization_id' => $this->org->id, 'user_id' => $former->id,
            'school_year_id' => $year->id, 'status' => 'active',
        ]);
        $pending = PendingStudentLink::create([
            'event_id' => $event->id, 'organization_id' => $this->org->id,
            'event_participation_scope_id' => $event->organizerParticipationScope->id,
            'qr_code_value' => 'unlinked-private-qr', 'status' => 'pending',
        ]);
        $this->postJson("/api/v1/pending-student-links/$pending->id/resolve", ['student_id' => $former->id])->assertForbidden();
        $this->getJson('/api/v1/pending-student-links')->assertOk()->assertSee($pending->qr_code_value);
        $this->postJson('/api/v1/internal-events', ['action' => 'draft'])->assertCreated();
        $this->assertSame('processing', app(EventLifecycleService::class)->determinePhase($event, today()->setTime(11, 0)));
        $osa = $this->grantOsaAuthority(User::factory()->create());
        Auth::forgetGuards();
        $this->actingAs($osa, 'web')->get(route('dashboard'))->assertOk()->assertDontSee($event->title)
            ->assertViewHas('stats', fn ($stats) => $stats['total_events'] === 0 && $stats['pending_qr_links'] === 0);
        $this->getJson('/api/v1/pending-student-links')->assertOk()->assertDontSee($pending->qr_code_value);
        $this->postJson("/api/v1/pending-student-links/$pending->id/flag", ['notes' => 'Private'])->assertForbidden();
        $this->get(route('dashboard.organizations.show', $this->org))->assertViewHas('internalCount', 1);
        $this->get(route('dashboard.organizations.show', [$this->org, 'school_year_id' => $year->id]))->assertViewHas('internalCount', 0);
        $event->update(['school_year_id' => $year->id]);
        Auth::forgetGuards();
        $this->actingAs($this->admin, 'web')->get(route('dashboard.events.show', $event))->assertForbidden();
        $this->getJson('/api/v1/events')->assertOk()->assertDontSee($event->title);
    }

    public function test_multisession_publication_blocks_overlaps_and_creates_no_notifications_or_email(): void
    {
        config(['services.eaes.email_enabled' => true]);
        $this->org->update(['type' => 'lsg']);
        $this->admin = $this->adminFor($this->org, 'LSG Admin');
        $this->actingAs($this->admin)->postJson('/api/v1/internal-events', ['action' => 'draft'])->assertCreated();
        $draft = Event::sole();
        $payload = $this->payload();
        $payload['sessions'][] = $payload['sessions'][0];
        $this->patchJson("/api/v1/internal-events/$draft->id", $payload)->assertJsonValidationErrors('sessions');
        $payload['sessions'][1]['start_time'] = '10:00';
        $payload['sessions'][1]['end_time'] = '12:00';
        $this->patchJson("/api/v1/internal-events/$draft->id", $payload)->assertOk();
        $event = $draft->fresh();
        $this->assertCount(2, $event->eventDays()->sole()->sessions);
        $this->assertSame('active', app(EventLifecycleService::class)->determinePhase($event, today()->setTime(11, 0)));
        $this->assertSame('completed', app(EventLifecycleService::class)->determinePhase($event, today()->setTime(12, 1)));
        $this->assertFalse(app(ParticipationScopeService::class)->canInviteParticipants($event, $this->admin));
        $this->assertFalse(app(EventNotificationService::class)->notifyUser(
            $this->admin, 'internal-notice', ['event_id' => $event->id, 'title' => $event->title]
        ));
        app(EmailDeliveryService::class)->enqueueWorkflow($this->admin, 'internal-event', [
            'event_id' => $event->id, 'event_title' => $event->title,
        ]);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('email_deliveries', 0);
        $this->assertSame($event->title, app(VenueAvailabilityService::class)
            ->warningsForVenueSchedule('Library Hall', $payload['sessions'])['confirmed'][0]['title']);
    }
}
