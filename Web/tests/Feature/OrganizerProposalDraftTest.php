<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CanonicalPpaAttachment;
use App\Models\CanonicalPpaPacket;
use App\Models\College;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventPermitVersion;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\ProposalWorkflowRun;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Models\Venue;
use App\Services\AdminAssignmentService;
use App\Services\EventProposalSubmissionGuard;
use App\Support\EventEvaluationForm;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrganizerProposalDraftTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organizer;

    private User $organizerAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $university = University::create([
            'name' => 'University of Southern Mindanao',
            'domain' => 'usm.edu.ph',
        ]);

        $college = College::create([
            'university_id' => $university->id,
            'name' => 'College of Information Technology',
            'code' => 'CIT',
        ]);

        SchoolYear::create([
            'label' => '2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-03-31',
            'status' => SchoolYear::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);

        $this->organizer = Organization::create([
            'college_id' => $college->id,
            'name' => 'Information Systems Society',
            'acronym' => 'ISS',
            'type' => 'society',
            'status' => 'active',
        ]);

        $this->organizerAdmin = $this->createOrganizerAdmin($this->organizer, 'organizer');
    }

    public function test_a_verified_officer_can_delete_a_private_draft_and_its_files_and_keep_the_audit(): void
    {
        Storage::fake('local');
        $event = $this->startDraft();
        $this->verifyDraftOfficer($event);
        $paths = ['proposal-documents/draft.pdf', 'venue-confirmations/draft.pdf', 'ppa-attachments/draft.pdf'];
        foreach ($paths as $path) {
            Storage::put($path, 'draft content');
        }
        $event->update([
            'title' => 'Draft for deletion',
            'proposal_document_path' => $paths[0],
            'venue_confirmation_document_path' => $paths[1],
        ]);
        $packet = $event->canonicalPpaPacket;
        $attachment = CanonicalPpaAttachment::factory()->for($packet, 'packet')->create(['path' => $paths[2]]);
        $scope = $event->participationScopes()->create([
            'organization_id' => $event->organization_id,
            'participation_role' => EventParticipationScope::ROLE_ORGANIZER,
            'ppa_status' => EventParticipationScope::PPA_DRAFT,
        ]);
        $day = $event->eventDays()->create(['day_number' => 1, 'date' => today(), 'start_time' => '08:00', 'end_time' => '12:00']);
        $session = $day->sessions()->create([
            'session_number' => 1,
            'name' => 'Morning session',
            'start_time' => '08:00',
            'end_time' => '12:00',
        ]);
        $url = route('dashboard.proposal-drafts.destroy', $event);

        $this->get(route('dashboard.proposal-drafts.edit', $event))
            ->assertOk()->assertSee('action="'.$url.'"', false)->assertSee('data-confirm-destructive', false);
        $this->delete($url)
            ->assertRedirect(route('dashboard.events'))->assertSessionHas('success', 'Proposal draft deleted.');

        foreach ([$event, $packet, $attachment, $scope, $day, $session] as $record) {
            $this->assertModelMissing($record);
        }
        Storage::assertMissing($paths);
        $audit = AuditLog::where('target_id', $event->id)->where('action', 'delete-organizer-proposal-draft')->sole();
        $this->assertSame($this->organizerAdmin->id, $audit->admin_id);
        $this->assertSame($event->title, $audit->details['title']);
        $this->assertSame($this->organizer->id, $audit->details['organization_id']);
        $this->assertSame('draft deleted', $audit->details['reason']);
    }

    #[DataProvider('protectedDraftStates')]
    public function test_a_protected_proposal_cannot_be_deleted(string $state): void
    {
        $event = $this->startDraft();
        $this->verifyDraftOfficer($event, OrganizationOfficer::POSITION_PRESIDENT);

        match ($state) {
            'run' => ProposalWorkflowRun::factory()->for($event)->create(),
            'submission marker' => $event->participationScopes()->create([
                'organization_id' => $event->organization_id,
                'participation_role' => EventParticipationScope::ROLE_ORGANIZER,
                'submitted_at' => now(),
            ]),
            'submission audit' => AuditLog::create([
                'target_id' => $event->id,
                'admin_id' => $this->organizerAdmin->id,
                'action' => 'event-proposal-submitted',
            ]),
            'invitation' => $event->participationScopes()->create([
                'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
                'status' => EventParticipationScope::STATUS_REVOKED,
            ]),
            'notification' => $this->organizerAdmin->notifications()->forceCreate([
                'id' => (string) Str::uuid(),
                'id' => (string) Str::uuid(),
                'type' => 'event-update',
                'data' => ['event_id' => $event->id],
            ]),
            default => $event->update(['status' => $state]),
        };

        $url = route('dashboard.proposal-drafts.destroy', $event);
        $this->get(route('dashboard.proposal-drafts.edit', $event))->assertOk()->assertDontSee('action="'.$url.'"', false);
        $this->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors('delete_draft');
        $this->assertModelExists($event);
        $this->assertDatabaseMissing('audit_logs', ['target_id' => $event->id, 'action' => 'delete-organizer-proposal-draft']);
    }

    public static function protectedDraftStates(): array
    {
        return [
            [Event::STATUS_SUBMITTED],
            [Event::STATUS_REVISION_REQUESTED],
            [Event::STATUS_APPROVED],
            ['run'],
            ['submission marker'],
            ['submission audit'],
            ['invitation'],
            ['notification'],
        ];
    }

    public function test_only_a_verified_officer_with_editor_access_can_delete_a_draft(): void
    {
        $event = $this->startDraft();
        $url = route('dashboard.proposal-drafts.destroy', $event);
        $this->get(route('dashboard.proposal-drafts.edit', $event))->assertOk()->assertDontSee('action="'.$url.'"', false);
        $this->delete($url)->assertForbidden();
        $this->verifyDraftOfficer($event);

        $outsider = $this->createOrganizerAdmin(Organization::create([
            'college_id' => $this->organizer->college_id,
            'name' => 'Other Society',
            'acronym' => 'OS',
            'type' => 'society',
            'status' => 'active',
        ]), 'outsider');
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $student = User::factory()->create()->assignRole('Student');
        foreach ([$outsider, $osa, $student] as $user) {
            $this->actingAs($user)->delete($url)->assertForbidden();
        }
        $this->assertModelExists($event);
    }

    public function test_deleting_a_draft_preserves_files_referenced_by_another_record(): void
    {
        Storage::fake('local');
        $event = $this->startDraft();
        $this->verifyDraftOfficer($event);
        $path = 'ppa-attachments/shared.pdf';
        Storage::put($path, 'shared');
        $event->update(['proposal_document_path' => $path]);
        $otherEvent = Event::factory()->create();
        $otherEvent->participationScopes()->create(['ppa_softcopy_path' => $path]);

        $this->delete(route('dashboard.proposal-drafts.destroy', $event))->assertSessionHasNoErrors();

        $this->assertModelMissing($event);
        Storage::assertExists($path);
    }

    private function verifyDraftOfficer(Event $event, string $position = OrganizationOfficer::POSITION_SECRETARY): void
    {
        $roster = OrganizationOfficerRoster::create([
            'organization_id' => $event->organization_id,
            'school_year_id' => $event->school_year_id,
            'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);
        $roster->officers()->create([
            'user_id' => $this->organizerAdmin->id,
            'position_key' => $position,
            'position_title' => ucfirst($position),
        ]);
    }

    public function test_an_organizer_can_start_an_empty_draft_without_creating_downstream_records(): void
    {
        $this->actingAs($this->organizerAdmin)
            ->post(route('dashboard.proposal-drafts.start'))
            ->assertRedirect();

        $event = Event::firstOrFail();
        $packet = $event->canonicalPpaPacket;

        $this->assertSame($this->organizer->id, $event->organization_id);
        $this->assertSame(Event::STATUS_DRAFT, $event->status);
        $this->assertNull($event->title);
        $this->assertNull($event->start_date);
        $this->assertNull($event->end_date);
        $this->assertNull($event->location_type);
        $this->assertNull($event->proposal_document_path);
        $this->assertNull($event->venue_confirmation_document_path);
        $this->assertNotNull($event->school_year_id);
        $this->assertNotNull($event->proponent_user_id);
        $this->assertNotNull($packet);
        $this->assertSame(CanonicalPpaPacket::ROLE_ORGANIZER, $packet->activity_role);
        $this->assertSame($this->organizerAdmin->id, $packet->prepared_by_user_id);
        $this->assertSame($this->organizer->name, $packet->proponent_organization);
        $this->assertDatabaseCount('event_days', 0);
        $this->assertDatabaseCount('evaluation_form_versions', 0);
        $this->assertDatabaseCount('event_participation_scopes', 0);
        $this->assertDatabaseCount('proposal_workflow_runs', 0);
        $this->assertDatabaseCount('proposal_workflow_tasks', 0);
    }

    public function test_autosave_uses_patch_semantics_allows_clearing_and_is_idempotent(): void
    {
        $event = $this->startDraft();

        $payload = [
            'title' => 'Systems Congress',
            'canonical_packet' => [
                'rationale' => 'Bring student systems leaders together.',
            ],
        ];

        $this->actingAs($this->organizerAdmin)
            ->patch(route('dashboard.proposal-drafts.save', $event), $payload)
            ->assertRedirect(route('dashboard.proposal-drafts.edit', $event));

        $this->actingAs($this->organizerAdmin)
            ->patch(route('dashboard.proposal-drafts.save', $event), $payload)
            ->assertRedirect(route('dashboard.proposal-drafts.edit', $event));

        $event->refresh();
        $packet = $event->canonicalPpaPacket()->firstOrFail();
        $this->assertSame('Systems Congress', $event->title);
        $this->assertSame('Bring student systems leaders together.', $packet->rationale);
        $this->assertDatabaseCount('canonical_ppa_packets', 1);

        $this->actingAs($this->organizerAdmin)
            ->patch(route('dashboard.proposal-drafts.save', $event), [
                'title' => '',
                'canonical_packet' => ['rationale' => ''],
            ])
            ->assertRedirect(route('dashboard.proposal-drafts.edit', $event));

        $event->refresh();
        $packet->refresh();
        $this->assertNull($event->title);
        $this->assertNull($packet->rationale);
        $this->assertDatabaseCount('event_days', 0);
        $this->assertDatabaseCount('evaluation_form_versions', 0);
    }

    public function test_draft_editor_can_be_resumed_by_its_organizer_but_not_another_organizer_or_osa(): void
    {
        $event = $this->startDraft();
        $otherOrganizer = Organization::create([
            'college_id' => $this->organizer->college_id,
            'name' => 'Computer Science Society',
            'acronym' => 'CSS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $otherAdmin = $this->createOrganizerAdmin($otherOrganizer, 'other');
        $osa = User::factory()->create();
        $this->grantOsaAuthority($osa);

        $this->actingAs($this->organizerAdmin)
            ->get(route('dashboard.proposal-drafts.edit', $event))
            ->assertOk()
            ->assertSee('Proposal draft')
            ->assertSee('Last saved '.$event->canonicalPpaPacket->updated_at->format('g:i A'))
            ->assertDontSee('Saved just now');

        $this->actingAs($this->organizerAdmin)
            ->get(route('dashboard.events.show', $event))
            ->assertOk()
            ->assertSee('Continue draft')
            ->assertSee(route('dashboard.proposal-drafts.edit', $event), false);

        $this->actingAs($otherAdmin)
            ->get(route('dashboard.proposal-drafts.edit', $event))
            ->assertForbidden();

        $this->actingAs($osa)
            ->patch(route('dashboard.proposal-drafts.save', $event), ['title' => 'Attempted change'])
            ->assertForbidden();

        $this->assertNull($event->fresh()->title);
    }

    public function test_guests_cannot_start_view_or_autosave_an_organizer_draft(): void
    {
        $event = $this->startDraft();
        $this->app['auth']->guard('web')->logout();

        $this->post(route('dashboard.proposal-drafts.start'))
            ->assertRedirect(route('login'));
        $this->get(route('dashboard.proposal-drafts.edit', $event))
            ->assertRedirect(route('login'));
        $this->patch(route('dashboard.proposal-drafts.save', $event), ['title' => 'Attempted change'])
            ->assertRedirect(route('login'));

        $this->postJson('/api/v1/proposal-drafts')->assertUnauthorized();
        $this->getJson('/api/v1/proposal-drafts/'.$event->id)->assertUnauthorized();
        $this->patchJson('/api/v1/proposal-drafts/'.$event->id, ['title' => 'Attempted change'])
            ->assertUnauthorized();
    }

    public function test_an_organizer_cannot_change_the_packet_role(): void
    {
        $event = $this->startDraft();

        $this->actingAs($this->organizerAdmin)
            ->patch(route('dashboard.proposal-drafts.save', $event), [
                'canonical_packet' => ['activity_role' => CanonicalPpaPacket::ROLE_PARTICIPANT],
            ])
            ->assertSessionHasErrors('canonical_packet.activity_role');

        $this->assertSame(CanonicalPpaPacket::ROLE_ORGANIZER, $event->canonicalPpaPacket()->value('activity_role'));
    }

    public function test_api_can_create_and_patch_a_permissive_organizer_draft(): void
    {
        Sanctum::actingAs($this->organizerAdmin);

        $response = $this->postJson('/api/v1/proposal-drafts')
            ->assertCreated()
            ->assertJsonPath('event.status', Event::STATUS_DRAFT)
            ->assertJsonPath('event.title', null);

        $eventId = $response->json('event.id');

        $this->patchJson('/api/v1/proposal-drafts/'.$eventId, [
            'proposal_category' => 'activity',
            'location_type' => 'online',
            'event_days' => [],
            'evaluation_questions' => [],
            'canonical_packet' => ['beneficiaries' => 'All IS students'],
        ])
            ->assertOk()
            ->assertJsonPath('event.proposal_category', 'activity')
            ->assertJsonPath('event.location_type', 'online')
            ->assertJsonPath('event.canonical_ppa_packet.beneficiaries', 'All IS students');

        $this->getJson('/api/v1/proposal-drafts/'.$eventId)
            ->assertOk()
            ->assertJsonPath('event.id', $eventId);

        $event = Event::findOrFail($eventId);
        $this->assertDatabaseCount('event_days', 0);
        $this->assertDatabaseCount('evaluation_form_versions', 0);
        $this->assertDatabaseCount('event_participation_scopes', 0);
    }

    public function test_variant_b_workspace_renders_six_sections_readiness_and_governance_context(): void
    {
        $event = $this->startDraft();

        $response = $this->actingAs($this->organizerAdmin)
            ->get(route('dashboard.proposal-drafts.edit', $event))
            ->assertOk();

        // Check 6-section tabs
        $response->assertSee('Basics')
            ->assertSee('Schedule &amp; venue', false)
            ->assertSee('Program &amp; beneficiaries', false)
            ->assertSee('Budget')
            ->assertSee('Evaluation &amp; files', false)
            ->assertSee('Review &amp; submit', false);

        // Check prefilled read-only governance context
        $response->assertSee($this->organizer->name)
            ->assertSee($this->organizerAdmin->name)
            ->assertSee('College of Information Technology')
            ->assertSee('2026-2027');

        // Check review drawer and status banner
        $response->assertSee('items missing')
            ->assertSee('Needs attention')
            ->assertSee('Completion')
            ->assertSee('submitAfterFlushing($event)', false);
    }

    public function test_ajax_autosave_returns_json_with_authoritative_readiness_payload(): void
    {
        $event = $this->startDraft();

        $response = $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'title' => 'Leadership Seminar',
                'proposal_category' => 'activity',
                'canonical_packet' => [
                    'rationale' => 'Enhance leadership capabilities.',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('event.title', 'Leadership Seminar')
            ->assertJsonPath('packet.rationale', 'Enhance leadership capabilities.');

        $readiness = $response->json('readiness');
        $this->assertIsArray($readiness);
        $this->assertArrayHasKey('score', $readiness);
        $this->assertArrayHasKey('total_checks', $readiness);
        $this->assertArrayHasKey('passed_checks', $readiness);
        $this->assertArrayHasKey('missing_count', $readiness);
        $this->assertArrayHasKey('submittable', $readiness);
        $this->assertArrayHasKey('issues', $readiness);
        $this->assertArrayHasKey('grouped_issues', $readiness);
        $this->assertFalse($readiness['submittable']);
        $this->assertGreaterThan(0, $readiness['missing_count']);

        $positionIssue = collect($readiness['issues'])->firstWhere('field', 'proponent_position');
        $this->assertNotNull($positionIssue);
        $this->assertSame('basics', $positionIssue['section']);
        $this->assertSame('draft-proponent-position', $positionIssue['target_id']);
        $this->assertContains($positionIssue, $readiness['grouped_issues']['basics']);
    }

    public function test_venue_branching_on_campus_off_campus_and_online(): void
    {
        $venue = Venue::factory()->create([
            'is_active' => true,
            'managing_office' => 'Campus Facilities Office',
        ]);
        $event = $this->startDraft();

        // 1. On-campus with active catalog venue
        $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'location_type' => 'on-campus',
                'venue_id' => $venue->id,
            ])
            ->assertOk();

        $event->refresh();
        $this->assertSame('on-campus', $event->location_type);
        $this->assertSame($venue->id, $event->venue_id);

        // 2. Switch to off-campus: venue_id is cleared, confirmation fields persisted
        $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'location_type' => 'off-campus',
                'location_details' => 'Southpoint Convention Center, Kabacan',
                'venue_confirmation_office' => 'City Tourism Office',
                'venue_confirmation_date' => '2026-09-15',
                'venue_confirmation_reference_number' => 'CTO-2026-09',
            ])
            ->assertOk();

        $event->refresh();
        $this->assertSame('off-campus', $event->location_type);
        $this->assertNull($event->venue_id);
        $this->assertSame('Southpoint Convention Center, Kabacan', $event->location_details);
        $this->assertSame('City Tourism Office', $event->venue_confirmation_office);
        $this->assertSame('2026-09-15', $event->venue_confirmation_date?->format('Y-m-d'));
        $this->assertSame('CTO-2026-09', $event->venue_confirmation_reference_number);

        // 3. Switch to online: venue_id and confirmation fields cleared, platform details persisted
        $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'location_type' => 'online',
                'location_details' => 'Google Meet: meet.google.com/abc-defg-hij',
            ])
            ->assertOk();

        $event->refresh();
        $this->assertSame('online', $event->location_type);
        $this->assertNull($event->venue_id);
        $this->assertNull($event->venue_confirmation_office);
        $this->assertNull($event->venue_confirmation_date);
        $this->assertNull($event->venue_confirmation_reference_number);
        $this->assertSame('Google Meet: meet.google.com/abc-defg-hij', $event->location_details);

        // 4. Switch back to on-campus: confirmation details cleared
        $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'location_type' => 'on-campus',
                'venue_id' => $venue->id,
            ])
            ->assertOk();

        $event->refresh();
        $this->assertSame('on-campus', $event->location_type);
        $this->assertSame($venue->id, $event->venue_id);
        $this->assertNull($event->venue_confirmation_office);
    }

    public function test_switching_a_draft_to_campus_clears_evidence_and_deletes_files_after_commit(): void
    {
        Storage::fake('local');
        $event = $this->startDraft();
        $save = route('dashboard.proposal-drafts.save', $event);

        $this->actingAs($this->organizerAdmin)->patchJson($save, [
            'location_type' => 'off-campus',
            'venue_confirmation_office' => 'External office',
            'venue_confirmation_date' => today()->toDateString(),
            'venue_confirmation_reference_number' => 'VC-120',
            'venue_confirmation_document' => UploadedFile::fake()->create('external-evidence.pdf', 10, 'application/pdf'),
        ])->assertOk();

        $event->refresh();
        $packet = $event->canonicalPpaPacket;
        $path = $event->venue_confirmation_document_path;
        $this->assertSame($path, $packet->venue_confirmation_document_path);

        DB::transaction(function () use ($save, $path): void {
            $this->patchJson($save, [
                'canonical_packet' => ['location_type' => 'on-campus'],
                'venue_confirmation_office' => 'Ignore this',
                'venue_confirmation_document' => UploadedFile::fake()->create('ignore-this.pdf'),
            ])->assertOk();

            Storage::assertExists($path);
        });

        $event->refresh();
        $this->assertSame('on-campus', $event->location_type);
        $this->assertSame('on-campus', $event->canonicalPpaPacket->location_type);
        foreach (['office', 'date', 'reference_number', 'document_path', 'document_original_name'] as $field) {
            $this->assertNull($event->{'venue_confirmation_'.$field});
            $this->assertNull($event->canonicalPpaPacket->{'venue_confirmation_'.$field});
        }
        $this->assertFalse($packet->attachments()->where('attachment_type', CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION)->exists());
        Storage::assertMissing($path);
        $this->assertSame([], Storage::allFiles());
    }

    public function test_switching_a_revision_preserves_evidence_referenced_only_by_a_historical_snapshot(): void
    {
        Storage::fake('local');
        $event = $this->startDraft();
        $event->update(['status' => Event::STATUS_REVISION_REQUESTED, 'location_type' => 'off-campus']);
        $path = 'events/venue-confirmations/historical.pdf';
        Storage::put($path, 'original confirmation');
        $event->canonicalPpaPacket->update([
            'location_type' => 'off-campus',
            'venue_confirmation_document_path' => $path,
            'venue_confirmation_document_original_name' => 'historical.pdf',
        ]);
        $historical = EventPermitVersion::factory()->for($event)->create([
            'location_type' => 'off-campus',
            'confirmation_document_path' => null,
            'evidence_snapshot' => ['attachments' => [['attachment_type' => 'venue_confirmation', 'path' => $path]]],
            'superseded_at' => now(),
        ]);

        Sanctum::actingAs($this->organizerAdmin);
        $this->patchJson('/api/v1/proposal-drafts/'.$event->id, ['location_type' => 'online'])->assertOk();

        $this->assertNull($event->fresh()->canonicalPpaPacket->venue_confirmation_document_path);
        $this->assertSame($path, $historical->fresh()->evidence_snapshot['attachments'][0]['path']);
        Storage::assertExists($path);
    }

    public function test_previews_ignore_legacy_confirmation_evidence_on_an_on_campus_draft(): void
    {
        $event = $this->startDraft();
        $event->update(['title' => 'Campus Draft', 'location_type' => 'on-campus']);
        $packet = $event->canonicalPpaPacket;
        $packet->update(['location_type' => 'off-campus', 'venue_confirmation_office' => 'Stale Evidence Office']);
        $packet->attachments()->create([
            'attachment_type' => CanonicalPpaAttachment::TYPE_VENUE_CONFIRMATION,
            'path' => 'venue-confirmations/stale-evidence.pdf',
            'original_name' => 'stale-evidence.pdf',
        ]);

        foreach (['proposal-preview', 'permit-preview'] as $preview) {
            $this->actingAs($this->organizerAdmin)->get(route('dashboard.events.'.$preview, $event))
                ->assertOk()->assertDontSee('Stale Evidence Office')->assertDontSee('stale-evidence.pdf');
        }
    }

    public function test_supporting_and_proposal_document_uploads_and_clearing(): void
    {
        Storage::fake();
        $event = $this->startDraft();

        $proposalPdf = UploadedFile::fake()->create('activity_proposal.pdf', 300, 'application/pdf');
        $supportingPdf = UploadedFile::fake()->create('endorsement_letter.pdf', 200, 'application/pdf');

        $this->actingAs($this->organizerAdmin)
            ->patch(route('dashboard.proposal-drafts.save', $event), [
                'proposal_document' => $proposalPdf,
                'supporting_document' => $supportingPdf,
            ])
            ->assertRedirect(route('dashboard.proposal-drafts.edit', $event));

        $event->refresh();
        $packet = $event->canonicalPpaPacket;
        $this->assertNotNull($event->proposal_document_path);
        Storage::assertExists($event->proposal_document_path);

        $this->assertDatabaseHas('canonical_ppa_attachments', [
            'canonical_ppa_packet_id' => $packet->id,
            'attachment_type' => 'proposal',
            'original_name' => 'activity_proposal.pdf',
        ]);
        $this->assertDatabaseHas('canonical_ppa_attachments', [
            'canonical_ppa_packet_id' => $packet->id,
            'attachment_type' => 'supporting',
            'original_name' => 'endorsement_letter.pdf',
        ]);

        $this->actingAs($this->organizerAdmin)
            ->patch(route('dashboard.proposal-drafts.save', $event), [
                'clear_proposal_document' => false,
            ])
            ->assertRedirect(route('dashboard.proposal-drafts.edit', $event));

        $event->refresh();
        $this->assertNotNull($event->proposal_document_path);

        // Now clear proposal document
        $this->actingAs($this->organizerAdmin)
            ->patch(route('dashboard.proposal-drafts.save', $event), [
                'clear_proposal_document' => true,
            ])
            ->assertRedirect(route('dashboard.proposal-drafts.edit', $event));

        $event->refresh();
        $this->assertNull($event->proposal_document_path);
        $this->assertDatabaseMissing('canonical_ppa_attachments', [
            'canonical_ppa_packet_id' => $packet->id,
            'attachment_type' => 'proposal',
        ]);
        // Supporting document remains
        $this->assertDatabaseHas('canonical_ppa_attachments', [
            'canonical_ppa_packet_id' => $packet->id,
            'attachment_type' => 'supporting',
        ]);
    }

    public function test_on_campus_draft_with_free_text_cannot_be_submitted_without_a_catalog_venue(): void
    {
        $event = $this->startDraft();

        $response = $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'location_type' => 'on-campus',
                'location_details' => 'An unlisted campus hall',
            ])->assertOk();

        $this->assertContains('active on-campus venue', array_column($response->json('readiness.issues'), 'label'));
        $this->actingAs($this->organizerAdmin)
            ->post(route('dashboard.events.submit', $event))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'active on-campus venue'));
        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
    }

    public function test_full_packet_completion_reaches_authoritative_100_percent(): void
    {
        $roster = OrganizationOfficerRoster::create([
            'organization_id' => $this->organizer->id,
            'school_year_id' => SchoolYear::query()->sole()->id,
            'status' => OrganizationOfficerRoster::STATUS_VERIFIED,
        ]);
        $roster->officers()->create([
            'user_id' => $this->organizerAdmin->id,
            'position_key' => OrganizationOfficer::POSITION_PRESIDENT,
            'position_title' => 'President',
        ]);
        $venue = Venue::factory()->create(['is_active' => true]);
        $event = $this->startDraft();

        $fullPayload = [
            'title' => 'Annual Technology Summit 2026',
            'proposal_category' => 'activity',
            'location_type' => 'on-campus',
            'venue_id' => $venue->id,
            'start_date' => today()->addDays(2)->toDateString(),
            'end_date' => today()->addDays(3)->toDateString(),
            'event_days' => [
                $this->scheduleDay(today()->addDays(2)->toDateString()),
                $this->scheduleDay(today()->addDays(3)->toDateString()),
            ],
            'canonical_packet' => [
                'proponent_position' => 'President',
                'proponent_contact_number' => '09123456789',
                'implementing_office' => 'Information Systems Society',
                'rationale' => 'Provide IT students with modern industry exposure.',
                'general_objective' => 'Upskill students in cloud architectures.',
                'specific_objectives' => [
                    'Deliver 4 technical workshops',
                    'Host hackathon with 10 teams',
                ],
                'methodology' => 'Interactive hands-on coding and keynote lectures.',
                'expected_output' => 'Completed capstone prototypes.',
                'beneficiaries' => 'Undergraduate IT students',
                'delegate_count' => 150,
                'source_of_fund' => 'Student Development Fund',
                'budget_cost' => 15000.00,
                'resolution_number' => 'RES-2026-08',
                'budget_breakdown' => [
                    ['item' => 'Speaker Honorarium', 'amount' => 5000.00],
                    ['item' => 'Certificates & Materials', 'amount' => 10000.00],
                ],
                'major_activities' => [
                    'Day 1 Keynote',
                    'Day 2 Hackathon',
                ],
                'program_activities' => [
                    $this->programRow(today()->addDays(2)->toDateString(), 'Registration'),
                    $this->programRow(today()->addDays(3)->toDateString(), 'Opening Ceremony'),
                ],
            ],
        ];

        $response = $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), $fullPayload)
            ->assertOk();

        $readiness = $response->json('readiness');
        $this->assertSame(100, $readiness['score']);
        $this->assertSame(0, $readiness['missing_count']);
        $this->assertTrue($readiness['submittable']);
        $this->assertEmpty($readiness['issues']);

        // Guard evaluates same
        $guard = app(EventProposalSubmissionGuard::class);
        $evaluation = $guard->evaluate($event->fresh());
        $this->assertTrue($evaluation['submittable']);
        $this->assertSame(100, $evaluation['score']);
    }

    public function test_program_items_round_trip_and_all_items_must_fit_their_sessions(): void
    {
        $event = $this->startDraft();
        $date = today()->addWeek()->toDateString();
        $nextDate = today()->addDays(8)->toDateString();
        $day = $this->scheduleDay($date);
        $day['sessions'][] = ['name' => 'Afternoon workshop', 'start_time' => '13:00', 'end_time' => '15:00'];
        $first = $this->programRow($date, 'Morning topic');
        $second = array_replace($this->programRow($date, 'Afternoon topic'), [
            'session_start' => '13:00',
            'session_end' => '15:00',
            'start_time' => '13:00',
            'end_time' => '15:00',
            'session_name' => 'Afternoon workshop',
            'time' => '13:00–15:00',
        ]);
        $third = $this->programRow($nextDate, 'Second day topic');
        $extra = array_replace($first, [
            'start_time' => '09:30',
            'end_time' => '10:00',
            'activity' => 'Morning discussion',
            'person_in_charge' => 'Facilitator',
            'time' => '09:30–10:00',
        ]);
        $url = route('dashboard.proposal-drafts.save', $event);
        $apiUrl = '/api/v1/proposal-drafts/'.$event->id;

        $this->patchJson($url, [
            'proposal_category' => 'activity',
            'start_date' => $date,
            'end_date' => $nextDate,
            'event_days' => [$day, $this->scheduleDay($nextDate)],
        ])->assertOk();

        $legacy = ['time' => '1:00 PM', 'activity' => 'Legacy topic', 'person_in_charge' => 'Legacy organizer'];
        $rows = [$third, $second, $extra, $first];
        $invalidPrograms = [[$third, $first, $extra], [$legacy, ...$rows]];
        foreach ([
            ['activity' => '  '],
            ['person_in_charge' => '  '],
            ['start_time' => '08:59'],
            ['end_time' => '11:01'],
            ['end_time' => '09:30'],
            ['end_time' => '09:15'],
            ['end_time' => ''],
            ['end_time' => '09:70'],
            ['session_end' => '11:30'],
        ] as $changes) {
            $invalidPrograms[] = [...$rows, array_replace($extra, $changes)];
        }

        foreach ($invalidPrograms as $invalidRows) {
            $response = $this->patchJson($url, [
                'canonical_packet' => ['program_activities' => $invalidRows],
            ])->assertOk()->assertJsonPath('readiness.is_submittable', false);

            $issue = collect($response->json('readiness.issues'))->firstWhere('field', 'program_activities');
            $this->assertSame('program_and_beneficiaries', $issue['section'] ?? null);
            $this->assertSame('draft-activities', $issue['target_id'] ?? null);
        }

        Sanctum::actingAs($this->organizerAdmin);
        $response = $this->patchJson($apiUrl, ['canonical_packet' => ['program_activities' => $rows]])
            ->assertOk();
        $this->assertSameIgnoringObjectKeyOrder($rows, $response->json('event.canonical_ppa_packet.program_activities'));
        $this->assertNotContains('program_activities', array_column($response->json('readiness.issues'), 'field'));
        $this->assertSameIgnoringObjectKeyOrder($rows, $this->getJson($apiUrl)->assertOk()->json('event.canonical_ppa_packet.program_activities'));

        $this->patchJson($apiUrl, ['canonical_packet' => ['program_activities' => [...$rows, $legacy]]])->assertOk();
        foreach (['proposal-preview', 'permit-preview'] as $preview) {
            $this->actingAs($this->organizerAdmin)->get(route('dashboard.events.'.$preview, $event))
                ->assertOk()
                ->assertSeeInOrder([
                    '<td>—</td>', '<td>—</td>', '<td>Legacy topic</td>',
                    'Morning workshop (09:00–11:00)',
                    '<td>'.$date.'</td>', '<td>09:00–11:00</td>', '<td>Morning topic</td>',
                    '<td>'.$date.'</td>', '<td>09:30–10:00</td>', '<td>Morning discussion</td>',
                    'Afternoon workshop (13:00–15:00)',
                    '<td>'.$date.'</td>', '<td>13:00–15:00</td>', '<td>Afternoon topic</td>',
                    '<td>'.$nextDate.'</td>', '<td>09:00–11:00</td>', '<td>Second day topic</td>',
                ], false);
        }
    }

    public function test_schedule_autosave_round_trips_without_creating_event_days(): void
    {
        $event = $this->startDraft();
        $date = today()->addWeek()->toDateString();
        $day = $this->scheduleDay($date);
        $day['sessions'][0]['end_time'] = null;

        $saved = $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'start_date' => $date,
            'end_date' => $date,
            'event_days' => [$day],
        ])->assertOk();
        $this->assertSameIgnoringObjectKeyOrder($day, $saved->json('event.event_days.0'));

        $retitled = $this->patchJson(route('dashboard.proposal-drafts.save', $event), ['title' => 'Schedule draft'])
            ->assertOk();
        $this->assertSameIgnoringObjectKeyOrder($day, $retitled->json('event.event_days.0'));
        $editor = $this->get(route('dashboard.proposal-drafts.edit', $event))
            ->assertOk()->assertSee('Daily schedule');
        $this->assertSameIgnoringObjectKeyOrder([$day], $editor->viewData('eventDays'));
        $this->get(route('dashboard.events.proposal-preview', $event))
            ->assertOk()->assertSee('Morning workshop')->assertSee('09:00');
        $this->assertDatabaseCount('event_days', 0);
        $this->assertDatabaseCount('event_day_sessions', 0);
    }

    public function test_missing_incomplete_and_invalid_schedules_block_submission(): void
    {
        $event = $this->startDraft();
        $date = today()->addWeek()->toDateString();
        $day = $this->scheduleDay($date);
        $session = $day['sessions'][0];

        $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'start_date' => $date,
            'end_date' => $date,
        ])->assertOk();

        foreach ([
            [],
            [array_replace($day, ['sessions' => []])],
            [array_replace($day, ['start_time' => null])],
            [array_replace($day, ['end_time' => 'not a time'])],
            [array_replace($day, ['end_time' => '07:00'])],
            [array_replace($day, ['sessions' => [array_replace($session, ['end_time' => null])]])],
            [array_replace($day, ['sessions' => [array_replace($session, ['end_time' => '08:00'])]])],
            [array_replace($day, ['sessions' => [array_replace($session, ['end_time' => '18:00'])]])],
            [array_replace($day, ['sessions' => [$session, $session]])],
            [array_replace($day, ['date' => today()->addDays(8)->toDateString()])],
        ] as $days) {
            $response = $this->patchJson(route('dashboard.proposal-drafts.save', $event), ['event_days' => $days])
                ->assertOk()->assertJsonPath('readiness.is_submittable', false);
            $this->assertContains('draft-event-schedule', array_column($response->json('readiness.grouped_issues.schedule_and_venue'), 'target_id'));
            $this->post(route('dashboard.events.submit', $event))
                ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'event schedule'));
        }

        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertDatabaseCount('event_days', 0);
    }

    public function test_budget_mismatch_blocks_submission_and_matching_cents_pass(): void
    {
        $event = $this->startDraft();
        $packet = ['budget_breakdown' => [
            ['item' => 'Materials', 'amount' => '100.10'],
            ['item' => 'Printing', 'amount' => '200.20'],
        ]];
        $response = $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'canonical_packet' => $packet + ['budget_cost' => '5000.00'],
        ])->assertOk();
        $this->assertContains('budget_breakdown', array_column($response->json('readiness.grouped_issues.budget'), 'field'));
        $this->post(route('dashboard.events.submit', $event))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'budget breakdown'));

        $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'canonical_packet' => ['budget_cost' => '300.30'],
        ])->assertOk()->assertJsonPath('readiness.grouped_issues.budget.0.field', 'source_of_fund')
            ->assertJsonCount(1, 'readiness.grouped_issues.budget');
    }

    public function test_reversed_dates_and_today_or_past_start_dates_block_submission(): void
    {
        $event = $this->startDraft();
        $tomorrow = today()->addDay()->toDateString();

        foreach ([
            [today()->addDays(2)->toDateString(), $tomorrow, 'draft-end-date', 'end date order'],
            [today()->toDateString(), $tomorrow, 'draft-start-date', 'future start date'],
            [today()->subDay()->toDateString(), $tomorrow, 'draft-start-date', 'future start date'],
        ] as [$start, $end, $target, $label]) {
            $response = $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'start_date' => $start,
                'end_date' => $end,
            ])->assertOk();
            $this->assertContains($target, array_column($response->json('readiness.grouped_issues.schedule_and_venue'), 'target_id'));
            $this->post(route('dashboard.events.submit', $event))
                ->assertSessionHas('error', fn (string $message): bool => str_contains($message, $label));
        }
    }

    private function scheduleDay(string $date): array
    {
        return [
            'date' => $date,
            'start_time' => '08:00',
            'end_time' => '17:00',
            'sessions' => [['name' => 'Morning workshop', 'start_time' => '09:00', 'end_time' => '11:00']],
        ];
    }

    private function programRow(string $date, string $activity): array
    {
        return [
            'date' => $date,
            'session_start' => '09:00',
            'session_end' => '11:00',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'session_name' => 'Morning workshop',
            'activity' => $activity,
            'person_in_charge' => 'Secretariat',
            'time' => '09:00–11:00',
        ];
    }

    public function test_organizer_can_customize_evaluation_questions_without_locking_them_before_submission(): void
    {
        $event = $this->startDraft();
        $url = route('dashboard.proposal-drafts.save', $event);
        $questions = [
            ['id' => '', 'label' => 'Relevance of the topic', 'description' => 'How relevant was it to your course?'],
            ['id' => 'venue_comfort', 'label' => 'Platform reliability', 'description' => ''],
        ];

        $response = $this->actingAs($this->organizerAdmin)
            ->patchJson($url, ['evaluation_questions' => $questions])
            ->assertOk();
        $this->assertNotContains('evaluation_questions', array_column($response->json('readiness.issues'), 'field'));
        $this->assertDatabaseCount('evaluation_form_versions', 0);

        $this->get(route('dashboard.proposal-drafts.edit', $event))->assertOk()->assertSee('Relevance of the topic');
        $this->get(route('dashboard.events.proposal-preview', $event))->assertOk()
            ->assertSee('Relevance of the topic')
            ->assertDontSee('Attainment of objectives');

        // Submission locks the drafted questions once and leaves an unchanged form alone.
        EventEvaluationForm::lockForSubmission($event->fresh(), $this->organizerAdmin);
        EventEvaluationForm::lockForSubmission($event->fresh(), $this->organizerAdmin);
        $this->assertDatabaseCount('evaluation_form_versions', 1);
        $this->assertTrue(EventEvaluationForm::hasLockedForm($event->fresh()));
        $this->assertSame(
            ['relevance_of_the_topic' => 'Relevance of the topic', 'venue_comfort' => 'Platform reliability'],
            array_column(EventEvaluationForm::questionsForEvent($event->fresh()), 'label', 'id'),
        );

        // Later edits produce a new version instead of rewriting the submitted one.
        $this->patchJson($url, ['evaluation_questions' => [['label' => 'Overall quality']]])->assertOk();
        EventEvaluationForm::lockForSubmission($event->fresh(), $this->organizerAdmin);
        $this->assertDatabaseCount('evaluation_form_versions', 2);
    }

    public function test_draft_keeps_question_type_order_and_required_and_needs_a_likert_question(): void
    {
        $event = $this->startDraft();
        $url = route('dashboard.proposal-drafts.save', $event);
        $this->actingAs($this->organizerAdmin);
        $open = ['label' => 'What did you learn?', 'type' => 'open_ended', 'required' => false];

        // Owner decision DEF-02 (2026-12-13, FT-44): a form with questions but no Likert question is refused at save.
        $this->patchJson($url, ['evaluation_questions' => [$open]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.evaluation_questions.0', 'Add at least one Likert scale question.');
        $this->assertNotSame([$open], EventEvaluationForm::questionsForEvent($event->fresh()));

        $response = $this->patchJson($url, ['evaluation_questions' => [$open, ['label' => 'Rating', 'type' => 'likert', 'required' => true]]])->assertOk();
        $this->assertNotContains('evaluation_questions', array_column($response->json('readiness.issues'), 'field'));
        $this->get(route('dashboard.events.proposal-preview', $event))->assertSee('Open-ended, optional')->assertSee('Likert scale, required');

        EventEvaluationForm::lockForSubmission($event->fresh(), $this->organizerAdmin);
        EventEvaluationForm::lockForSubmission($event->fresh(), $this->organizerAdmin);
        $this->assertDatabaseCount('evaluation_form_versions', 1);
        $locked = EventEvaluationForm::questionsForEvent($event->fresh());
        $this->assertSame(['open_ended', 'likert'], array_column($locked, 'type'));
        $this->assertSame([false, true], array_column($locked, 'required'));

        $this->patchJson($url, ['evaluation_questions' => [['label' => 'Pick one', 'type' => 'multiple_choice']]])
            ->assertJsonValidationErrors('evaluation_questions.0.type');
    }

    public function test_untouched_evaluation_questions_lock_the_defaults_on_submission(): void
    {
        $event = $this->startDraft();

        EventEvaluationForm::lockForSubmission($event->fresh(), $this->organizerAdmin);

        $this->assertTrue(EventEvaluationForm::hasLockedForm($event->fresh()));
        $this->assertCount(3, EventEvaluationForm::questionsForEvent($event->fresh()));
    }

    public function test_evaluation_question_limits_and_blank_questions_are_reported(): void
    {
        $event = $this->startDraft();
        $url = route('dashboard.proposal-drafts.save', $event);
        $this->actingAs($this->organizerAdmin);

        $response = $this->patchJson($url, ['evaluation_questions' => [['label' => ' ']]])->assertOk();
        $this->assertContains('evaluation_questions', array_column($response->json('readiness.issues'), 'field'));

        $this->patchJson($url, ['evaluation_questions' => array_fill(0, 11, ['label' => 'Question'])])
            ->assertJsonValidationErrors('evaluation_questions');
        $this->patchJson($url, ['evaluation_questions' => [['label' => str_repeat('a', 181)]]])
            ->assertJsonValidationErrors('evaluation_questions.0.label');
    }

    public function test_organizer_draft_mutation_does_not_mutate_participant_packets_or_create_workflow_runs(): void
    {
        $event = $this->startDraft();

        $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), [
                'title' => 'Isolation Check Event',
                'canonical_packet' => [
                    'beneficiaries' => 'Testing scope isolation',
                ],
            ])
            ->assertOk();

        $this->assertDatabaseCount('proposal_workflow_runs', 0);
        $this->assertDatabaseCount('proposal_workflow_tasks', 0);
        $this->assertDatabaseCount('event_days', 0);
        $this->assertDatabaseCount('evaluation_form_versions', 0);
        $this->assertDatabaseCount('event_participation_scopes', 0);

        // Assert organizer packet role is organizer
        $this->assertSame(CanonicalPpaPacket::ROLE_ORGANIZER, $event->canonicalPpaPacket()->value('activity_role'));
    }

    public function test_editor_warns_about_other_events_at_the_chosen_venue(): void
    {
        $event = $this->startDraft();
        $venue = Venue::factory()->create();
        $date = today()->addMonth()->toDateString();
        $other = Event::create([
            'organization_id' => $this->organizer->id, 'title' => 'Rival Assembly', 'proposal_category' => 'activity',
            'status' => Event::STATUS_APPROVED, 'lifecycle_phase' => 'scheduled', 'event_domain' => 'student_affairs',
            'start_date' => $date, 'end_date' => $date, 'location_type' => 'on-campus', 'venue_id' => $venue->id,
        ]);
        $other->eventDays()->create(['day_number' => 1, 'date' => $date, 'start_time' => '09:00', 'end_time' => '11:00']);
        $save = fn (array $data) => $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), $data)->assertOk();

        $save(['title' => 'My Proposal'])->assertJsonPath('venue_overlaps', null);
        $save([
            'start_date' => $date, 'end_date' => $date, 'location_type' => 'on-campus', 'venue_id' => $venue->id,
            'event_days' => [$this->scheduleDay($date)],
        ])->assertJsonPath('venue_overlaps.0.event', 'Rival Assembly (ISS)')->assertJsonPath('venue_overlaps.0.status', 'Occupied');
        $this->get(route('dashboard.proposal-drafts.edit', $event))->assertOk()->assertSee('Rival Assembly');

        $save(['venue_id' => Venue::factory()->create()->id])->assertJsonPath('venue_overlaps', []);
    }

    public function test_extra_location_details_survive_a_change_of_space_and_the_filled_in_name_stays_hidden(): void
    {
        $event = $this->startDraft();
        [$first, $second, $third] = Venue::factory()->count(3)->create();
        $save = fn (array $data) => $this->actingAs($this->organizerAdmin)
            ->patchJson(route('dashboard.proposal-drafts.save', $event), $data)->assertOk();

        $save(['location_type' => 'on-campus', 'venue_id' => $first->id]);
        $save(['venue_id' => $second->id]);
        $this->assertSame($second->displayName(), $event->fresh()->location_details);
        $this->get(route('dashboard.proposal-drafts.edit', $event))->assertOk()
            ->assertDontSee('value="'.e($second->displayName()).'"', false);

        $save(['location_details' => 'Stage area only']);
        $save(['venue_id' => $third->id]);
        $this->assertSame('Stage area only', $event->fresh()->location_details);

        $save(['location_type' => 'off-campus', 'location_details' => 'Convention Center']);
        $save(['location_type' => 'on-campus', 'venue_id' => $first->id]);
        $this->assertSame($first->displayName(), $event->fresh()->location_details);

        $building = $first->building;
        $building->update(['is_active' => false]);
        $this->get(route('dashboard.proposal-drafts.edit', $event))->assertOk()->assertSee('is no longer available');
    }

    private function startDraft(): Event
    {
        $this->actingAs($this->organizerAdmin)
            ->post(route('dashboard.proposal-drafts.start'))
            ->assertRedirect();

        return Event::sole();
    }

    private function createOrganizerAdmin(Organization $organization, string $prefix): User
    {
        $user = User::factory()->create([
            'name' => ucfirst($prefix).' Organizer',
            'email' => $prefix.'-'.uniqid().'@usm.edu.ph',
            'organization_id' => $organization->id,
            'college_id' => $organization->college_id,
        ]);

        app(AdminAssignmentService::class)->createAssignment(
            user: $user,
            roleName: 'Society Admin',
            organization: $organization,
            college: $organization->college,
            academicYear: '2026-2027',
            termStart: '2026-06-01',
            termEnd: '2027-03-31',
            positionTitle: 'Secretary',
            approvedBy: $user,
            isPrimaryAdmin: true,
        );

        return $user;
    }

    public function test_starting_again_reopens_the_untouched_draft_but_not_an_edited_one(): void
    {
        $this->travelTo(now()->startOfSecond());
        $start = fn () => $this->actingAs($this->organizerAdmin)->post(route('dashboard.proposal-drafts.start'))->assertRedirect();

        $start();
        $first = Event::sole();
        $this->travel(5)->minutes();
        $start()->assertRedirect(route('dashboard.proposal-drafts.edit', $first));
        $this->assertSame(1, Event::count());

        $this->patchJson(route('dashboard.proposal-drafts.save', $first), ['canonical_packet' => ['rationale' => 'Started writing']])->assertOk();
        $start();
        $this->assertSame(2, Event::count());

        $this->travel(2)->days();
        $start();
        $this->assertSame(3, Event::count(), 'An old blank draft is left alone.');
    }

    public function test_saving_dates_outside_the_school_year_returns_a_warning(): void
    {
        $event = $this->startDraft();
        $year = $event->schoolYear;
        $save = fn ($date) => $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'start_date' => $date->toDateString(), 'end_date' => $date->toDateString(),
        ])->assertOk();

        $save($year->ends_on->copy()->addDay())
            ->assertJsonPath('readiness.date_warnings.0', fn (string $warning): bool => str_contains($warning, "outside School Year {$year->label}"));
        $save($year->ends_on)->assertJsonPath('readiness.date_warnings', []);
    }
}
