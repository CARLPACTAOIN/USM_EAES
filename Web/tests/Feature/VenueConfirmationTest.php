<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\VenueCatalog;
use App\Models\AdminAssignment;
use App\Models\ApprovalTrail;
use App\Models\CanonicalPpaPacket;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventScannerAssignment;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\ProposalProcessStep;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalProcessTemplate;
use App\Models\ProposalProcessTemplateVersion;
use App\Models\ProposalRevisionCycle;
use App\Models\ProposalTemplateApplicabilityRule;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\ScannerSession;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueBuilding;
use App\Services\AdminAssignmentService;
use App\Services\EventPermitService;
use App\Services\EventProposalDraftService;
use App\Services\EventProposalSubmissionGuard;
use App\Services\OrganizerProposalDraftService;
use App\Services\ParticipationScopeService;
use App\Services\ProposalWorkflowService;
use App\Services\ProposalWorkflowTaskService;
use App\Services\VenueCatalogService;
use App\Services\VenueCustodianTemplateCutover;
use App\Support\EvaluationQuestions;
use App\Support\EventEvaluationForm;
use Database\Seeders\RolePermissionSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class VenueConfirmationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    public function test_event_proposals_shows_venue_requirements_for_each_location_type(): void
    {
        [, $organization] = $this->hierarchy();
        $osa = $this->admin('Super Admin (OSA)');
        $venue = Venue::factory()->create();
        $path = 'venue-confirmations/external-evidence.pdf';
        Storage::put($path, 'confirmation');

        $cases = [
            'managed approved' => ['on-campus', $venue->id, null, ProposalWorkflowTask::STATUS_APPROVED, 'ok', 'Venue'],
            'managed pending' => ['on-campus', $venue->id, null, ProposalWorkflowTask::STATUS_AVAILABLE, 'muted', 'Custodian review'],
            'managed not required' => ['on-campus', $venue->id, null, ProposalWorkflowTask::STATUS_NOT_REQUIRED, 'ok', 'Venue'],
            'no managed venue' => ['on-campus', null, null, null, 'warn', 'Venue'],
            'online' => ['online', null, null, null, 'ok', 'Venue'],
            'off-campus with evidence' => ['off-campus', null, $path, null, 'ok', 'Venue'],
            'off-campus without evidence' => ['off-campus', null, null, null, 'warn', 'Venue'],
        ];

        foreach ($cases as $title => [$location, $venueId, $evidence, $custodianStatus, $style, $label]) {
            $event = Event::factory()->for($organization)->create([
                'title' => $title,
                'status' => Event::STATUS_UNDER_REVIEW,
                'location_type' => $location,
                'venue_id' => $venueId,
                'venue_confirmation_document_path' => $evidence,
            ]);
            $event->canonicalPpaPacket()->create([
                'location_type' => $location,
                'venue_id' => $venueId,
                'venue_confirmation_document_path' => $evidence,
            ]);

            if ($custodianStatus) {
                $run = ProposalWorkflowRun::factory()->for($event)->create();
                ProposalWorkflowTask::factory()->for($run, 'workflowRun')->create([
                    'assigned_role' => 'venue_custodian',
                    'status' => $custodianStatus,
                ]);
            }

            $response = $this->actingAs($osa)->get(route('dashboard.events', ['q' => $title]))
                ->assertOk()
                ->assertSee($title);
            $document = new \DOMDocument;
            @$document->loadHTML($response->getContent());
            $labels = (new \DOMXPath($document))->query('//span[contains(@class, "ppa-status-item--'.$style.'") and normalize-space(.) = "'.$label.'"]');
            $this->assertSame(1, $labels->length, $title);
        }
    }

    public function test_only_osa_can_manage_and_retire_venues(): void
    {
        [$college, $organization] = $this->hierarchy();
        $osa = $this->admin('Super Admin (OSA)');
        $organizer = $this->admin('Society Admin', $organization);

        Livewire::actingAs($osa)->test(VenueCatalog::class)
            ->set('name', 'University Auditorium')->set('campusLocation', 'Administration Complex')
            ->set('collegeId', $college->id)->set('managingOffice', 'Campus Facilities Office')
            ->set('inquiryInstructions', 'Email the office before filing the PPA.')
            ->call('saveBuilding')->assertHasNoErrors();

        $building = VenueBuilding::firstOrFail();
        Livewire::actingAs($osa)->test(VenueCatalog::class)
            ->call('addSpace', $building->id)->set('spaceName', 'Main Hall')->call('saveSpace')->assertHasNoErrors();
        $venue = Venue::firstOrFail();
        $this->assertSame($college->id, $venue->college_id);
        Livewire::actingAs($osa)->test(VenueCatalog::class)
            ->call('confirmRetireSpace', $venue->id)->call('retireSpace')
            ->assertSet('notice', 'Main Hall was retired. Its scheduled events were not cancelled.')
            ->call('reactivateSpace', $venue->id)->assertSet('notice', 'Main Hall was reactivated.')
            ->call('retireBuilding', $building->id)
            ->assertSet('notice', 'University Auditorium was retired. Its scheduled events were not cancelled.')
            ->call('reactivateBuilding', $building->id);
        $this->assertTrue($building->fresh()->is_active);

        $this->actingAs($organizer)->get(route('dashboard.venues'))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['target_id' => $venue->id, 'action' => 'venue-created']);
        $this->assertDatabaseHas('audit_logs', ['target_id' => $venue->id, 'action' => 'venue-retired']);
    }

    public function test_osa_can_configure_an_eligible_custodian_for_a_specific_venue(): void
    {
        $osa = $this->admin('Super Admin (OSA)');
        $custodian = User::factory()->create();
        $assignment = AdminAssignment::create([
            'user_id' => $custodian->id,
            'role_name' => 'Venue Custodian',
            'academic_year' => '2026-2027',
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => false,
        ]);
        $venue = Venue::factory()->create();
        $otherVenue = Venue::factory()->create();

        Livewire::actingAs($osa)->test(VenueCatalog::class)
            ->call('editBuilding', $venue->building_id)
            ->set('custodianAssignmentIds', [$assignment->id])
            ->call('saveBuilding')->assertHasNoErrors();

        $this->assertDatabaseHas('building_custodian_assignments', ['building_id' => $venue->building_id, 'admin_assignment_id' => $assignment->id]);
        $this->assertDatabaseMissing('building_custodian_assignments', ['building_id' => $otherVenue->building_id, 'admin_assignment_id' => $assignment->id]);
    }

    public function test_incomplete_proposal_can_be_saved_but_not_submitted(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $event = app(EventProposalDraftService::class)->create($organizer, $this->proposalData($organization), null, null);

        $this->assertSame(Event::STATUS_DRAFT, $event->status);
        $this->actingAs($organizer)->post(route('dashboard.events.submit', $event))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'active on-campus venue'));
        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
    }

    public function test_add_venue_clears_ownership_fields_and_displays_the_assigned_custodian(): void
    {
        $osa = $this->admin('Super Admin (OSA)');
        [$college, $organization] = $this->hierarchy();
        $this->admin('Society Admin', $organization);
        $custodian = User::factory()->create(['name' => 'Test Venue Custodian']);
        $assignment = app(AdminAssignmentService::class)->createAssignment($custodian, 'Venue Custodian', null, null, '2026-2027', null, null, 'Custodian', $osa, false);

        Livewire::actingAs($osa)->test(VenueCatalog::class)
            ->set('name', 'New Hall')
            ->set('campusLocation', 'Main Campus')
            ->set('managingOffice', 'Facilities')
            ->set('collegeId', $college->id)
            ->set('custodianAssignmentIds', [$assignment->id])
            ->call('saveBuilding')
            ->assertHasNoErrors()
            ->assertSet('collegeId', '')
            ->assertSet('custodianAssignmentIds', [])
            ->assertSeeInOrder(['Custodian', 'Test Venue Custodian']);

        $venue = VenueBuilding::where('name', 'New Hall')->sole();
        $this->assertSame($college->id, $venue->college_id);
        $this->assertSame($assignment->id, $venue->custodianAssignments()->sole()->id);
    }

    public function test_venue_catalog_compares_normalized_names_and_campuses_and_allows_unchanged_edits(): void
    {
        $osa = $this->admin('Super Admin (OSA)');
        $venue = VenueBuilding::factory()->create(['name' => ' USM Gymnasium. ', 'campus_location' => 'Main Campus']);

        $this->assertSame('USM Gymnasium.', $venue->name);
        foreach (['usm  gymnasium', 'USM Gymnasium'] as $duplicate) {
            Livewire::actingAs($osa)->test(VenueCatalog::class)
                ->set('name', $duplicate)
                ->set('campusLocation', ' main  Campus! ')
                ->set('managingOffice', 'Facilities')
                ->call('saveBuilding')
                ->assertHasErrors('name')
                ->assertSee(VenueBuilding::DUPLICATE_NAME_MESSAGE);
        }

        $catalog = Livewire::actingAs($osa)->test(VenueCatalog::class);
        $catalog->call('editBuilding', $venue->id)
            ->set('managingOffice', 'Campus Facilities')
            ->call('saveBuilding')
            ->assertHasNoErrors();
        $this->assertSame('Campus Facilities', $venue->fresh()->managing_office);

        $catalog->set('name', 'USM Gymnasium')
            ->set('campusLocation', 'Other Campus')
            ->set('managingOffice', 'Facilities')
            ->call('saveBuilding')
            ->assertHasNoErrors();
        $this->assertDatabaseCount('venue_buildings', 2);
    }

    public function test_walkthrough_migrations_keep_legacy_venue_ids_and_revoke_duplicate_custodian_grants(): void
    {
        $buildings = require database_path('migrations/2026_12_23_025824_introduce_venue_buildings.php');
        $buildings->down();
        $venueMigration = require database_path('migrations/2026_12_12_171500_normalize_venue_catalog_names.php');
        $venueMigration->down();
        $earliestVenue = (string) Str::uuid();
        $laterVenue = (string) Str::uuid();
        DB::table('venues')->insert([
            ['id' => $earliestVenue, 'name' => 'USM Gymnasium.', 'campus_location' => 'Main Campus', 'managing_office' => 'Facilities', 'created_at' => now()->subDay()],
            ['id' => $laterVenue, 'name' => 'USM Gymnasium', 'campus_location' => 'Main Campus', 'managing_office' => 'Facilities', 'created_at' => now()],
        ]);

        $venueMigration->up();
        $this->assertDatabaseHas('venues', ['id' => $earliestVenue, 'normalized_name' => 'usm gymnasium', 'legacy_name_collision' => false]);
        $this->assertDatabaseHas('venues', ['id' => $laterVenue, 'normalized_name' => 'usm gymnasium', 'legacy_name_collision' => true]);
        Venue::findOrFail($laterVenue)->update(['managing_office' => 'Campus Facilities']);

        $custodianMigration = require database_path('migrations/2026_12_12_171500_enforce_unique_active_venue_custodian_assignments.php');
        $custodianMigration->down();
        $year = SchoolYear::factory()->create();
        $person = User::factory()->create();
        $assignment = [
            'user_id' => $person->id, 'role_name' => 'Venue Custodian', 'status' => AdminAssignment::STATUS_ACTIVE,
            'school_year_id' => $year->id, 'academic_year' => $year->label, 'is_primary_admin' => false,
        ];
        $kept = AdminAssignment::create($assignment);
        $kept->forceFill(['created_at' => now()->subDay()])->save();
        $duplicate = AdminAssignment::create($assignment);
        DB::table('venue_custodian_assignments')->insert(['venue_id' => $laterVenue, 'admin_assignment_id' => $duplicate->id]);

        $custodianMigration->up();

        $this->assertSame(AdminAssignment::STATUS_ACTIVE, $kept->fresh()->status);
        $this->assertSame(AdminAssignment::STATUS_REVOKED, $duplicate->fresh()->status);
        $this->assertStringContainsString($kept->id, $duplicate->fresh()->revocation_reason);
        $this->assertSame(2, DB::table('venue_custodian_assignments')->where('venue_id', $laterVenue)->count());
        $this->assertDatabaseHas('venue_custodian_assignments', ['venue_id' => $laterVenue, 'admin_assignment_id' => $kept->id]);
        $buildings->up();
        $this->assertSame(2, Venue::findOrFail($laterVenue)->custodianAssignments()->count());
        $this->assertNotSame(Venue::findOrFail($laterVenue)->building_id, Venue::findOrFail($earliestVenue)->building_id);
    }

    private function buildingScenario(): array
    {
        [, $organization] = $this->hierarchy();
        $osa = $this->admin('Super Admin (OSA)');
        $organizer = $this->admin('Society Admin', $organization);
        $assignments = collect([1, 2])->map(fn () => app(AdminAssignmentService::class)->createAssignment(
            User::factory()->create(), 'Venue Custodian', null, null, '2026-2027', null, null, 'Custodian', $osa, false
        ));
        [$older, $newer] = $assignments;
        $older->forceFill(['created_at' => now()->subDay()])->save();
        $catalog = app(VenueCatalogService::class);
        $building = $catalog->createBuilding($osa, [
            'name' => 'CBDEM Building', 'campus_location' => 'Main', 'managing_office' => 'Facilities',
        ], [$newer->id, $older->id]);
        $space = $catalog->createSpace($building, $older->user, ['name' => 'Room 204']);
        $draft = fn () => app(EventProposalDraftService::class)->create(
            $organizer, $this->proposalData($organization, $space), UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'), null
        );

        return [$catalog, $osa, $organizer, $older, $newer, $space, $draft];
    }

    public function test_new_space_routes_to_oldest_custodian_and_replacement_pauses_open_task(): void
    {
        [$catalog, $osa, $organizer, $older, $newer, $space, $draft] = $this->buildingScenario();
        $this->withToken($organizer->createToken('venues')->plainTextToken)->getJson('/api/v1/venues')
            ->assertOk()->assertJsonPath('venues.0.name', 'Room 204, CBDEM Building');
        $event = app(EventPermitService::class)->submit($draft(), $organizer);
        $task = $event->workflowRun->tasks()->where('assigned_role', 'venue_custodian')->sole();
        $this->assertSame($older->user_id, $task->assigned_user_id);
        $catalog->updateBuilding($space->building, $osa, [], [$newer->id]);
        $this->assertSame(ProposalWorkflowTask::STATUS_PAUSED, $task->fresh()->status);
        $this->assertSame([$newer->user_id], app(ProposalWorkflowTaskService::class)->eligibleReplacements($task->fresh())->modelKeys());
    }

    public function test_space_move_pauses_old_task_and_preserves_issued_permit_after_renames(): void
    {
        [$catalog, $osa, $organizer, $older, $newer, $space, $draft] = $this->buildingScenario();
        $approved = $this->approveAvailableWorkflowTasks(app(EventPermitService::class)->submit($draft(), $organizer));
        $permit = $approved->permitVersions()->sole();
        $this->assertSame('Room 204, CBDEM Building', $permit->venue_name_snapshot);
        $pending = app(EventPermitService::class)->submit($draft(), $organizer);
        $task = $pending->workflowRun->tasks()->where('assigned_role', 'venue_custodian')->sole();
        $catalog->updateBuilding($space->building, $osa, ['name' => 'East Wing']);
        $catalog->updateSpace($space, $older->user, ['name' => 'Studio']);
        $target = $catalog->createBuilding($osa, ['name' => 'West Wing', 'campus_location' => 'South', 'managing_office' => 'Library'], [$newer->id]);
        $moved = $catalog->moveSpace($space, $target, $osa);
        $this->assertSame('Studio, West Wing', $moved->label());
        $this->assertSame('South', $moved->campus_location);
        $this->assertSame(ProposalWorkflowTask::STATUS_PAUSED, $task->fresh()->status);
        $this->assertSame($permit->getRawOriginal(), $permit->fresh()->getRawOriginal());
        $this->actingAs($newer->user);
        $this->assertTrue($catalog->upcomingEvents($moved)->contains($approved));
        $catalog->retireSpace($moved, $newer->user);
        $this->assertSame(Event::STATUS_APPROVED, $approved->fresh()->status);
    }

    public function test_building_migration_round_trip_preserves_custody_open_tasks_packets_and_permits(): void
    {
        [, , $organizer, , , $space, $draft] = $this->buildingScenario();
        $this->approveAvailableWorkflowTasks(app(EventPermitService::class)->submit($draft(), $organizer));
        $pending = app(EventPermitService::class)->submit($draft(), $organizer);
        $this->assertTrue($pending->workflowRun->tasks()->where('assigned_role', 'venue_custodian')->exists());
        $snapshot = fn () => collect(['proposal_workflow_tasks', 'events', 'canonical_ppa_packets', 'event_permit_versions'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
        $before = $snapshot();
        $ids = $space->custodianAssignments()->pluck('admin_assignments.id')->sort()->values()->all();
        $migration = require database_path('migrations/2026_12_23_025824_introduce_venue_buildings.php');
        $migration->down();
        $this->assertSame($ids, DB::table('venue_custodian_assignments')->where('venue_id', $space->id)->orderBy('admin_assignment_id')->pluck('admin_assignment_id')->all());
        $this->assertSame($before, $snapshot());
        $migration->up();
        $this->assertSame(Venue::count(), Venue::has('building')->count());
        $this->assertSame($space->name, $space->fresh()->label());
        $this->assertSame($ids, $space->fresh()->custodianAssignments()->pluck('admin_assignments.id')->sort()->values()->all());
        $this->assertSame($before, $snapshot());
        $migration->down();
        $this->assertSame($ids, DB::table('venue_custodian_assignments')->where('venue_id', $space->id)->orderBy('admin_assignment_id')->pluck('admin_assignment_id')->all());
        $migration->up();
    }

    public function test_retired_buildings_and_spaces_block_selection_autosave_and_submission(): void
    {
        [$catalog, $osa, $organizer, , , $space, $draft] = $this->buildingScenario();
        $event = $draft();
        foreach (['space', 'building'] as $kind) {
            if ($kind === 'space') {
                $catalog->retireSpace($space, $osa);
            } else {
                $catalog->reactivateSpace($space, $osa);
                $catalog->retireBuilding($space->building, $osa);
            }
            $this->assertFalse(Venue::selectable()->whereKey($space)->exists());
            try {
                $draft();
                $this->fail('Retired selection accepted.');
            } catch (DomainException $e) {
                $this->assertStringContainsString('active on-campus venue', $e->getMessage());
            }
            try {
                app(OrganizerProposalDraftService::class)->save($event, $organizer, ['canonical_packet' => ['venue_id' => $space->id]]);
                $this->fail('Retired autosave accepted.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('venue_id', $e->errors());
            }
            try {
                app(EventPermitService::class)->submit($event, $organizer);
                $this->fail('Retired submission accepted.');
            } catch (DomainException $e) {
                $this->assertStringContainsString('active on-campus venue', $e->getMessage());
            }
            $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        }
        $catalog->reactivateBuilding($space->building, $osa);
        $this->assertTrue(Venue::selectable()->whereKey($space)->exists());
    }

    public function test_valid_confirmation_creates_immutable_permit_version(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $osa = $this->admin('Super Admin (OSA)');
        $venue = Venue::factory()->create(['managing_office' => 'Campus Facilities Office']);
        $this->configureVenueCustodian($venue, $osa);
        $event = app(EventProposalDraftService::class)->create(
            $organizer,
            $this->proposalData($organization, $venue),
            UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('confirmation.jpg', 100, 'image/jpeg')
        );

        app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $approved = $this->approveAvailableWorkflowTasks($event->fresh());

        $this->assertSame(1, $approved->permit_version);
        $this->assertDatabaseHas('event_permit_versions', ['event_id' => $event->id, 'version_number' => 1, 'venue_name_snapshot' => $venue->name, 'superseded_at' => null]);

        $token = $organizer->createToken('permit-history')->plainTextToken;
        $this->withToken($token)->getJson("/api/v1/events/{$event->id}/permit-history")
            ->assertOk()
            ->assertJsonPath('versions.0.version_number', 1)
            ->assertJsonMissingPath('versions.0.confirmation_document_path')
            ->assertJsonMissingPath('versions.0.ppa_document_path');
    }

    public function test_future_date_and_retired_venue_are_rejected(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $venue = Venue::factory()->retired()->create();
        $payload = $this->proposalData($organization, $venue);
        $payload['venue_confirmation_date'] = today()->addDay()->toDateString();
        $token = $organizer->createToken('venue-test')->plainTextToken;

        $this->withToken($token)->post('/api/v1/events', $payload)->assertUnprocessable()->assertJsonValidationErrors('venue_confirmation_date');
        $payload['venue_confirmation_date'] = today()->toDateString();
        $this->withToken($token)->post('/api/v1/events', $payload)->assertUnprocessable()
            ->assertJsonFragment(['message' => 'Select an active on-campus venue from the catalog.']);
    }

    public function test_valid_off_campus_confirmation_can_be_submitted_without_a_catalog_venue(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $data = $this->proposalData($organization);
        $data['location_type'] = 'off-campus';
        $data['location_details'] = 'Kabacan Convention Center, National Highway, Kabacan';
        $data['venue_confirmation_office'] = 'Kabacan Convention Center Administration';
        $data['venue_confirmation_date'] = today()->toDateString();

        $event = app(EventProposalDraftService::class)->create(
            $organizer,
            $data,
            UploadedFile::fake()->create('proposal.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            UploadedFile::fake()->create('confirmation.pdf', 100, 'application/pdf')
        );

        $submitted = app(EventPermitService::class)->submit($event->fresh(), $organizer);

        $this->assertSame(Event::STATUS_SUBMITTED, $submitted->status);
        $this->assertNull($submitted->venue_id);
        $this->assertSame($data['location_details'], $submitted->location_details);
    }

    public function test_confirmation_upload_rejects_invalid_type_and_files_over_ten_megabytes(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $venue = Venue::factory()->create();
        $token = $organizer->createToken('venue-file-validation')->plainTextToken;
        $payload = $this->proposalData($organization, $venue);

        $this->withToken($token)->post('/api/v1/events', $payload + [
            'venue_confirmation_document' => UploadedFile::fake()->create('confirmation.exe', 100, 'application/octet-stream'),
        ])->assertUnprocessable()->assertInvalid('venue_confirmation_document');

        $this->withToken($token)->post('/api/v1/events', $payload + [
            'venue_confirmation_document' => UploadedFile::fake()->create('confirmation.pdf', 10241, 'application/pdf'),
        ])->assertUnprocessable()->assertInvalid('venue_confirmation_document');
    }

    public function test_osa_approval_rechecks_that_confirmation_evidence_still_exists(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $osa = $this->admin('Super Admin (OSA)');
        $venue = Venue::factory()->create();
        $event = $this->confirmedEvent($organization, $venue, [
            'venue_id' => null,
            'location_type' => 'off-campus',
            'location_details' => 'Kabacan Convention Center, National Highway, Kabacan',
        ]);
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        Storage::delete($event->venue_confirmation_document_path);

        try {
            $this->approveThroughAssignedOsaTask($event, $osa);
            $this->fail('Approval should fail when venue evidence is missing from private storage.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('venue confirmation evidence', $exception->getMessage());
            $this->assertSame(Event::STATUS_SUBMITTED, $event->fresh()->status);
            $this->assertDatabaseCount('event_permit_versions', 0);
        }
    }

    public function test_evidence_download_is_private_and_tenant_scoped(): void
    {
        [, $organization] = $this->hierarchy();
        [, $otherOrganization] = $this->hierarchy('Other College', 'OTHER');
        $owner = $this->admin('Society Admin', $organization);
        $outsider = $this->admin('Society Admin', $otherOrganization);
        $venue = Venue::factory()->create();
        Storage::put('venue-confirmations/evidence.pdf', 'evidence');
        $event = $this->confirmedEvent($organization, $venue, ['location_type' => 'off-campus', 'venue_id' => null, 'venue_confirmation_document_path' => 'venue-confirmations/evidence.pdf']);

        $this->get(route('dashboard.events.venue-evidence', $event))->assertRedirect();
        $this->actingAs($outsider)->get(route('dashboard.events.venue-evidence', $event))->assertForbidden();
        $this->actingAs($owner)->get(route('dashboard.events.venue-evidence', $event))->assertOk();
    }

    public function test_amendment_preserves_versions_and_revokes_scanner_sessions(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $osa = $this->admin('Super Admin (OSA)');
        $oldVenue = Venue::factory()->create();
        $event = $this->confirmedEvent($organization, $oldVenue, ['location_type' => 'off-campus', 'venue_id' => null]);
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $this->approveThroughAssignedOsaTask($event, $osa);
        $oldPermit = $event->fresh()->permitVersions()->firstOrFail();
        $session = ScannerSession::create(['event_id' => $event->id, 'scanner_user_id' => $organizer->id, 'token_id' => '123', 'issued_by' => $organizer->id, 'status' => ScannerSession::STATUS_ACTIVE, 'issued_at' => now(), 'expires_at' => now()->addDay()]);

        $token = $organizer->createToken('venue-amendment')->plainTextToken;
        $this->withToken($token)->postJson("/api/v1/events/{$event->id}/venue-amendment", [
            'reason' => 'Original hall became unavailable.',
        ])->assertOk()->assertJsonPath('event.amendment_pending', true);
        $this->assertNotNull($oldPermit->fresh()->superseded_at);
        $this->assertSame(ScannerSession::STATUS_REVOKED, $session->fresh()->status);
        Storage::assertExists($oldPermit->ppa_document_path);
        Storage::assertExists($oldPermit->confirmation_document_path);

        $this->travel(1)->seconds();
        $replacementData = $this->proposalData($organization);
        $replacementData['location_type'] = 'off-campus';
        $replacementData['location_details'] = 'USM Convention Center Annex';
        $replacementData['venue_confirmation_office'] = 'Convention Center Administration';
        $replacementData['venue_confirmation_date'] = today()->toDateString();
        $replacementData['venue_confirmation_reference_number'] = 'VC-200';
        $updated = app(EventProposalDraftService::class)->update(
            $event->fresh(),
            $organizer,
            $replacementData,
            UploadedFile::fake()->create('replacement.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('replacement-confirmation.pdf', 100, 'application/pdf')
        );
        app(EventPermitService::class)->submit($updated->fresh(), $organizer);
        $approved = $this->approveAvailableWorkflowTasks($updated->fresh());

        $this->assertSame(2, $approved->permit_version);
        $this->assertNull($approved->pending_venue_amendment_reason);
        $this->assertCount(2, $approved->permitVersions);
        $this->assertTrue($approved->workflowRun()->firstOrFail()->revisionCycles()->sole()->changes()->where('change_type', 'attachment')->exists());
    }

    public function test_off_campus_replacement_requires_new_evidence_and_preserves_old_permit_file(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $data = $this->proposalData($organization);
        $data['location_type'] = 'off-campus';
        $data['location_details'] = 'Original hall';
        $data['venue_confirmation_office'] = 'Original office';
        $data['venue_confirmation_date'] = today()->toDateString();
        $event = app(EventProposalDraftService::class)->create($organizer, $data, UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'), UploadedFile::fake()->create('old.pdf', 100, 'application/pdf'));
        app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $approved = $this->approveAvailableWorkflowTasks($event->fresh());
        $oldPath = $approved->permitVersions()->firstOrFail()->confirmation_document_path;
        app(EventPermitService::class)->beginVenueAmendment($approved, $organizer, 'Replace the off-campus hall.');

        $this->actingAs($organizer)->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'location_type' => 'off-campus',
            'location_details' => 'Replacement hall and address',
            'venue_confirmation_office' => 'Replacement office',
            'venue_confirmation_date' => today()->toDateString(),
        ])->assertOk();
        $this->actingAs($organizer)->post(route('dashboard.events.submit', $event))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'venue confirmation evidence'));
        $this->assertSame(Event::STATUS_REVISION_REQUESTED, $event->fresh()->status);
        Storage::assertExists($oldPath);
    }

    public function test_managed_venue_replacement_requires_fresh_review_even_for_the_same_custodian(): void
    {
        [, $organization] = $this->hierarchy();
        $osa = $this->admin('Super Admin (OSA)');
        $organizer = $this->admin('Society Admin', $organization);
        $original = Venue::factory()->create();
        $replacement = Venue::factory()->create();
        $this->configureVenueCustodian($original, $osa);
        $assignment = $original->custodianAssignments()->firstOrFail();
        $event = app(EventProposalDraftService::class)->create($organizer, $this->proposalData($organization, $original), UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'), null);
        app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $approved = $this->approveAvailableWorkflowTasks($event->fresh());
        $run = $approved->workflowRun;
        $oldTrailCount = $run->approvalTrails()->count();
        app(EventPermitService::class)->beginVenueAmendment($approved, $organizer, 'Use the replacement venue.');
        $run->update(['started_by' => null]);
        $this->travel(1)->seconds();
        $updated = app(EventProposalDraftService::class)->update($event->fresh(), $organizer, $this->proposalData($organization, $replacement), UploadedFile::fake()->create('replacement.pdf', 100, 'application/pdf'), null);

        try {
            app(EventPermitService::class)->submit($updated->fresh(), $organizer);
            $this->fail('The replacement venue needs its own Custodian assignment.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Venue Custodian', $exception->getMessage());
        }
        $this->assertSame(Event::STATUS_REVISION_REQUESTED, $updated->fresh()->status);
        $replacement->custodianAssignments()->attach($assignment);
        app(EventPermitService::class)->submit($updated->fresh(), $organizer);
        $custodianTask = $run->tasks()->where('assigned_role', 'venue_custodian')->firstOrFail();
        $this->assertSame($assignment->user_id, $custodianTask->assigned_user_id);
        $this->assertNotSame(ProposalWorkflowTask::STATUS_APPROVED, $custodianTask->status);
        $this->actingAs($osa)->get(route('dashboard.workflow-tasks.show', $custodianTask))
            ->assertOk()
            ->assertSee('What the organizer changed')
            ->assertSeeInOrder(['Venue', 'Before: '.$original->displayName(), 'After: '.$replacement->displayName()], false)
            ->assertDontSee('venue_id')
            ->assertDontSee('{&quot;value&quot;', false)
            ->assertDontSee('{"value"', false);
        $reapproved = $this->approveAvailableWorkflowTasks($updated->fresh());
        $this->assertSame(2, $reapproved->permit_version);
        $this->assertGreaterThan($oldTrailCount, $run->approvalTrails()->count());
    }

    public function test_amendment_without_a_new_venue_is_flagged_and_refused_before_approvers_are_resolved(): void
    {
        [, $organization] = $this->hierarchy();
        $osa = $this->admin('Super Admin (OSA)');
        $organizer = $this->admin('Society Admin', $organization);
        $venue = Venue::factory()->create();
        $this->configureVenueCustodian($venue, $osa);
        $event = app(EventProposalDraftService::class)->create($organizer, $this->proposalData($organization, $venue), UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'), null);
        app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $approved = $this->approveAvailableWorkflowTasks($event->fresh());
        app(EventPermitService::class)->beginVenueAmendment($approved, $organizer, 'Gym is booked.');

        $amending = $event->fresh();
        $this->assertNull($amending->venue_id);
        $this->assertNull($amending->canonicalPpaPacket->venue_id);
        $readiness = app(EventProposalSubmissionGuard::class)->readiness($amending);
        $this->assertFalse($readiness['is_submittable']);
        $this->assertContains('Choose the new venue before resubmitting.', array_column($readiness['issues'], 'message'));

        $taskStatuses = $amending->workflowRun->tasks()->pluck('status', 'id')->all();
        $osaNotifications = $osa->notifications()->count();

        try {
            app(EventPermitService::class)->submit($amending, $organizer);
            $this->fail('Resubmission without a replacement venue must be refused.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('the new venue', $exception->getMessage());
        }

        $this->assertSame(Event::STATUS_REVISION_REQUESTED, $event->fresh()->status);
        $this->assertSame($taskStatuses, $amending->workflowRun->tasks()->pluck('status', 'id')->all());
        $this->assertSame($osaNotifications, $osa->notifications()->count());

        $this->actingAs($organizer)->get(route('dashboard.events.permit-preview', $event))
            ->assertOk()
            ->assertSee('Venue change in progress.')
            ->assertSee('(superseded)');
        $this->actingAs($organizer)->get(route('dashboard.events.checklist', $event))
            ->assertOk()
            ->assertSeeInOrder(['Decision history', 'Venue change started', 'Gym is booked.']);
    }

    public function test_legacy_bound_run_gets_custodian_gate_when_amending_to_a_managed_venue(): void
    {
        [, $organization] = $this->hierarchy();
        $osa = $this->admin('Super Admin (OSA)');
        $organizer = $this->admin('Society Admin', $organization);
        $template = ProposalProcessTemplate::create(['name' => 'Legacy amendment', 'status' => 'active']);
        $version = ProposalProcessTemplateVersion::create(['template_id' => $template->id, 'version_number' => 1, 'status' => 'draft']);
        ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'unrelated_clearance', 'title' => 'Other Clearance', 'step_type' => 'clearance', 'display_order' => 1, 'condition_config' => ['assigned_role' => 'proponent', 'location_type' => 'off-campus']]);
        $security = ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'security', 'title' => 'Security', 'step_type' => 'clearance', 'display_order' => 2, 'condition_config' => ['assigned_role' => 'chief_security']]);
        $osaStep = ProposalProcessStep::create(['template_version_id' => $version->id, 'step_key' => 'osa', 'title' => 'OSA', 'step_type' => 'approval', 'display_order' => 3, 'is_gate' => true, 'condition_config' => ['assigned_role' => 'osa']]);
        ProposalProcessStepDependency::create(['step_id' => $osaStep->id, 'prerequisite_step_id' => $security->id]);
        ProposalTemplateApplicabilityRule::create(['template_version_id' => $version->id, 'priority' => 100, 'status' => 'active']);
        $version->update(['status' => 'published', 'published_at' => now()]);
        $data = $this->proposalData($organization);
        $data['location_type'] = 'off-campus';
        $data['location_details'] = 'Original off-campus hall';
        $data['venue_confirmation_office'] = 'Hall administration';
        $data['venue_confirmation_date'] = today()->toDateString();
        $event = app(EventProposalDraftService::class)->create($organizer, $data, UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'), UploadedFile::fake()->create('old.pdf', 100, 'application/pdf'));
        $event->update(['event_domain' => 'hr']);
        app(ProposalWorkflowService::class)->bindFirstSubmission($event->fresh(), $organizer);
        $event->update(['event_domain' => 'student_affairs']);
        app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $approved = $this->approveAvailableWorkflowTasks($event->fresh());
        $runId = $approved->workflowRun->id;
        app(VenueCustodianTemplateCutover::class)->apply();

        app(EventPermitService::class)->beginVenueAmendment($approved, $organizer, 'Replace the external venue.');
        $venue = Venue::factory()->create();
        $this->configureVenueCustodian($venue, $osa);
        $this->travel(1)->seconds();
        $updated = app(EventProposalDraftService::class)->update($event->fresh(), $organizer, $this->proposalData($organization, $venue), UploadedFile::fake()->create('new.pdf', 100, 'application/pdf'), null);
        app(EventPermitService::class)->submit($updated->fresh(), $organizer);
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $this->workflowTask($updated->fresh()->workflowRun, 'unrelated_clearance')->status);
        $completed = $this->approveAvailableWorkflowTasks($updated->fresh());

        $this->assertSame($runId, $completed->workflowRun->id);
        $this->assertSame($version->id, $completed->workflowRun->template_version_id);
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $completed->workflowRun->tasks->firstWhere('assigned_role', 'venue_custodian')->status);
        $this->assertSame(2, $completed->permit_version);
    }

    public function test_venue_amendment_reuses_workflow_run_and_requires_returned_task_reapproval(): void
    {
        [, $organization] = $this->hierarchy();
        $osa = $this->admin('Super Admin (OSA)');
        $organizer = $this->admin('Society Admin', $organization);
        $oldVenue = Venue::factory()->create();
        $newVenue = Venue::factory()->create();
        $this->configureVenueCustodian($newVenue, $osa);

        $oldVenueData = $this->proposalData($organization, $oldVenue);
        $oldVenueData['location_type'] = 'off-campus';
        $oldVenueData['venue_id'] = null;
        $oldVenueData['location_details'] = 'Original off-campus hall';
        $oldVenueData['venue_confirmation_office'] = 'Original venue office';
        $oldVenueData['venue_confirmation_reference_number'] = 'VC-099';
        $event = app(EventProposalDraftService::class)->create(
            $organizer,
            $oldVenueData,
            UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('confirmation.jpg', 100, 'image/jpeg')
        );

        app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $run = $event->fresh()->workflowRun()->firstOrFail();
        $approved = $this->approveAvailableWorkflowTasks($event->fresh());
        $oldPermit = $approved->permitVersions()->where('version_number', 1)->firstOrFail();
        $amendmentLink = route('dashboard.events.checklist', $approved).'#change-approved-venue';
        $this->actingAs($organizer)->get(route('dashboard.events.show', $approved))
            ->assertOk()->assertSee($amendmentLink, false);
        $this->get(route('dashboard.events.checklist', $approved))->assertOk()
            ->assertSee('id="change-approved-venue"', false)->assertDontSee('Your next step');
        $this->actingAs($osa)->get(route('dashboard.events.show', $approved))
            ->assertOk()->assertDontSee($amendmentLink, false);
        $initialTrailIds = ApprovalTrail::where('workflow_run_id', $run->id)
            ->orderBy('created_at')
            ->pluck('id')
            ->all();

        $organizerScope = app(ParticipationScopeService::class)->ensureOrganizerScope($approved->fresh());
        $assignment = EventScannerAssignment::create([
            'event_id' => $approved->id,
            'school_year_id' => $organizerScope->school_year_id ?: $approved->school_year_id,
            'event_participation_scope_id' => $organizerScope->id,
            'audience_scope_type' => $organizerScope->participant_type,
            'scanner_user_id' => $organizer->id,
            'assigned_by_user_id' => $organizer->id,
            'status' => EventScannerAssignment::STATUS_ACTIVE,
            'expires_at' => now()->addDay(),
            'max_devices' => 1,
        ]);
        $session = ScannerSession::create([
            'event_id' => $approved->id,
            'event_scanner_assignment_id' => $assignment->id,
            'assignment_id' => $assignment->id,
            'scanner_user_id' => $organizer->id,
            'token_id' => 'venue-amendment-session',
            'issued_by' => $organizer->id,
            'status' => ScannerSession::STATUS_ACTIVE,
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
            'device_id' => 'scanner-device-1',
            'device_fingerprint_hash' => hash('sha256', 'scanner-device-1'),
        ]);

        app(EventPermitService::class)->beginVenueAmendment($approved->fresh(), $organizer, 'Campus hall unavailable.');
        $this->actingAs($organizer)->get(route('dashboard.events.show', $approved))->assertOk()
            ->assertDontSee($amendmentLink, false);

        $cycle = $run->revisionCycles()->sole();
        $this->assertSame(ScannerSession::STATUS_REVOKED, $session->fresh()->status);
        $this->assertNotNull($oldPermit->fresh()->superseded_at);
        $this->assertSame($initialTrailIds, ApprovalTrail::where('workflow_run_id', $run->id)->orderBy('created_at')->pluck('id')->all());
        $this->assertSame('revision_requested', $run->fresh()->status);
        $this->assertSame(ProposalRevisionCycle::STATUS_OPEN, $cycle->status);
        $this->assertSame(1, $cycle->cycle_number);
        $this->assertSame('venue_amendment', data_get($cycle->metadata, 'kind'));
        $this->assertNull(data_get($cycle->baseline, 'venue_id'));
        $this->assertSame('confirmation.jpg', data_get($cycle->baseline, 'venue_confirmation_document_original_name'));
        $this->assertSame('venue', $cycle->items()->sole()->target_key);
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $this->workflowTask($run, 'adviser_endorsement')->status);
        $this->assertSame(ProposalWorkflowTask::STATUS_REVISION_REQUESTED, $this->workflowTask($run, 'security_clearance')->status);
        $this->assertSame(ProposalWorkflowTask::STATUS_REVISION_REQUESTED, $this->workflowTask($run, 'osa_review_and_approval')->status);

        $mobileToken = $organizer->createToken('scanner-phone', ['scanner-assignments'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($mobileToken)
            ->postJson("/api/v1/scanner/assignments/{$assignment->id}/activate", [
                'app_version' => '1.1.0',
                'device_id' => 'scanner-device-2',
            ])
            ->assertStatus(423)
            ->assertJsonFragment(['reason' => 'participant_ppa_locked']);

        $this->travel(1)->seconds();

        $updated = app(EventProposalDraftService::class)->update(
            $approved->fresh(),
            $organizer,
            $this->proposalData($organization, $newVenue),
            UploadedFile::fake()->create('replacement-proposal.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('replacement-confirmation.pdf', 100, 'application/pdf')
        );
        app(EventPermitService::class)->submit($updated->fresh(), $organizer);

        $securityTask = $this->workflowTask($run, 'security_clearance');
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $securityTask->status);
        $taskPage = $this->actingAs($securityTask->assignedUser)->get(route('dashboard.workflow-tasks.show', $securityTask));
        $taskPage->assertOk()->assertSeeInOrder(['Approval steps</h2>', 'Current workspace', 'Assignment summary</h2>'], false);
        $taskPage->viewData('task')->workflowRun->tasks->splice(0);
        $this->assertStringContainsString('No approval steps are available to display.', $taskPage->original->render());
        $osaTask = $this->workflowTask($run, 'osa_review_and_approval');
        $this->assertSame(ProposalWorkflowTask::STATUS_BLOCKED, $osaTask->status);
        $this->assertFalse($osa->notifications()->get()->contains(fn ($notice) => data_get($notice->data, 'kind') === 'workflow_task_resubmitted'
            && data_get($notice->data, 'workflow_task_id') === $osaTask->id));
        $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $this->workflowTask($run, 'adviser_endorsement')->status);
        $this->assertSame(ProposalRevisionCycle::STATUS_SUBMITTED, $cycle->fresh()->status);
        $this->assertTrue($cycle->changes()->where('field_key', 'venue_id')->exists());

        $replacement = $this->approveAvailableWorkflowTasks($updated->fresh());
        $this->assertTrue($osa->notifications()->get()->contains(fn ($notice) => data_get($notice->data, 'kind') === 'workflow_task_unblocked'
            && data_get($notice->data, 'workflow_task_id') === $osaTask->id));
        $finalNotices = $organizer->notifications()->get()->pluck('data')->filter(fn (array $data): bool => in_array($data['kind'], ['final_permit_approved', 'permit-version-created', 'venue-amendment-approved'], true)
            || (data_get($data, 'workflow_task_id') === $osaTask->id && in_array($data['kind'], ['workflow_task_approved', 'workflow_advanced'], true)));
        $this->assertEqualsCanonicalizing(['Digital permit approved', 'Venue Amendment Approved'], $finalNotices->pluck('title')->all());

        $this->assertSame($run->id, $replacement->workflowRun()->firstOrFail()->id);
        $this->assertSame(2, $replacement->permit_version);
        $this->assertNull($replacement->pending_venue_amendment_reason);
        $this->assertDatabaseHas('event_permit_versions', [
            'event_id' => $event->id,
            'version_number' => 2,
            'venue_id' => $newVenue->id,
            'superseded_at' => null,
        ]);
        Auth::forgetGuards();
        $this->withToken($mobileToken)
            ->postJson("/api/v1/scanner/assignments/{$assignment->id}/activate", ['app_version' => '1.1.0', 'device_id' => 'scanner-device-2'])
            ->assertOk();
        $this->assertGreaterThan(count($initialTrailIds), ApprovalTrail::where('workflow_run_id', $run->id)->count());
    }

    public function test_amendment_requires_a_reason_and_cannot_start_on_the_first_event_day(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $osa = $this->admin('Super Admin (OSA)');
        $venue = Venue::factory()->create();
        $event = $this->confirmedEvent($organization, $venue);
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $this->approveThroughAssignedOsaTask($event, $osa);

        try {
            app(EventPermitService::class)->beginVenueAmendment($event->fresh(), $organizer, '   ');
            $this->fail('An amendment reason should be required.');
        } catch (DomainException $exception) {
            $this->assertSame('An amendment reason is required.', $exception->getMessage());
        }

        $event->eventDays()->update(['date' => today()]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Venue amendments must begin before the first event day.');
        app(EventPermitService::class)->beginVenueAmendment($event->fresh(), $organizer, 'Same-day venue change.');
    }

    public function test_amendment_rolls_back_permit_supersession_and_session_revocation_when_a_cycle_is_already_open(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $osa = $this->admin('Super Admin (OSA)');
        $event = $this->confirmedEvent($organization, Venue::factory()->create());
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $approved = $this->approveThroughAssignedOsaTask($event, $osa);
        $permit = $approved->permitVersions()->sole();
        $run = $approved->workflowRun()->firstOrFail();
        $task = $run->tasks()->sole();
        $session = ScannerSession::create([
            'event_id' => $approved->id,
            'scanner_user_id' => $organizer->id,
            'token_id' => 'amendment-rollback-session',
            'issued_by' => $organizer->id,
            'status' => ScannerSession::STATUS_ACTIVE,
            'issued_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        ProposalRevisionCycle::create([
            'workflow_run_id' => $run->id,
            'cycle_number' => 1,
            'status' => ProposalRevisionCycle::STATUS_OPEN,
            'opened_by_task_id' => $task->id,
            'organizer_user_id' => $organizer->id,
            'confirmation_owner_id' => $osa->id,
            'overall_remarks' => 'Existing cycle blocks amendment.',
            'baseline' => [],
            'opened_at' => now(),
        ]);

        try {
            app(EventPermitService::class)->beginVenueAmendment($approved, $organizer, 'Try a replacement hall.');
            $this->fail('The existing revision cycle should block a new venue amendment.');
        } catch (DomainException $exception) {
            $this->assertSame('This approval already has an open revision cycle.', $exception->getMessage());
        }

        $this->assertSame(Event::STATUS_APPROVED, $approved->fresh()->status);
        $this->assertNull($permit->fresh()->superseded_at);
        $this->assertSame(ScannerSession::STATUS_ACTIVE, $session->fresh()->status);
    }

    public function test_rejected_amendment_does_not_reactivate_the_superseded_permit(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $osa = $this->admin('Super Admin (OSA)');
        $oldVenue = Venue::factory()->create();
        $newVenue = Venue::factory()->create();
        $this->configureVenueCustodian($newVenue, $osa);
        $newVenue->custodianAssignments()->firstOrFail()->update(['school_year_id' => null]);
        $event = $this->confirmedEvent($organization, $oldVenue);
        EventEvaluationForm::createForEvent($event, $organizer, EvaluationQuestions::defaultSchema(), 'Evaluation');
        $this->approveThroughAssignedOsaTask($event, $osa);
        app(EventPermitService::class)->beginVenueAmendment($event->fresh(), $organizer, 'Move to the alternate hall.');

        $this->travel(1)->seconds();
        $updated = app(EventProposalDraftService::class)->update(
            $event->fresh(),
            $organizer,
            $this->proposalData($organization, $newVenue),
            UploadedFile::fake()->create('rejected-replacement.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('rejected-replacement-evidence.pdf', 100, 'application/pdf')
        );
        app(EventPermitService::class)->submit($updated->fresh(), $organizer);
        $returnedTask = ProposalWorkflowTask::query()
            ->where('workflow_run_id', $event->workflowRun()->firstOrFail()->id)
            ->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)
            ->firstOrFail();
        app(ProposalWorkflowTaskService::class)->decide(
            $returnedTask,
            $returnedTask->assignedUser,
            ProposalWorkflowTask::DECISION_REJECTED,
            'The replacement venue is not acceptable.'
        );
        $rejected = $event->fresh();

        $this->assertSame(Event::STATUS_REJECTED, $rejected->status);
        $this->assertSame(1, $rejected->permit_version);
        $this->assertFalse($rejected->permitVersions()->whereNull('superseded_at')->exists());
    }

    public function test_hr_events_are_exempt(): void
    {
        [, $organization] = $this->hierarchy('HR College', 'HRORG', 'hr_unit');
        $hr = $this->admin('HR Admin', $organization);
        $event = app(EventProposalDraftService::class)->create($hr, $this->proposalData($organization), null, null);

        $this->assertSame('hr', $event->event_domain);
        $this->assertSame(Event::STATUS_APPROVED, $event->status);
        $this->assertNull($event->venue_id);
    }

    public function test_api_lists_only_active_venues_and_returns_structured_confirmation_data(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $activeVenue = Venue::factory()->create();
        Venue::factory()->retired()->create();
        $token = $organizer->createToken('venue-api')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/venues')
            ->assertOk()->assertJsonCount(1, 'venues')->assertJsonPath('venues.0.id', $activeVenue->id);

        $event = $this->confirmedEvent($organization, $activeVenue, ['status' => Event::STATUS_DRAFT]);
        $this->withToken($token)->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('events.0.venue.id', $activeVenue->id)
            ->assertJsonPath('events.0.venue_confirmation.office', null)
            ->assertJsonPath('events.0.venue_confirmation.evidence_available', false)
            ->assertJsonPath('events.0.permit_version', 0)
            ->assertJsonPath('events.0.amendment_pending', false)
            ->assertJsonMissingPath('events.0.venue_confirmation_document_path');
    }

    public function test_compatibility_api_update_clears_off_campus_evidence_from_a_draft(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $data = array_replace($this->proposalData($organization), [
            'location_type' => 'off-campus',
            'location_details' => 'External venue',
            'venue_confirmation_office' => 'External office',
            'venue_confirmation_date' => today()->toDateString(),
        ]);
        $event = app(EventProposalDraftService::class)->create(
            $organizer, $data, null, UploadedFile::fake()->create('external.pdf', 10, 'application/pdf'),
        );
        $path = $event->venue_confirmation_document_path;
        Storage::assertExists($path);

        $venue = Venue::factory()->create();
        $token = $organizer->createToken('venue-update')->plainTextToken;
        $this->withToken($token)->patchJson('/api/v1/events/'.$event->id, $this->proposalData($organization, $venue))
            ->assertOk()
            ->assertJsonPath('event.venue_confirmation.evidence_available', false);

        $event->refresh();
        $this->assertNull($event->venue_confirmation_document_path);
        $this->assertNull($event->canonicalPpaPacket->venue_confirmation_document_path);
        $this->assertNull($event->canonicalPpaPacket->venue_confirmation_office);
        Storage::assertMissing($path);
    }

    public function test_failed_draft_transaction_removes_new_uploads(): void
    {
        [, $organization] = $this->hierarchy();
        $organizer = $this->admin('Society Admin', $organization);
        $venue = Venue::factory()->create();
        $data = $this->proposalData($organization, $venue);
        $data['event_days'] = [['date' => null, 'start_time' => '08:00', 'end_time' => '12:00']];

        try {
            app(EventProposalDraftService::class)->create(
                $organizer,
                $data,
                UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('confirmation.pdf', 100, 'application/pdf')
            );
            $this->fail('The invalid event day should fail the transaction.');
        } catch (\Throwable) {
            $this->assertDatabaseCount('events', 0);
            $this->assertSame([], Storage::allFiles('proposal-documents'));
            $this->assertSame([], Storage::allFiles('venue-confirmations'));
        }
    }

    /** @return array{College, Organization} */
    private function hierarchy(string $collegeName = 'CEIT', string $acronym = 'PSITS', string $type = 'society'): array
    {
        $university = University::firstOrCreate(['domain' => 'usm.edu.ph'], ['name' => 'USM']);
        $college = College::create(['university_id' => $university->id, 'name' => $collegeName, 'code' => $acronym.'-C']);
        $department = Department::create([
            'college_id' => $college->id,
            'name' => "{$acronym} Department",
            'code' => $acronym.'-D',
            'status' => 'active',
        ]);
        $organization = Organization::create(['college_id' => $college->id, 'department_id' => $department->id, 'name' => $acronym, 'acronym' => $acronym, 'type' => $type, 'status' => 'active']);

        return [$college, $organization];
    }

    public function test_custodian_sees_overlapping_events_when_deciding(): void
    {
        [, $organization] = $this->hierarchy();
        $osa = $this->admin('Super Admin (OSA)');
        $organizer = $this->admin('Society Admin', $organization);
        $venue = Venue::factory()->create();
        $this->configureVenueCustodian($venue, $osa);
        $event = app(EventProposalDraftService::class)->create($organizer, $this->proposalData($organization, $venue), UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'), null);
        app(EventPermitService::class)->submit($event->fresh(), $organizer);
        $task = $event->fresh()->workflowRun->tasks()->where('assigned_role', 'venue_custodian')->firstOrFail();
        $task->update(['status' => ProposalWorkflowTask::STATUS_AVAILABLE, 'available_at' => now()]);
        $custodian = User::findOrFail($task->assigned_user_id);

        $this->actingAs($custodian)->get(route('dashboard.workflow-tasks.show', $task))->assertOk()
            ->assertSee('No other recorded events at this time');

        $day = $event->fresh()->eventDays()->firstOrFail();
        $other = $this->confirmedEvent($organization, $venue, ['title' => 'Rival Assembly', 'status' => Event::STATUS_APPROVED]);
        $other->eventDays()->update(['date' => $day->date, 'start_time' => $day->start_time, 'end_time' => $day->end_time]);

        $this->get(route('dashboard.workflow-tasks.show', $task))->assertOk()
            ->assertSeeInOrder(['Other events use this venue at this time', 'Rival Assembly', 'Occupied', 'Review outcome']);
    }

    private function configureVenueCustodian(Venue $venue, User $actor): void
    {
        $user = User::factory()->create();
        $assignment = app(AdminAssignmentService::class)->createAssignment($user, 'Venue Custodian', null, null, '2026-2027', null, null, 'Custodian', $actor, false);
        $venue->custodianAssignments()->attach($assignment);
    }

    private function admin(string $role, ?Organization $organization = null): User
    {
        $user = User::factory()->create();
        app(AdminAssignmentService::class)->createAssignment(user: $user, roleName: $role, organization: $role === 'Super Admin (OSA)' ? null : $organization, college: $role === 'Super Admin (OSA)' ? null : $organization?->college, academicYear: '2026-2027', termStart: today()->subMonth()->toDateString(), termEnd: today()->addYear()->toDateString(), positionTitle: 'Test Admin', approvedBy: $user, isPrimaryAdmin: ! AdminAssignment::where('role_name', $role)->where('status', AdminAssignment::STATUS_ACTIVE)->exists());

        if ($organization && $role !== 'Super Admin (OSA)' && $organization->type !== 'hr_unit') {
            $this->ensureWorkflowApprovers($organization, $user);
        }

        return $user->fresh();
    }

    private function ensureWorkflowApprovers(Organization $organization, User $president): void
    {
        $schoolYear = SchoolYear::firstOrCreate(
            ['label' => '2026-2027'],
            [
                'starts_on' => today()->subMonths(3),
                'ends_on' => today()->addMonths(9),
                'status' => SchoolYear::STATUS_ACTIVE,
                'activated_at' => now(),
            ],
        );

        $organization->loadMissing(['college', 'department']);
        $department = $organization->department;

        $secretary = User::factory()->create([
            'college_id' => $organization->college_id,
            'department_id' => $department?->id,
            'email' => 'secretary.'.uniqid().'@usm.edu.ph',
        ]);
        $adviser = User::factory()->create([
            'college_id' => $organization->college_id,
            'department_id' => $department?->id,
            'user_type' => 'faculty',
            'email' => 'adviser.'.uniqid().'@usm.edu.ph',
        ]);

        if (! OrganizationOfficerRoster::where('organization_id', $organization->id)->where('school_year_id', $schoolYear->id)->where('status', OrganizationOfficerRoster::STATUS_VERIFIED)->exists()) {
            $roster = OrganizationOfficerRoster::create([
                'organization_id' => $organization->id,
                'school_year_id' => $schoolYear->id,
                'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
                'submitted_by' => $president->id,
                'submitted_at' => now()->subDays(4),
                'verified_by' => $adviser->id,
                'verified_at' => now()->subDays(3),
            ]);

            foreach ([
                [$president, OrganizationOfficer::POSITION_PRESIDENT, 'President'],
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
        }

        if ($department) {
            $chair = User::factory()->create([
                'college_id' => $organization->college_id,
                'department_id' => $department->id,
                'user_type' => 'faculty',
                'email' => 'chair.'.uniqid().'@usm.edu.ph',
            ]);
            $this->institutionalAssignment($chair, 'Department Chairperson', 'Chairperson', $schoolYear, $organization->college, $department);
        }

        $dean = User::factory()->create([
            'college_id' => $organization->college_id,
            'user_type' => 'faculty',
            'email' => 'dean.'.uniqid().'@usm.edu.ph',
        ]);
        $this->institutionalAssignment($dean, 'College Dean', 'Dean', $schoolYear, $organization->college);

        $security = User::factory()->create(['email' => 'security.'.uniqid().'@usm.edu.ph']);
        $security->assignRole('Chief Security');
        $this->institutionalAssignment($security, 'Chief Security', 'Chief Security Officer', $schoolYear);

        if (! User::role('Super Admin (OSA)')->exists()) {
            $osa = User::factory()->create(['email' => 'osa.'.uniqid().'@usm.edu.ph']);
            $osa->assignRole('Super Admin (OSA)');
            $this->institutionalAssignment($osa, 'Super Admin (OSA)', 'OSA Workflow Approver', $schoolYear);
        }
    }

    private function institutionalAssignment(
        User $user,
        string $roleName,
        string $positionTitle,
        SchoolYear $schoolYear,
        ?College $college = null,
        ?Department $department = null,
    ): void {
        if (AdminAssignment::where('role_name', $roleName)
            ->where('academic_year', $schoolYear->label)
            ->where('college_id', $college?->id)
            ->where('department_id', $department?->id)
            ->where('status', AdminAssignment::STATUS_ACTIVE)
            ->exists()) {
            return;
        }

        $isPrimary = ! AdminAssignment::where('role_name', $roleName)
            ->where('academic_year', $schoolYear->label)
            ->where('college_id', $college?->id)
            ->where('status', AdminAssignment::STATUS_ACTIVE)
            ->where('is_primary_admin', true)
            ->exists();

        AdminAssignment::create([
            'user_id' => $user->id,
            'role_name' => $roleName,
            'position_title' => $positionTitle,
            'college_id' => $college?->id,
            'department_id' => $department?->id,
            'school_year_id' => $schoolYear->id,
            'academic_year' => $schoolYear->label,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => $isPrimary,
            'approved_at' => now(),
        ]);
    }

    private function approveThroughAssignedOsaTask(Event $event, User $osa): Event
    {
        $template = ProposalProcessTemplate::create([
            'name' => 'Assigned OSA Permit Test '.uniqid(),
            'status' => ProposalProcessTemplate::STATUS_ACTIVE,
        ]);
        $version = ProposalProcessTemplateVersion::create([
            'template_id' => $template->id,
            'version_number' => 1,
            'status' => ProposalProcessTemplateVersion::STATUS_DRAFT,
        ]);
        $step = ProposalProcessStep::create([
            'template_version_id' => $version->id,
            'step_key' => 'osa_final_approval',
            'title' => 'OSA Final Permit Approval',
            'step_type' => ProposalProcessStep::TYPE_APPROVAL,
            'phase' => 'permit',
            'display_order' => 1,
            'is_required' => true,
            'is_gate' => true,
            'condition_config' => ['assigned_role' => 'osa', 'assigned_scope' => 'university'],
        ]);
        $version->update([
            'status' => ProposalProcessTemplateVersion::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $run = ProposalWorkflowRun::create([
            'event_id' => $event->id,
            'template_version_id' => $version->id,
            'status' => ProposalWorkflowRun::STATUS_IN_PROGRESS,
            'started_by' => $osa->id,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);
        $task = ProposalWorkflowTask::create([
            'workflow_run_id' => $run->id,
            'process_step_id' => $step->id,
            'status' => ProposalWorkflowTask::STATUS_AVAILABLE,
            'display_order' => 1,
            'step_key' => $step->step_key,
            'step_type' => $step->step_type,
            'title' => $step->title,
            'assigned_user_id' => $osa->id,
            'assigned_role' => 'osa',
            'assigned_scope' => 'university',
            'available_at' => now(),
            'metadata' => [
                'assignment' => [
                    'role_key' => 'osa',
                    'scope_key' => 'university',
                    'assigned_user_snapshot' => [
                        'id' => $osa->id,
                        'name' => $osa->name,
                        'email' => $osa->email,
                    ],
                ],
            ],
        ]);

        app(ProposalWorkflowTaskService::class)->decide(
            $task,
            $osa,
            ProposalWorkflowTask::DECISION_APPROVED,
            'Approved through the assigned OSA Workflow Task.'
        );

        return $event->fresh();
    }

    private function approveAvailableWorkflowTasks(Event $event): Event
    {
        $workflowTasks = app(ProposalWorkflowTaskService::class);
        $run = $event->workflowRun()->firstOrFail();

        while ($task = ProposalWorkflowTask::query()
            ->with(['assignedUser', 'processStep', 'workflowRun.event'])
            ->where('workflow_run_id', $run->id)
            ->where('status', ProposalWorkflowTask::STATUS_AVAILABLE)
            ->orderBy('display_order')
            ->first()) {
            $workflowTasks->decide($task, $task->assignedUser, ProposalWorkflowTask::DECISION_APPROVED, 'Approved for venue amendment workflow coverage.');
        }

        return $event->fresh();
    }

    private function workflowTask(ProposalWorkflowRun $run, string $stepKey): ProposalWorkflowTask
    {
        return ProposalWorkflowTask::query()
            ->where('workflow_run_id', $run->id)
            ->where('step_key', $stepKey)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function proposalData(Organization $organization, ?Venue $venue = null): array
    {
        return [
            'organization_id' => $organization->id,
            'parent_event_id' => null,
            'title' => 'Venue Confirmation Event',
            'proposal_category' => 'activity',
            'canonical_packet' => [
                'activity_role' => CanonicalPpaPacket::ROLE_ORGANIZER,
                'proponent_name' => 'Venue Secretary',
                'proponent_position' => 'Secretary',
                'proponent_organization' => $organization->name,
                'proponent_email' => 'venue.secretary@usm.edu.ph',
                'proponent_contact_number' => '09170000000',
                'rationale' => 'Venue confirmation coverage requires a complete packet.',
                'general_objective' => 'Validate venue confirmation before submission.',
                'specific_objectives' => ['Prepare the venue request', 'Submit the packet'],
                'methodology' => 'Coordinate with the venue office and submit the packet.',
                'program_activities' => [[
                    'date' => today()->addMonth()->toDateString(),
                    'start_time' => '08:00',
                    'end_time' => '12:00',
                    'session_name' => 'Session 1',
                    'time' => '08:00–12:00',
                    'activity' => 'Venue Confirmation Event',
                    'person_in_charge' => 'Venue Secretary',
                ]],
                'expected_output' => 'A complete event packet with venue details.',
            ],
            'start_date' => today()->addMonth()->toDateString(),
            'end_date' => today()->addMonth()->toDateString(),
            'location_type' => 'on-campus',
            'location_details' => null,
            'venue_id' => $venue?->id,
            'venue_confirmation_office' => $venue?->managing_office,
            'venue_confirmation_date' => $venue ? today()->toDateString() : null,
            'venue_confirmation_reference_number' => $venue ? 'VC-100' : null,
            'target_demographics' => [
                'implementing_office' => $organization->name,
                'target_participants' => 'Venue confirmation participants',
            ],
            'budget_allocations' => [
                'source_of_fund' => 'Organization fund',
                'budget_cost' => 1500,
            ],
            'resolution_number' => null,
            'event_days' => [[
                'date' => today()->addMonth()->toDateString(),
                'start_time' => '08:00',
                'end_time' => '12:00',
            ]],
            'evaluation_questions' => EvaluationQuestions::defaultSchema(),
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function confirmedEvent(Organization $organization, Venue $venue, array $overrides = []): Event
    {
        Storage::put('proposal-documents/proposal.pdf', 'ppa');
        Storage::put('venue-confirmations/confirmation.pdf', 'evidence');
        $event = Event::create(array_merge(['organization_id' => $organization->id, 'title' => 'Approved Venue Event', 'proposal_category' => 'activity', 'status' => Event::STATUS_SUBMITTED, 'lifecycle_phase' => 'scheduled', 'event_domain' => 'student_affairs', 'start_date' => today()->addMonth(), 'end_date' => today()->addMonth(), 'location_type' => 'on-campus', 'venue_id' => $venue->id, 'location_details' => $venue->displayName(), 'venue_confirmation_office' => $venue->managing_office, 'venue_confirmation_date' => today(), 'venue_confirmation_reference_number' => 'VC-100', 'venue_confirmation_document_path' => 'venue-confirmations/confirmation.pdf', 'venue_confirmation_document_original_name' => 'confirmation.pdf', 'proposal_document_path' => 'proposal-documents/proposal.pdf', 'proposal_document_original_name' => 'proposal.pdf'], $overrides));
        EventDay::create(['event_id' => $event->id, 'day_number' => 1, 'date' => today()->addMonth(), 'start_time' => '08:00', 'end_time' => '12:00']);
        CanonicalPpaPacket::factory()->for($event)->create([
            'proposal_category' => 'activity',
            'title' => $event->title,
            'proponent_name' => 'Venue Secretary',
            'proponent_position' => 'Secretary',
            'proponent_organization' => $organization->name,
            'proponent_email' => 'venue.secretary@usm.edu.ph',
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
            'rationale' => 'Venue approval requires a complete packet.',
            'general_objective' => 'Approve the venue-confirmed packet.',
            'specific_objectives' => ['Prepare the venue request', 'Submit the packet'],
            'methodology' => 'Coordinate with the venue office and submit the packet.',
            'program_activities' => [[
                'date' => today()->addMonth()->toDateString(),
                'start_time' => '08:00',
                'end_time' => '12:00',
                'session_name' => 'Session 1',
                'time' => '08:00–12:00',
                'activity' => $event->title,
                'person_in_charge' => 'Venue Secretary',
            ]],
            'expected_output' => 'A complete approved packet.',
            'beneficiaries' => 'Venue confirmation participants',
            'budget_breakdown' => [['item' => 'Overall total', 'amount' => '1500.00']],
        ]);

        return $event;
    }
}
