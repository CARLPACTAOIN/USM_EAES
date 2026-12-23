<?php

namespace Tests\Formal;

use App\Jobs\ResolveAttendanceJob;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PendingStudentLink;
use App\Models\RawScan;
use App\Models\User;
use App\Services\ParticipationScopeService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Group;

class FormalSyncResolutionTest extends FormalTestCase
{
    /** Frozen at 2026-11-25 13:00 Asia/Manila. */
    #[Group('FT-36a')]
    public function test_ft_36a_unauthorized_resolution_preserves_pending_link_raw_scan_and_audit(): void
    {
        [$link, $scan, $student] = $this->pendingContext();
        $outsider = $this->student(Organization::factory()->create());
        $beforeLink = $link->fresh()->getRawOriginal();
        $beforeScan = $scan->fresh()->getRawOriginal();

        $this->actingAs($outsider)->post(route('dashboard.pending-links.resolve', $link), ['student_id' => $student->id])
            ->assertForbidden();
        $this->assertSame($beforeLink, $link->fresh()->getRawOriginal());
        $this->assertSame($beforeScan, $scan->fresh()->getRawOriginal());
        $this->assertDatabaseMissing('audit_logs', ['target_id' => $link->id]);
        Queue::assertNotPushed(ResolveAttendanceJob::class);
    }

    /** Frozen at 2026-11-25 13:00 Asia/Manila. */
    #[Group('FT-36b')]
    public function test_ft_36b_links_scan_audits_scoped_actor_and_queues_resolution(): void
    {
        [$link, $scan, $student] = $this->pendingContext();
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $this->actingAs($osa)->post(route('dashboard.pending-links.resolve', $link), [
            'student_id' => $student->id,
            'notes' => 'Fictional credential confirmed for matching participant.',
        ])->assertSessionHas('success');
        $this->assertSame('resolved', $link->fresh()->status);
        $this->assertSame($student->id, $link->fresh()->resolved_student_id);
        $this->assertSame($student->id, $scan->fresh()->student_id);
        $this->assertResolutionAudit($link, $osa, 'resolve-pending-student-link', 'linked');
        Queue::assertPushed(ResolveAttendanceJob::class, function (ResolveAttendanceJob $job) use ($link, $student) {
            $properties = (array) $job;

            return $properties["\0*\0eventId"] === $link->event_id
                && $properties["\0*\0eventParticipationScopeId"] === $link->event_participation_scope_id
                && $properties["\0*\0studentIds"] === [$student->id];
        });
        Queue::assertPushed(ResolveAttendanceJob::class, 1);
    }

    /** Frozen at 2026-11-25 13:00 Asia/Manila. */
    #[Group('FT-36c')]
    public function test_ft_36c_flags_unaccredited_scan_with_scoped_audit_and_no_resolution_job(): void
    {
        [$link, $scan] = $this->pendingContext();
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $this->actingAs($osa)->post(route('dashboard.pending-links.flag', $link), ['notes' => 'Fictional unaccredited credential.'])
            ->assertSessionHas('success');
        $this->assertSame('flagged', $link->fresh()->status);
        $this->assertNull($scan->fresh()->student_id);
        $this->assertResolutionAudit($link, $osa, 'flag-pending-student-link', 'flagged');
        Queue::assertNotPushed(ResolveAttendanceJob::class);
    }

    /** @return array{PendingStudentLink, RawScan, User} */
    private function pendingContext(): array
    {
        $this->travelTo(Carbon::parse('2026-11-25 13:00', 'Asia/Manila'));
        Queue::fake([ResolveAttendanceJob::class]);
        $organization = Organization::factory()->create();
        $event = Event::factory()->for($organization)->create(['status' => Event::STATUS_APPROVED]);
        $scope = app(ParticipationScopeService::class)->ensureOrganizerScope($event);
        $student = $this->student($organization);
        $link = PendingStudentLink::create([
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope->id,
            'organization_id' => $organization->id,
            'qr_code_value' => 'FORMAL-PENDING-QR',
            'status' => 'pending',
        ]);
        $scan = RawScan::create([
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope->id,
            'qr_code_value' => $link->qr_code_value,
            'scan_type' => 'time_in',
            'scanned_at' => now(),
            'server_received_at' => now(),
            'device_id' => 'formal-resolution-device',
            'manual_entry' => false,
            'dedup_key' => 'formal-pending-raw',
        ]);

        return [$link, $scan, $student];
    }

    private function assertResolutionAudit(PendingStudentLink $link, User $osa, string $action, string $disposition): void
    {
        $audit = AuditLog::where('target_id', $link->id)->where('action', $action)->sole();
        $this->assertSame($osa->id, $audit->admin_id);
        $this->assertSame($link->organization_id, $audit->details['organization_id']);
        $this->assertSame($link->event_participation_scope_id, $audit->details['event_participation_scope_id']);
        $this->assertSame($disposition, $audit->details['outcome']);
    }
}
