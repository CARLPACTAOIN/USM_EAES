<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\EventScannerAccess;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\College;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\Organization;
use App\Models\RawScan;
use App\Models\ScannerSession;
use App\Models\University;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\EventLifecycleService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class ScannerAccessReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-25 09:00:00', 'Asia/Manila'));
    }

    public function test_scanner_access_shows_confirmed_receipts_separately_from_server_processing_and_rejections(): void
    {
        Queue::fake();
        [$event, $scope] = $this->eventContext();
        $admin = $this->scopeAdmin($scope->organization);
        [$scanner, $assignment] = $this->assignScanner($scope, $admin, 'East Gate');
        $activation = $this->activate($scanner, $assignment);

        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertSee('East Gate')
            ->assertSee('Last server contact')
            ->assertSee('0 scans received')
            ->assertSee('No upload received');

        $scan = $this->scan($activation, $scanner, 'east-gate-receipt');
        $studentOutsideScope = User::factory()->create(['qr_code_value' => 'OUTSIDE-SCOPE-QR']);
        $studentOutsideScope->assignRole('Student');
        $rejected = [...$scan, 'dedup_key' => 'rejected-scan', 'qr_code_value' => $studentOutsideScope->qr_code_value];
        $unknown = [...$scan, 'dedup_key' => 'unknown-qr-receipt', 'qr_code_value' => 'UNKNOWN-QR'];
        $duplicateUnknownCode = [...$unknown, 'dedup_key' => 'second-unknown-qr-receipt'];
        $this->upload($activation, $event, [$scan, $rejected, $unknown, $duplicateUnknownCode])->assertOk()
            ->assertJsonPath('scan_results.0.status', 'accepted')
            ->assertJsonPath('scan_results.1.reason', 'out_of_scope')
            ->assertJsonPath('scan_results.2.status', 'accepted')
            ->assertJsonPath('scan_results.3.status', 'accepted');

        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertSee('3 scans received')
            ->assertSee('1 awaiting server processing')
            ->assertSee('1 awaiting QR link')
            ->assertSee('Upload has rejections')
            ->assertSee('check the rejection reasons in the scanner app')
            ->assertDontSee('retry eligible scans')
            ->call('showSessionReceipts', $activation->json('scanner_session.id'))
            ->assertSeeInOrder(['east-gate-receipt', $scanner->name, 'Time-In'])
            ->assertSee('unknown-qr-receipt')
            ->assertDontSee('rejected-scan')
            ->assertDontSee('UNKNOWN-QR');

        $this->upload($activation, $event, [$scan])->assertOk()->assertJsonPath('scan_results.0.status', 'already_stored');

        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertSee('3 scans received')
            ->assertSee('Upload received')
            ->assertDontSee('Upload has rejections');
    }

    public function test_scope_admin_can_reconcile_a_routinely_closed_lost_device_once_and_other_uploads_keep_updating_attendance(): void
    {
        config(['queue.default' => 'database']);
        [$event, $scope, $day] = $this->eventContext();
        $admin = $this->scopeAdmin($scope->organization);
        $otherScope = $this->scope(
            $event,
            $this->organization($scope->organization->college, 'Visiting Society'),
            EventParticipationScope::ROLE_PARTICIPANT,
        );
        $otherAdmin = $this->scopeAdmin($otherScope->organization);
        [$lostScanner, $lostAssignment] = $this->assignScanner($scope, $admin, 'Lost Gate');
        [$otherScanner, $otherAssignment] = $this->assignScanner($otherScope, $otherAdmin, 'Visiting Gate');
        [$workingScanner, $workingAssignment] = $this->assignScanner($scope, $admin, 'Working Gate');
        $this->travelTo(now()->setTime(8, 0));
        $working = $this->activate($workingScanner, $workingAssignment);
        $this->travelTo(now()->setTime(9, 0));
        $lost = $this->activate($lostScanner, $lostAssignment);
        $visiting = $this->activate($otherScanner, $otherAssignment);
        $lostSession = $lost->json('scanner_session.id');
        $visitingSession = $visiting->json('scanner_session.id');
        $this->upload($visiting, $event, [$this->scan($visiting, $otherScanner, 'private-participant-receipt')])->assertOk()
            ->assertJsonPath('scan_results.0.status', 'accepted');

        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertDontSee('Visiting Gate')
            ->assertDontSee($visitingSession)
            ->call('showSessionReceipts', $visitingSession)->assertForbidden();
        Livewire::actingAs($otherAdmin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertSee('Visiting Gate')
            ->assertDontSee('Lost Gate')
            ->call('reportLostDevice', $lostSession)->assertForbidden();
        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->call('showSessionReceipts', 'invalid-session-id')->assertNotFound();

        $this->travelTo(now()->addMinute());
        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertSee('Close this assignment for new scans?')
            ->assertSee('Close this session for new scans?')
            ->call('closeAssignment', $lostAssignment->id)->assertSee('Upload only');
        $closure = AuditLog::where('action', 'scanner-session-closed')->sole();
        $this->assertSame($lostSession, $closure->details['scanner_session_id']);
        $this->assertDatabaseMissing('audit_logs', ['target_id' => $event->id, 'action' => 'scanner-session-revoked']);

        $confirmed = $this->scan($lost, $lostScanner, 'confirmed-before-closure');
        $afterClosure = [
            ...$confirmed,
            'dedup_key' => 'captured-at-closure',
            'elapsed_ms_since_anchor' => 60_000,
            'scanned_at' => now()->toISOString(),
        ];
        $this->upload($lost, $event, [[...$confirmed, 'device_id' => 'different-device']])->assertForbidden();
        $this->upload($lost, $event, [$confirmed, $afterClosure])->assertOk()
            ->assertJsonPath('scan_results.0.status', 'accepted')
            ->assertJsonPath('scan_results.1.reason', 'outside_scanner_session');
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 1024, '--queue' => 'attendance'])->assertExitCode(0);
        $record = AttendanceRecord::query()->where('event_participation_scope_id', $scope->id)->sole();
        $this->assertSame($day->sessions()->sole()->id, $record->event_day_session_id);
        $this->assertSame('09:00', $record->time_in->format('H:i'));

        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->call('showSessionReceipts', $lostSession)
            ->assertSee('Upload only · Last upload had rejections')
            ->assertSee('Only the original device can upload eligible scans captured before closure')
            ->assertSee('confirmed-before-closure')
            ->assertDontSee('private-participant-receipt')
            ->call('reportLostDevice', $lostSession)->assertHasErrors('incidentOutcome')
            ->set('incidentOutcome', 'local_scans_unrecoverable')
            ->call('reportLostDevice', $lostSession)
            ->assertSee('Reported lost')
            ->assertSee('Local-only scans are unrecoverable')
            ->assertSee('confirmed-before-closure')
            ->set('incidentOutcome', 'loss_unknown')
            ->call('reportLostDevice', $lostSession);

        $incident = AuditLog::where('action', 'scanner-device-loss-reported')->sole();
        $this->assertSame($admin->id, $incident->admin_id);
        $this->assertSame($event->id, $incident->details['event_id']);
        $this->assertSame($scope->id, $incident->details['event_participation_scope_id']);
        $this->assertSame($lostAssignment->id, $incident->details['scanner_assignment_id']);
        $this->assertSame($lostSession, $incident->details['scanner_session_id']);
        $this->assertSame('local_scans_unrecoverable', $incident->details['outcome']);
        $this->assertSame(1, $incident->details['confirmed_receipts_count']);
        $this->upload($lost, $event, [$confirmed])->assertUnauthorized()->assertJsonPath('reason', 'revoked');

        $earlierScan = $this->scan($working, $lostScanner, 'earlier-working-gate');
        $this->upload($working, $event, [$earlierScan])->assertOk()->assertJsonPath('scan_results.0.status', 'accepted');
        $this->artisan('queue:work', ['--once' => true, '--memory' => 1024, '--queue' => 'attendance'])->assertExitCode(0);
        $this->assertSame('08:00', $record->fresh()->time_in->format('H:i'));
        $this->assertDatabaseHas('raw_scans', ['dedup_key' => 'confirmed-before-closure', 'scanner_session_id' => $lostSession]);
        $this->assertDatabaseMissing('pending_student_links', ['event_id' => $event->id]);
    }

    public function test_sync_grace_ends_72_hours_after_the_final_session_and_overdue_devices_do_not_hold_up_attendance(): void
    {
        config(['queue.default' => 'database']);
        [$event, $scope] = $this->eventContext();
        $admin = $this->scopeAdmin($scope->organization);
        [$scanner, $assignment] = $this->assignScanner($scope, $admin, 'Grace Gate');
        [$overdueScanner, $overdueAssignment] = $this->assignScanner($scope, $admin, 'Overdue Gate');
        [$closedScanner, $closedAssignment] = $this->assignScanner($scope, $admin, 'Closed Gate');
        $activation = $this->activate($scanner, $assignment);
        $overdue = $this->activate($overdueScanner, $overdueAssignment);
        $closed = $this->activate($closedScanner, $closedAssignment);
        ScannerSession::findOrFail($overdue->json('scanner_session.id'))->update(['expires_at' => now()->addDay()]);

        $deadline = Carbon::parse('2026-11-28 12:00:00', 'Asia/Manila');
        $activation->assertJsonPath('scanner_session.sync_grace_ends_at', '2026-11-28T12:00:00+08:00');
        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertSee('Nov 28, 2026 12:00 PM')
            ->call('closeAssignment', $closedAssignment->id);

        $this->travelTo($deadline);
        $this->upload($activation, $event, [$this->scan($activation, $scanner, 'at-deadline')])->assertOk()
            ->assertJsonPath('scan_results.0.status', 'accepted');
        $this->artisan('queue:work', ['--once' => true, '--memory' => 1024, '--queue' => 'attendance'])->assertExitCode(0);
        $this->assertSame('09:00', AttendanceRecord::where('student_id', $scanner->id)->sole()->time_in->format('H:i'));

        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertSee('Overdue')
            ->assertSee('1 scan received')
            ->assertSee('Upload received');

        $this->travelTo($deadline->copy()->addSecond());
        foreach ([[$activation, $scanner], [$closed, $closedScanner]] as [$device, $student]) {
            $this->upload($device, $event, [$this->scan($device, $student, 'after-deadline')])
                ->assertUnauthorized()
                ->assertJsonPath('reason', 'expired')
                ->assertJsonPath('message', 'Scanner session expired. Contact the administrator for this organization about scans still on the device.');
        }
        $this->assertDatabaseMissing('raw_scans', ['dedup_key' => 'after-deadline']);
        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->assertSee('Uploads are closed. Refer the operator to the administrator for this organization.')
            ->assertSee('datetime="2026-11-28T12:00:01+08:00"', false)
            ->assertSee('1 scan received')
            ->assertDontSee('Upload received');
    }

    public function test_scanner_history_remains_reachable_from_the_dashboard_while_event_or_participant_approval_is_locked(): void
    {
        Queue::fake();
        [$event, $scope] = $this->eventContext();
        $admin = $this->scopeAdmin($scope->organization);
        $participant = $this->organization($scope->organization->college, 'Invited Society');
        $participantAdmin = $this->scopeAdmin($participant);
        $participantScope = $this->scope($event, $participant, EventParticipationScope::ROLE_PARTICIPANT);
        [$scanner, $assignment] = $this->assignScanner($participantScope, $participantAdmin, 'Participant Gate');
        $activation = $this->activate($scanner, $assignment);
        $this->upload($activation, $event, [$this->scan($activation, $scanner, 'recorded-before-ppa-lock')])->assertOk()
            ->assertJsonPath('scan_results.0.status', 'accepted');

        $assignment->update(['event_participation_scope_id' => null]);
        $participantScope->update(['ppa_required' => true, 'ppa_status' => EventParticipationScope::PPA_REVISION_REQUESTED]);
        $this->upload($activation, $event, [$this->scan($activation, $scanner, 'blocked-by-ppa-lock')])
            ->assertStatus(423)->assertJsonPath('reason', 'participant_ppa_locked');

        $this->actingAs($participantAdmin)->get(route('dashboard.events', ['workspace' => 'participating']))
            ->assertOk()
            ->assertSee(route('dashboard.events.show', $event), false);

        $this->get(route('dashboard.events.show', $event))
            ->assertOk()
            ->assertSee('Organization unavailable')
            ->assertSee('1 scan received');

        Livewire::actingAs($participantAdmin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->call('showSessionReceipts', $activation->json('scanner_session.id'))
            ->assertSee('recorded-before-ppa-lock')
            ->set('incidentOutcome', 'loss_unknown')
            ->call('reportLostDevice', $activation->json('scanner_session.id'))
            ->assertSee('Reported lost')
            ->assertSee('Local scan loss could not be determined');

        [$organizerScanner, $organizerAssignment] = $this->assignScanner($scope, $admin, 'Organizer Gate');
        $organizerActivation = $this->activate($organizerScanner, $organizerAssignment);
        $event->update([
            'status' => Event::STATUS_REVISION_REQUESTED,
            'pending_venue_amendment_reason' => 'The original venue is unavailable.',
        ]);
        $this->travelTo(now()->addMinute());
        $this->upload($organizerActivation, $event, [$this->scan($organizerActivation, $organizerScanner, 'blocked-by-event-lock')])
            ->assertStatus(423)->assertJsonPath('reason', 'proposal_locked');

        $this->actingAs($admin)->get(route('dashboard.events.show', $event))
            ->assertOk()
            ->assertSee('Event locked')
            ->assertSee('Organizer Gate')
            ->assertSee('Scanning locked')
            ->assertSee('Scanning stays locked until OSA approves the replacement permit.')
            ->assertSee('datetime="2026-11-25T09:01:00+08:00"', false)
            ->assertDontSee('Participant Gate');
        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->call('closeAssignment', $assignment->id)->assertForbidden();
    }

    private function eventContext(): array
    {
        $university = University::factory()->create();
        $college = College::factory()->for($university)->create();
        $organization = $this->organization($college, 'Organizer Society');
        $event = Event::factory()->for($organization)->create([
            'status' => Event::STATUS_APPROVED,
            'start_date' => today(),
            'end_date' => today(),
        ]);
        $day = $event->eventDays()->create([
            'day_number' => 1,
            'date' => today(),
            'start_time' => '08:00',
            'end_time' => '17:00',
        ]);
        $day->sessions()->create([
            'session_number' => 1,
            'name' => 'Morning session',
            'start_time' => '08:00',
            'end_time' => '12:00',
        ]);

        return [$event, $this->scope($event, $organization, EventParticipationScope::ROLE_ORGANIZER), $day];
    }

    private function organization(College $college, string $name): Organization
    {
        return Organization::create([
            'college_id' => $college->id,
            'name' => $name,
            'acronym' => Str::of($name)->before(' ')->upper()->toString(),
            'type' => 'society',
        ]);
    }

    private function scope(Event $event, Organization $organization, string $role): EventParticipationScope
    {
        return $event->participationScopes()->create([
            'participation_role' => $role,
            'participant_type' => 'organization',
            'organization_id' => $organization->id,
            'participant_name_snapshot' => $organization->name,
            'capture_mode' => 'own_scanning',
            'ppa_status' => EventParticipationScope::PPA_NOT_REQUIRED,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);
    }

    private function scopeAdmin(Organization $organization): User
    {
        $admin = User::factory()->create(['organization_id' => $organization->id]);
        app(AdminAssignmentService::class)->createAssignment(
            user: $admin,
            roleName: 'Society Admin',
            organization: $organization,
            college: $organization->college,
            academicYear: '2026-2027',
            termStart: '2026-07-01',
            termEnd: '2027-06-30',
            positionTitle: 'President',
            approvedBy: $admin,
            isPrimaryAdmin: true,
        );

        return $admin;
    }

    private function assignScanner(EventParticipationScope $scope, User $admin, string $label): array
    {
        $scanner = User::factory()->create([
            'name' => $label.' operator',
            'organization_id' => $scope->organization_id,
            'qr_code_value' => (string) Str::uuid(),
        ]);
        $scanner->assignRole('Student');
        $assignment = EventScannerAssignment::create([
            'event_id' => $scope->event_id,
            'event_participation_scope_id' => $scope->id,
            'scanner_user_id' => $scanner->id,
            'assigned_by_user_id' => $admin->id,
            'label' => $label,
            'status' => EventScannerAssignment::STATUS_ACTIVE,
            'expires_at' => app(EventLifecycleService::class)->syncGraceEndsAt($scope->event),
            'max_devices' => 1,
        ]);

        return [$scanner, $assignment];
    }

    private function activate(User $scanner, EventScannerAssignment $assignment): TestResponse
    {
        Auth::forgetGuards();
        $token = $scanner->createToken('mobile', ['scanner-assignments'])->plainTextToken;

        return $this->withToken($token)
            ->postJson("/api/v1/scanner/assignments/{$assignment->id}/activate", ['app_version' => '1.1.0', 'device_id' => $assignment->id])
            ->assertOk();
    }

    private function scan(TestResponse $activation, User $scanner, string $key, string $type = 'time_in'): array
    {
        return [
            'dedup_key' => $key,
            'qr_code_value' => $scanner->qr_code_value,
            'scan_type' => $type,
            'device_id' => $activation->json('assignment.id'),
            'scanned_at' => $activation->json('server_time_utc'),
            'time_anchor_id' => $activation->json('time_anchor_id'),
            'elapsed_ms_since_anchor' => 0,
            'manual_entry' => false,
        ];
    }

    private function upload(TestResponse $activation, Event $event, array $scans): TestResponse
    {
        Auth::forgetGuards();

        return $this->withToken($activation->json('token'))
            ->postJson('/api/v1/attendance/sync', ['event_id' => $event->id, 'scans' => $scans]);
    }

    public function test_organizer_sees_readiness_before_and_live_figures_during_the_event(): void
    {
        Queue::fake();
        [$event, $scope] = $this->eventContext();
        $admin = $this->scopeAdmin($scope->organization);
        $panel = fn () => Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id]);
        [$scanner, $assignment] = $this->assignScanner($scope, $admin, 'East Gate');

        $event->update(['start_date' => today()->addDay(), 'end_date' => today()->addDay()]);
        $before = $panel()->assertSee('Ready to scan')->assertDontSee('Scanning today');
        $this->assertSame([1, 0], [$before->viewData('readiness')['scanners'], $before->viewData('readiness')['phones']]);
        $registered = $before->viewData('readiness')['registered'];
        $scanner->update(['qr_code_value' => null]);
        $this->assertSame($registered - 1, $panel()->viewData('readiness')['registered']);
        $scanner->update(['qr_code_value' => 'EAST-GATE-QR']);

        $event->update(['start_date' => today(), 'end_date' => today()]);
        $activation = $this->activate($scanner, $assignment);
        Auth::forgetGuards();
        $this->withToken($activation->json('token'))->getJson("/api/v1/events/{$event->id}/hydrate")->assertOk();
        $scan = $this->scan($activation, $scanner, 'known');
        $this->upload($activation, $event, [$scan, [...$scan, 'dedup_key' => 'u1', 'qr_code_value' => 'UNKNOWN'], [...$scan, 'dedup_key' => 'u2', 'qr_code_value' => 'UNKNOWN']])->assertOk();

        $during = $panel()->assertSee('Scanning today')->assertSee('1 of 1');
        $this->assertSame(1, $during->viewData('readiness')['phones']);
        $live = $during->viewData('live');
        $this->assertSame([1, 1, 1, 1], [$live['phones'], $live['recent'], $live['processing'], $live['unlinked']]);
        $this->travel(20)->minutes();
        $this->assertSame(0, $panel()->viewData('live')['recent']);

        $this->travel(2)->days();
        $panel()->assertDontSee('Ready to scan')->assertDontSee('Scanning today');
    }

    public function test_student_sees_an_uploaded_scan_that_is_still_processing(): void
    {
        Queue::fake();
        [$event, $scope] = $this->eventContext();
        [$scanner, $assignment] = $this->assignScanner($scope, $this->scopeAdmin($scope->organization), 'East Gate');
        $activation = $this->activate($scanner, $assignment);
        $this->upload($activation, $event, [$this->scan($activation, $scanner, 'known')])->assertOk();

        $other = User::factory()->create();
        $other->assignRole('Student');
        Auth::forgetGuards();
        $this->actingAs($scanner)->get(route('portal'))->assertOk()->assertSee('Scanned, still processing')->assertDontSee('No attendance records');
        $this->actingAs($other)->get(route('portal'))->assertOk()->assertDontSee('Scanned, still processing');

        RawScan::query()->update(['processed_at' => now()]);
        $this->actingAs($scanner)->get(route('portal'))->assertOk()->assertDontSee('Scanned, still processing');
    }
}
