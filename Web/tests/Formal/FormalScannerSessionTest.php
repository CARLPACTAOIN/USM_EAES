<?php

namespace Tests\Formal;

use App\Livewire\Dashboard\EventScannerAccess;
use App\Models\AttendanceRecord;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\Organization;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\EventLifecycleService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;

class FormalScannerSessionTest extends FormalTestCase
{
    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-16a')]
    public function test_ft_16a_expired_assignment_denies_activation_without_creating_a_session(): void
    {
        [$event, $scanner, $assignment] = $this->scannerContext();
        $assignment->update(['expires_at' => now()->subSecond()]);
        $this->activate($scanner, $assignment)
            ->assertStatus(423)->assertJsonPath('reason', 'assignment_inactive')
            ->assertJsonPath('message', 'This scanner assignment is no longer active.');
        $this->assertDatabaseMissing('scanner_sessions', ['event_id' => $event->id]);
    }

    /** Anchor at 2026-11-25 09:00, routine closure and receipt at 09:01 Asia/Manila. */
    #[Group('FT-16b')]
    public function test_ft_16b_original_device_receives_durable_confirmation_for_preclosure_scan(): void
    {
        [$event, $scanner, $assignment, $admin] = $this->scannerContext();
        $activation = $this->activate($scanner, $assignment)->assertOk();
        $this->travelTo(now()->addMinute());
        $this->manageSession($admin, $event, $activation, 'closeSession');
        $scan = $this->scan($activation, $scanner, 'formal-before-closure');
        $this->upload($event, $activation, [$scan])
            ->assertOk()->assertJsonPath('scan_results.0.status', 'accepted')
            ->assertJsonPath('confirmed_keys', [$scan['dedup_key']]);
        $this->assertDatabaseHas('raw_scans', [
            'event_id' => $event->id,
            'student_id' => $scanner->id,
            'dedup_key' => $scan['dedup_key'],
        ]);
    }

    /** Anchor at 2026-11-25 09:00, closure, capture and receipt at 09:01 Asia/Manila. */
    #[Group('FT-16c')]
    public function test_ft_16c_capture_at_routine_closure_is_denied_without_persistence(): void
    {
        [$event, $scanner, $assignment, $admin] = $this->scannerContext();
        $activation = $this->activate($scanner, $assignment)->assertOk();
        $this->travelTo(now()->addMinute());
        $this->manageSession($admin, $event, $activation, 'closeSession');
        $scan = $this->scan($activation, $scanner, 'formal-at-closure', 60_000);
        $this->upload($event, $activation, [$scan])->assertOk()
            ->assertJsonPath('scan_results.0.status', 'rejected')
            ->assertJsonPath('scan_results.0.reason', 'outside_scanner_session')
            ->assertJsonPath('confirmed_keys', []);
        $this->assertNoScanOrAttendance($event);
    }

    /** Anchor at 2026-11-25 09:00, closure and receipt at 09:01 Asia/Manila. */
    #[Group('FT-16d')]
    public function test_ft_16d_routinely_closed_session_denies_another_device_without_persistence(): void
    {
        [$event, $scanner, $assignment, $admin] = $this->scannerContext();
        $activation = $this->activate($scanner, $assignment)->assertOk();
        $this->travelTo(now()->addMinute());
        $this->manageSession($admin, $event, $activation, 'closeSession');
        $scan = $this->scan($activation, $scanner, 'formal-other-device');
        $this->upload($event, $activation, [[...$scan, 'device_id' => 'formal-foreign-device']])
            ->assertForbidden()->assertJsonPath('reason', 'device_mismatch');
        $this->assertNoScanOrAttendance($event);
    }

    /** Anchor at 2026-11-25 09:00, closure at 09:01, receipt 2026-11-28 12:00:01 Asia/Manila. */
    #[Group('FT-16e')]
    public function test_ft_16e_routinely_closed_session_denies_upload_after_grace_without_persistence(): void
    {
        [$event, $scanner, $assignment, $admin] = $this->scannerContext();
        $activation = $this->activate($scanner, $assignment)->assertOk()
            ->assertJsonPath('scanner_session.sync_grace_ends_at', '2026-11-28T12:00:00+08:00');
        $this->travelTo(now()->addMinute());
        $this->manageSession($admin, $event, $activation, 'closeSession');
        $this->travelTo(Carbon::parse('2026-11-28 12:00:01', 'Asia/Manila'));
        $this->upload($event, $activation, [$this->scan($activation, $scanner, 'formal-after-grace')])
            ->assertUnauthorized()->assertJsonPath('reason', 'expired');
        $this->assertNoScanOrAttendance($event);
    }

    /** Anchor at 2026-11-25 09:00, direct security revocation and receipt at 09:01 Asia/Manila. */
    #[Group('FT-16f')]
    public function test_ft_16f_security_revocation_denies_preclosure_scan_without_persistence(): void
    {
        [$event, $scanner, $assignment, $admin] = $this->scannerContext();
        $activation = $this->activate($scanner, $assignment)->assertOk();
        $this->travelTo(now()->addMinute());
        $this->manageSession($admin, $event, $activation, 'revokeSession');
        $this->upload($event, $activation, [$this->scan($activation, $scanner, 'formal-security')])
            ->assertUnauthorized()->assertJsonPath('reason', 'revoked');
        $this->assertNoScanOrAttendance($event);
    }

    /** Anchor at 2026-11-25 09:00, closure at 09:01, security escalation and receipt at 09:02 Asia/Manila. */
    #[Group('FT-16g')]
    public function test_ft_16g_escalated_closure_denies_preclosure_scan_without_persistence(): void
    {
        [$event, $scanner, $assignment, $admin] = $this->scannerContext();
        $activation = $this->activate($scanner, $assignment)->assertOk();
        $this->travelTo(now()->addMinute());
        $this->manageSession($admin, $event, $activation, 'closeSession');
        $this->travelTo(now()->addMinute());
        $this->manageSession($admin, $event, $activation, 'revokeSession');
        $this->upload($event, $activation, [$this->scan($activation, $scanner, 'formal-escalated')])
            ->assertUnauthorized()->assertJsonPath('reason', 'revoked');
        $this->assertNoScanOrAttendance($event);
    }

    /** Frozen at 2026-11-25 09:00 for activation and 12:00 for receipt, Asia/Manila. */
    #[Group('FT-42')]
    public function test_ft_42_accepted_scans_show_independent_completion_and_punctuality(): void
    {
        [$event, $first, $assignment, $admin] = $this->scannerContext();
        $first->update(['name' => 'Formal Complete Participant']);
        $second = $this->student($event->organization, ['name' => 'Formal Partial Participant', 'qr_code_value' => 'FORMAL-SECOND']);
        $event->update(['event_late_cutoff_min' => 15]);
        $activation = $this->activate($first, $assignment)->assertOk();
        $this->travelTo(now()->setTime(12, 0));
        $this->upload($event, $activation, [
            $this->scan($activation, $first, 'formal-complete-in'),
            $this->scan($activation, $first, 'formal-complete-out', 10_800_000, 'time_out'),
            $this->scan($activation, $second, 'formal-partial-in', 3_600_000),
        ])->assertOk()->assertJsonPath('confirmed_keys', [
            'formal-complete-in', 'formal-complete-out', 'formal-partial-in',
        ]);

        $records = AttendanceRecord::where('event_id', $event->id)->get()->keyBy('student_id');
        $this->assertCount(2, $records);
        $this->assertSame('complete', $records[$first->id]->completion_status);
        $this->assertSame('present_on_time', $records[$first->id]->society_status);
        $this->assertSame('partial', $records[$second->id]->completion_status);
        $this->assertSame('late_cutoff', $records[$second->id]->society_status);
        $this->actingAs($admin)->get(route('dashboard.events.analytics', ['event' => $event, 'tab' => 'attendance']))->assertOk()
            ->assertSee($first->name)->assertSee($second->name)
            ->assertSee('Complete')->assertSee('On time')->assertSee('Partial')->assertSee('Late');
    }

    /** Anchor at 2026-11-25 09:00 and receipt at 16:00 Asia/Manila. */
    #[Group('FT-43')]
    public function test_ft_43_session_gap_capture_cannot_create_attendance_on_the_server(): void
    {
        [$event, $scanner, $assignment] = $this->scannerContext();
        $day = $event->eventDays()->sole();
        $day->update(['end_time' => '16:00']);
        $day->sessions()->sole()->update(['end_time' => '10:00']);
        $afternoon = $day->sessions()->create([
            'session_number' => 2, 'name' => 'Formal afternoon', 'start_time' => '15:00', 'end_time' => '16:00',
        ]);
        $activation = $this->activate($scanner, $assignment)->assertOk();

        $this->travelTo(now()->setTime(16, 0));
        $gap = $this->scan($activation, $scanner, 'formal-session-gap', 10_800_000);
        $this->upload($event, $activation, [$gap])->assertOk()
            ->assertJsonPath('scan_results.0.status', 'rejected')
            ->assertJsonPath('scan_results.0.reason', 'session_time_in_window_closed')
            ->assertJsonPath('confirmed_keys', []);
        $this->assertNoScanOrAttendance($event);

        $this->upload($event, $activation, [
            $this->scan($activation, $scanner, 'formal-session-one'),
            $this->scan($activation, $scanner, 'formal-session-two', 21_600_000),
        ])->assertOk()->assertJsonCount(2, 'confirmed_keys');
        $this->assertEqualsCanonicalizing(
            [$day->sessions()->where('session_number', 1)->sole()->id, $afternoon->id],
            AttendanceRecord::where('event_id', $event->id)->pluck('event_day_session_id')->all(),
        );
        $this->assertDatabaseMissing('raw_scans', ['dedup_key' => $gap['dedup_key']]);
    }

    /** @return array{Event, User, EventScannerAssignment, User} */
    private function scannerContext(): array
    {
        $this->travelTo(Carbon::parse('2026-11-25 09:00', 'Asia/Manila'));
        $organization = Organization::factory()->create();
        $event = Event::factory()->for($organization)->create([
            'status' => Event::STATUS_APPROVED,
            'start_date' => today(),
            'end_date' => today(),
        ]);
        $day = $event->eventDays()->create([
            'day_number' => 1,
            'date' => today(),
            'start_time' => '09:00',
            'end_time' => '12:00',
        ]);
        $day->sessions()->create([
            'session_number' => 1, 'name' => 'Formal morning', 'start_time' => '09:00', 'end_time' => '12:00',
        ]);
        $scope = $event->participationScopes()->create([
            'participation_role' => EventParticipationScope::ROLE_ORGANIZER,
            'participant_type' => 'organization',
            'organization_id' => $organization->id,
            'participant_name_snapshot' => $organization->name,
            'capture_mode' => 'own_scanning',
            'ppa_status' => EventParticipationScope::PPA_NOT_REQUIRED,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);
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
        $scanner = $this->student($organization, ['qr_code_value' => 'FORMAL-SCANNER-QR']);
        $assignment = EventScannerAssignment::create([
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope->id,
            'scanner_user_id' => $scanner->id,
            'assigned_by_user_id' => $admin->id,
            'label' => 'Formal gate',
            'status' => EventScannerAssignment::STATUS_ACTIVE,
            'expires_at' => app(EventLifecycleService::class)->syncGraceEndsAt($event),
            'max_devices' => 1,
        ]);

        return [$event, $scanner, $assignment, $admin];
    }

    private function activate(User $scanner, EventScannerAssignment $assignment): TestResponse
    {
        Auth::forgetGuards();

        return $this->withToken($scanner->createToken('formal-mobile', ['scanner-assignments'])->plainTextToken)
            ->postJson("/api/v1/scanner/assignments/{$assignment->id}/activate", ['device_id' => 'formal-original-device', 'app_version' => '1.1.0']);
    }

    private function manageSession(User $admin, Event $event, TestResponse $activation, string $action): void
    {
        Livewire::actingAs($admin)->test(EventScannerAccess::class, ['eventId' => $event->id])
            ->call($action, $activation->json('scanner_session.id'))->assertHasNoErrors();
    }

    private function scan(TestResponse $activation, User $student, string $key, int $elapsed = 0, string $type = 'time_in'): array
    {
        return [
            'dedup_key' => $key,
            'qr_code_value' => $student->qr_code_value,
            'scan_type' => $type,
            'device_id' => 'formal-original-device',
            'scanned_at' => Carbon::parse($activation->json('server_time_utc'))->addMilliseconds($elapsed)->toISOString(),
            'time_anchor_id' => $activation->json('time_anchor_id'),
            'elapsed_ms_since_anchor' => $elapsed,
            'manual_entry' => false,
        ];
    }

    private function upload(Event $event, TestResponse $activation, array $scans): TestResponse
    {
        Auth::forgetGuards();

        return $this->withToken($activation->json('token'))
            ->postJson('/api/v1/attendance/sync', ['event_id' => $event->id, 'scans' => $scans]);
    }

    private function assertNoScanOrAttendance(Event $event): void
    {
        $this->assertDatabaseMissing('raw_scans', ['event_id' => $event->id]);
        $this->assertDatabaseMissing('attendance_records', ['event_id' => $event->id]);
    }
}
