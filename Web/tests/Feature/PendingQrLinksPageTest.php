<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\PendingQrLinks;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\PendingStudentLink;
use App\Models\RawScan;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\AttendanceSyncPersistenceService;
use App\Services\EventLifecycleService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PendingQrLinksPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_filter_shows_link_history_and_scan_totals(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = $this->grantOsaAuthority(User::factory()->create());
        $organization = Organization::create([
            'name' => 'Scan Review Society',
            'acronym' => 'SRS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $event = Event::factory()->for($organization)->create();
        $otherEvent = Event::factory()->for($organization)->create();
        $student = User::factory()->create();

        foreach (['pending' => 'PENDING-QR', 'resolved' => 'LINKED-QR', 'flagged' => 'FLAGGED-QR'] as $status => $qr) {
            PendingStudentLink::create([
                'event_id' => $event->id,
                'organization_id' => $organization->id,
                'qr_code_value' => $qr,
                'status' => $status,
            ]);
        }

        foreach ([
            [$event, 'LINKED-QR', '2026-12-10 14:15:10'],
            [$event, 'LINKED-QR', '2026-12-10 09:05:02'],
            [$event, 'LINKED-QR', '2026-12-10 12:00:00'],
            [$otherEvent, 'LINKED-QR', '2026-12-09 08:00:00'],
            [$event, 'OTHER-QR', '2026-12-10 18:00:00'],
        ] as $index => [$scanEvent, $qr, $scannedAt]) {
            RawScan::create([
                'event_id' => $scanEvent->id,
                'qr_code_value' => $qr,
                'student_id' => $student->id,
                'scan_type' => 'time_in',
                'scanned_at' => $scannedAt,
                'device_id' => 'history-test-device',
                'dedup_key' => 'history-test-'.$index,
            ]);
        }

        $this->actingAs($admin)->get(route('dashboard.pending-links', ['status' => 'linked']))
            ->assertOk()
            ->assertSee('LINKED-QR')
            ->assertDontSee('PENDING-QR')
            ->assertDontSee('FLAGGED-QR')
            ->assertSeeInOrder(['First:', 'Dec 10, 2026 9:05:02 AM', 'Last:', 'Dec 10, 2026 2:15:10 PM'])
            ->assertDontSee('Confirm resolve')
            ->assertDontSee('Confirm flag');

        $component = Livewire::test(PendingQrLinks::class)
            ->assertSee('PENDING-QR')
            ->assertDontSee('LINKED-QR')
            ->assertDontSee('FLAGGED-QR')
            ->assertSee('Confirm resolve')
            ->assertSee('Confirm flag')
            ->set('status', 'linked')
            ->assertSee('LINKED-QR');

        $row = $component->viewData('pendingLinks')->sole();
        $this->assertSame(3, $row->scan_count);
        $this->assertSame('2026-12-10 09:05:02', $row->first_scanned_at->toDateTimeString());
        $this->assertSame('2026-12-10 14:15:10', $row->last_scanned_at->toDateTimeString());

        $component->set('status', 'flagged')
            ->assertSee('FLAGGED-QR')
            ->assertDontSee('PENDING-QR')
            ->assertDontSee('LINKED-QR')
            ->assertDontSee('Confirm resolve')
            ->assertDontSee('Confirm flag');

        $this->assertSame(0, $component->viewData('pendingLinks')->sole()->scan_count);
    }

    public function test_event_completes_once_every_unlinked_scan_is_flagged(): void
    {
        [$event, $scope, $admin] = $this->endedEventContext();
        $visitor = $this->unlinkedScan($event, $scope, 'VISITOR-QR');
        $other = $this->unlinkedScan($event, $scope, 'OTHER-VISITOR-QR');
        $this->assertSame('processing', $this->phase($event));

        $page = Livewire::actingAs($admin)->test(PendingQrLinks::class)->call('flagLink', $visitor->id);
        $this->assertSame('processing', $this->phase($event), 'The other scan still needs a decision.');

        $page->call('flagLink', $other->id);
        $this->assertSame('completed', $this->phase($event));
    }

    public function test_flag_can_be_undone_and_is_logged(): void
    {
        [$event, $scope, $admin] = $this->endedEventContext();
        $link = $this->unlinkedScan($event, $scope, 'MISTAKE-QR');

        Livewire::actingAs($admin)->test(PendingQrLinks::class)
            ->set('flagNotes.'.$link->id, 'Not a student')
            ->call('flagLink', $link->id)
            ->set('status', 'flagged')
            ->assertSee('Unflag')
            ->call('unflagLink', $link->id)
            ->assertSee('Scan returned to Pending.')
            ->assertDontSee('MISTAKE-QR')
            ->call('unflagLink', $link->id)
            ->assertSee('Only flagged scans can be unflagged.');

        $link->refresh();
        $this->assertSame('pending', $link->status);
        $this->assertNull($link->flagged_by);
        $this->assertNull($link->flagged_at);
        $this->assertNull($link->notes);
        $this->assertSame('processing', $this->phase($event));

        $audit = AuditLog::where('action', 'unflag-pending-student-link')->sole();
        $this->assertSame($link->id, $audit->target_id);
        $this->assertSame($admin->id, $audit->admin_id);
        $this->assertSame('Not a student', $audit->details['previous_flag_reason']);
    }

    public function test_unflagging_is_refused_when_the_same_code_is_already_pending(): void
    {
        [$event, $scope, $admin] = $this->endedEventContext();
        $flagged = $this->unlinkedScan($event, $scope, 'TWICE-QR');
        $flagged->update(['status' => 'flagged']);
        $flagged->replicate()->fill(['status' => 'pending'])->save();

        Livewire::actingAs($admin)->test(PendingQrLinks::class)
            ->call('unflagLink', $flagged->id)
            ->assertSee('This QR code is already in Pending for this event.');

        $this->assertSame('flagged', $flagged->fresh()->status);
    }

    public function test_other_organization_cannot_unflag_a_scan(): void
    {
        [$event, $scope] = $this->endedEventContext();
        $link = $this->unlinkedScan($event, $scope, 'PRIVATE-QR');
        $link->update(['status' => 'flagged']);

        Livewire::actingAs(User::factory()->create())->test(PendingQrLinks::class)->assertForbidden();

        $outsider = User::factory()->create();
        $otherOrganization = Organization::create(['name' => 'Other Society', 'acronym' => 'OTH', 'type' => 'society', 'status' => 'active']);
        app(AdminAssignmentService::class)->createAssignment(
            user: $outsider,
            roleName: 'Society Admin',
            organization: $otherOrganization,
            college: null,
            academicYear: '2026-2027',
            termStart: today()->subMonth()->toDateString(),
            termEnd: today()->addMonths(6)->toDateString(),
            positionTitle: 'Other society admin',
            approvedBy: $outsider,
            isPrimaryAdmin: true,
        );
        Livewire::actingAs($outsider->fresh())->test(PendingQrLinks::class)
            ->call('unflagLink', $link->id)
            ->assertForbidden();

        $this->assertSame('flagged', $link->fresh()->status);
    }

    public function test_later_scan_of_a_flagged_code_does_not_need_flagging_again(): void
    {
        [$event, $scope] = $this->endedEventContext();
        $this->unlinkedScan($event, $scope, 'REPEAT-QR')->update(['status' => 'flagged']);

        $this->syncUnknown($event, $scope, 'REPEAT-QR');

        $this->assertSame(2, RawScan::where('qr_code_value', 'REPEAT-QR')->count());
        $this->assertSame(1, PendingStudentLink::where('qr_code_value', 'REPEAT-QR')->count());
        $this->assertSame('completed', $this->phase($event));
    }

    public function test_flag_only_settles_scans_of_its_own_participation_scope(): void
    {
        [$event, $scope] = $this->endedEventContext();
        $partner = Organization::create(['name' => 'Partner Society', 'acronym' => 'PRT', 'type' => 'society', 'status' => 'active']);
        $partnerScope = EventParticipationScope::create([
            'event_id' => $event->id,
            'organization_id' => $partner->id,
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);
        $this->unlinkedScan($event, $scope, 'SHARED-QR')->update(['status' => 'flagged']);
        $partnerLink = $this->unlinkedScan($event, $partnerScope, 'SHARED-QR');
        $this->assertSame('pending', $partnerLink->status);

        // Even without a pending row, the partner's scan has no decision of its own.
        $partnerLink->delete();
        $this->assertSame('processing', $this->phase($event));
    }

    public function test_pending_scans_stop_holding_the_event_after_the_review_period(): void
    {
        [$event, $scope] = $this->endedEventContext();
        $link = $this->unlinkedScan($event, $scope, 'NEVER-REVIEWED-QR');
        $lifecycles = app(EventLifecycleService::class);
        $deadline = $lifecycles->unlinkedScanReviewEndsAt($event);

        $this->assertSame('processing', $lifecycles->determinePhase($event, $deadline->copy()->subMinute()));
        $this->assertSame('completed', $lifecycles->determinePhase($event, $deadline->copy()));
        $this->assertSame('pending', $link->fresh()->status, 'The scan can still be linked later.');

        // A linked scan that is not processed yet is real attendance and always holds the event.
        RawScan::query()->update(['student_id' => User::factory()->create()->id]);
        $this->assertSame('processing', $lifecycles->determinePhase($event, $deadline->copy()));
    }

    /** @return array{0: Event, 1: EventParticipationScope, 2: User} */
    private function endedEventContext(): array
    {
        $this->seed(RolePermissionSeeder::class);
        $organization = Organization::create([
            'name' => 'Scan Review Society',
            'acronym' => 'SRS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $date = today()->subDays(3);
        $event = Event::factory()->for($organization)->create(['status' => 'approved', 'start_date' => $date, 'end_date' => $date]);
        EventDay::create([
            'event_id' => $event->id,
            'day_number' => 1,
            'date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
        ]);
        $scope = EventParticipationScope::firstOrCreate(
            ['event_id' => $event->id, 'organization_id' => $organization->id],
            ['participation_role' => EventParticipationScope::ROLE_ORGANIZER, 'status' => EventParticipationScope::STATUS_ACTIVE],
        );

        return [$event, $scope, $this->grantOsaAuthority(User::factory()->create())];
    }

    private function unlinkedScan(Event $event, EventParticipationScope $scope, string $qr): PendingStudentLink
    {
        $this->syncUnknown($event, $scope, $qr);

        return PendingStudentLink::where('qr_code_value', $qr)
            ->where('event_participation_scope_id', $scope->id)
            ->sole();
    }

    private function syncUnknown(Event $event, EventParticipationScope $scope, string $qr): void
    {
        app(AttendanceSyncPersistenceService::class)->persist($event, $scope, [[
            'id' => (string) Str::uuid(),
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope->id,
            'student_id' => null,
            'qr_code_value' => $qr,
            'scan_type' => 'time_in',
            'scanned_at' => $event->start_date->copy()->setTime(8, 0),
            'server_received_at' => now(),
            'device_id' => 'settlement-device',
            'manual_entry' => false,
            'dedup_key' => (string) Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]]);
    }

    private function phase(Event $event): string
    {
        return app(EventLifecycleService::class)->determinePhase($event->fresh());
    }
}
