<?php

namespace Tests\Feature;

use App\Jobs\ResolveAttendanceJob;
use App\Models\AdminAssignment;
use App\Models\AttendanceRecord;
use App\Models\College;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventDaySession;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\PendingStudentLink;
use App\Models\RawScan;
use App\Models\University;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\AttendanceSyncPersistenceService;
use App\Services\EventAnalyticsCache;
use App\Services\ScannerSessionService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class AttendanceSyncConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_active_attendance_and_pending_link_identities_are_database_enforced(): void
    {
        [$event, $scope, $day, $student] = $this->attendanceContext();

        $this->createAttendanceRecord($event, $scope, $day, $student);

        $this->expectException(QueryException::class);
        $this->createAttendanceRecord($event, $scope, $day, $student);
    }

    public function test_pending_link_history_does_not_block_a_new_active_link(): void
    {
        [$event, $scope] = $this->eventContext();

        $this->createPendingLink($event, $scope, 'unknown-history')->update(['status' => 'resolved']);
        $this->createPendingLink($event, $scope, 'unknown-history');

        $this->assertSame(2, PendingStudentLink::query()
            ->where('event_id', $event->id)
            ->where('qr_code_value', 'unknown-history')
            ->count());
        $this->assertSame(1, PendingStudentLink::query()
            ->where('event_id', $event->id)
            ->where('qr_code_value', 'unknown-history')
            ->where('status', 'pending')
            ->count());
    }

    public function test_active_pending_links_are_database_enforced(): void
    {
        [$event, $scope] = $this->eventContext();
        $this->createPendingLink($event, $scope, 'unknown-unique');

        $this->expectException(QueryException::class);
        $this->createPendingLink($event, $scope, 'unknown-unique');
    }

    public function test_validation_issues_time_anchor_and_sync_rejects_unknown_anchor(): void
    {
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $token = $this->scannerTokenForEvent($event, $scanner);
        $response = $this->withToken($token)->postJson('/api/v1/scanner/validate', [
            'event_id' => $event->id,
            'device_id' => 'concurrency-device',
        ])->assertOk()->assertJsonStructure(['server_time_utc', 'time_anchor_id']);
        $scan = $this->scanPayload('bad-anchor', $student->qr_code_value, 'time_in', $day);
        $scan['time_anchor_id'] = (string) Str::uuid();
        $scan['elapsed_ms_since_anchor'] = 0;
        $this->withToken($token)->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id, 'scans' => [$scan],
        ])->assertOk()->assertJsonPath('rejected_scans.0.reason', 'invalid_time_anchor');
    }

    public function test_anchored_and_legacy_scans_are_confirmed_by_key_without_confirming_rejections(): void
    {
        Carbon::setTestNow(Carbon::today()->setTime(9, 0));
        Queue::fake();
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $token = $this->scannerTokenForEvent($event, $scanner);
        $activation = $this->withToken($token)->postJson('/api/v1/scanner/validate', [
            'event_id' => $event->id, 'device_id' => 'concurrency-device',
        ])->assertOk();
        $anchored = $this->scanPayload('anchored', $student->qr_code_value, 'time_in', $day);
        Carbon::setTestNow(now()->addMilliseconds(250));
        $anchored['scanned_at'] = Carbon::parse($activation->json('server_time_utc'))->addMilliseconds(250)->toISOString();
        $anchored['time_anchor_id'] = $activation->json('time_anchor_id');
        $anchored['elapsed_ms_since_anchor'] = 250;
        $invalid = $anchored;
        $invalid['dedup_key'] = 'invalid-anchor';
        $invalid['elapsed_ms_since_anchor'] = -1;
        $legacy = $this->scanPayload('legacy', 'UNKNOWN-LEGACY', 'time_in', $day);
        $response = $this->withToken($token)->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id, 'scans' => [$invalid, $anchored, $legacy],
        ])->assertOk()->assertJsonPath('rejected_scans.0.reason', 'invalid_time_anchor');
        $this->assertEqualsCanonicalizing(['anchored', 'legacy'], $response->json('confirmed_keys'));
        $response->assertJsonPath('scan_results.0.status', 'rejected')->assertJsonPath('scan_results.1.status', 'accepted');
        $this->assertDatabaseHas('raw_scans', ['dedup_key' => 'anchored', 'time_anchor_id' => $anchored['time_anchor_id'], 'elapsed_ms_since_anchor' => 250]);
        $this->assertSame('250', RawScan::where('dedup_key', 'anchored')->firstOrFail()->scanned_at->format('v'));
        $this->assertDatabaseHas('raw_scans', ['dedup_key' => 'legacy', 'time_anchor_id' => null]);
        $replay = $this->withToken($token)->postJson('/api/v1/attendance/sync', ['event_id' => $event->id, 'scans' => [$anchored]])->assertOk();
        $this->assertSame(['anchored'], $replay->json('confirmed_keys'));
        $replay->assertJsonPath('scan_results.0.status', 'already_stored');
        Carbon::setTestNow();
    }

    public function test_scan_cannot_use_an_anchor_issued_for_another_session(): void
    {
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $token = $this->scannerTokenForEvent($event, $scanner);
        [$other] = app(ScannerSessionService::class)->createSession(
            event: $event, scannerUser: $scanner, issuedBy: $scanner, revokeExisting: false,
        );
        $anchor = app(ScannerSessionService::class)->issueTimeAnchor($other);
        $scan = $this->scanPayload('other-session-anchor', $student->qr_code_value, 'time_in', $day);
        $scan['scanned_at'] = $anchor['server_time_utc'];
        $scan['time_anchor_id'] = $anchor['time_anchor_id'];
        $scan['elapsed_ms_since_anchor'] = 0;
        $this->withToken($token)->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id, 'scans' => [$scan],
        ])->assertOk()->assertJsonPath('rejected_scans.0.reason', 'invalid_time_anchor');
    }

    public function test_unstorable_qr_values_are_rejected_without_blocking_the_rest_of_the_batch(): void
    {
        Carbon::setTestNow(Carbon::today()->setTime(9, 0));
        Queue::fake();
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $token = $this->scannerTokenForEvent($event, $scanner);
        $longest = str_repeat('ñ', 255);

        $response = $this->withToken($token)->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id,
            'scans' => [
                $this->scanPayload('valid-first', $student->qr_code_value, 'time_in', $day),
                $this->scanPayload('too-long', 'https://example.test/'.str_repeat('a', 300), 'time_in', $day),
                $this->scanPayload('null-byte', "QR\0BINARY", 'time_in', $day),
                $this->scanPayload('longest-allowed', $longest, 'time_in', $day),
            ],
        ])->assertOk()
            ->assertJsonPath('ingested_count', 2)
            ->assertJsonPath('rejected_count', 2);

        $this->assertEqualsCanonicalizing(['valid-first', 'longest-allowed'], $response->json('confirmed_keys'));
        $this->assertSame([
            'valid-first' => 'accepted',
            'too-long' => 'rejected',
            'null-byte' => 'rejected',
            'longest-allowed' => 'accepted',
        ], collect($response->json('scan_results'))->pluck('status', 'dedup_key')->all());
        $this->assertSame(['invalid_qr_value'], collect($response->json('rejected_scans'))->pluck('reason')->unique()->all());
        $this->assertDatabaseHas('raw_scans', ['dedup_key' => 'longest-allowed', 'qr_code_value' => $longest]);
        $this->assertDatabaseCount('raw_scans', 2);
        Carbon::setTestNow();
    }

    public function test_fully_rejected_batch_returns_a_reason_for_each_key(): void
    {
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $token = $this->scannerTokenForEvent($event, $scanner);
        $scans = [];
        foreach (['rejected-one', 'rejected-two'] as $key) {
            $scan = $this->scanPayload($key, $student->qr_code_value, 'time_in', $day);
            $scan['time_anchor_id'] = (string) Str::uuid();
            $scan['elapsed_ms_since_anchor'] = 0;
            $scans[] = $scan;
        }
        $this->withToken($token)->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id, 'scans' => $scans,
        ])->assertOk()->assertJsonCount(0, 'confirmed_keys')
            ->assertJsonPath('scan_results.0.status', 'rejected')
            ->assertJsonPath('scan_results.0.reason', 'invalid_time_anchor')
            ->assertJsonPath('scan_results.1.status', 'rejected')
            ->assertJsonPath('scan_results.1.reason', 'invalid_time_anchor');
        $this->assertSame(0, RawScan::where('event_id', $event->id)->count());
    }

    public function test_unanchored_scan_from_a_new_session_is_rejected(): void
    {
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $token = $this->scannerTokenForEvent($event, $scanner);
        DB::table('scanner_sessions')->where('scanner_user_id', $scanner->id)->update([
            'issued_at' => Carbon::createFromTimestampMs((int) DB::table('scanner_time_cutover')->value('cutover_ms'))->setTimezone(config('app.timezone'))->addMinute(),
        ]);
        $this->withToken($token)->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id,
            'scans' => [$this->scanPayload('new-unanchored', $student->qr_code_value, 'time_in', $day)],
        ])->assertOk()
            ->assertJsonPath('message', 'New captures require trusted time evidence.')
            ->assertJsonPath('rejected_scans.0.reason', 'legacy_capture_after_cutover');
    }

    public function test_completed_event_allows_eligible_sync_during_grace(): void
    {
        $this->travelTo(Carbon::today()->setTime(9, 0));
        Queue::fake();
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $token = $this->scannerTokenForEvent($event, $scanner);
        $activation = $this->withToken($token)->postJson('/api/v1/scanner/validate', [
            'event_id' => $event->id, 'device_id' => 'concurrency-device',
        ])->assertOk();
        $scan = $this->scanPayload('grace-scan', $student->qr_code_value, 'time_in', $day);
        $scan['scanned_at'] = $activation->json('server_time_utc');
        $scan['time_anchor_id'] = $activation->json('time_anchor_id');
        $scan['elapsed_ms_since_anchor'] = 0;
        $event->update(['status' => 'completed']);
        $this->travel(28)->hours();
        $this->withToken($token)->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id, 'scans' => [$scan],
        ])->assertOk()->assertJsonPath('scan_results.0.status', 'accepted');
        $this->travelTo(Carbon::parse($day->date)->setTime(12, 0)->addHours(72)->addSecond());
        $this->withToken($token)->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id, 'scans' => [$scan],
        ])->assertUnauthorized();

    }

    public function test_replayed_sync_only_persists_winners_and_dispatches_once(): void
    {
        Queue::fake();
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $token = $this->scannerTokenForEvent($event, $scanner);
        $payload = [
            'event_id' => $event->id,
            'scans' => [
                $this->scanPayload('winner-known', $student->qr_code_value, 'time_in', $day),
                $this->scanPayload('winner-unknown', 'UNKNOWN-WINNER', 'time_in', $day),
            ],
        ];

        $this->withToken($token)->postJson('/api/v1/attendance/sync', $payload)
            ->assertOk()
            ->assertJsonPath('ingested_count', 2)
            ->assertJsonPath('unresolved_count', 1);

        $this->withToken($token)->postJson('/api/v1/attendance/sync', $payload)
            ->assertOk()
            ->assertJsonPath('message', 'All scans in batch were duplicates, skipped.');

        $this->assertSame(2, RawScan::query()->where('event_id', $event->id)->count());
        $this->assertSame(1, PendingStudentLink::query()->where('event_id', $event->id)->count());
        $this->assertSame(1, DB::table('queue_outbox_entries')->count());
        $this->assertNotNull(DB::table('queue_outbox_entries')->value('dispatched_at'));
        Queue::assertPushed(ResolveAttendanceJob::class, 1);
    }

    public function test_reverse_device_uploads_update_session_attendance_and_replay_is_stable(): void
    {
        config(['queue.default' => 'database']);
        $this->travelTo(Carbon::today()->setTime(12, 0));
        [$event, $scope, $day, $student, $scanner] = $this->attendanceContext();
        $session = EventDaySession::create([
            'event_day_id' => $day->id, 'session_number' => 1, 'name' => 'Morning',
            'start_time' => '08:00:00', 'end_time' => '12:00:00', 'required_for_attendance' => true,
        ]);
        $secondScanner = User::create(['name' => 'Second Scanner', 'email' => 'scanner-'.Str::uuid().'@usm.edu.ph']);
        $this->assignAdminScope($secondScanner, $scope->organization);
        $secondScanner->assignRole('Scanner');
        $firstToken = $this->scannerTokenForEvent($event, $scanner);
        $secondToken = $this->scannerTokenForEvent($event, $secondScanner);
        $this->withToken($firstToken)->postJson('/api/v1/scanner/validate', ['event_id' => $event->id, 'device_id' => 'device-one'])->assertOk();
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson('/api/v1/scanner/validate', ['event_id' => $event->id, 'device_id' => 'device-two'])->assertOk();
        $makeScan = function (string $key, string $type, string $time, string $device) use ($student, $day): array {
            return [...$this->scanPayload($key, $student->qr_code_value, $type, $day),
                'scanned_at' => Carbon::parse($day->date)->setTimeFromTimeString($time)->toDateTimeString(), 'device_id' => $device];
        };
        $first = ['event_id' => $event->id, 'scans' => [
            $makeScan('later-in', 'time_in', '09:00', 'device-one'),
            $makeScan('earlier-out', 'time_out', '11:00', 'device-one'),
        ]];
        $second = ['event_id' => $event->id, 'scans' => [
            $makeScan('earlier-in', 'time_in', '08:00', 'device-two'),
            $makeScan('later-out', 'time_out', '12:00', 'device-two'),
        ]];
        Auth::forgetGuards();
        $this->withToken($firstToken)->postJson('/api/v1/attendance/sync', $first)->assertOk()->assertJsonPath('ingested_count', 2);
        $this->assertSame(1, DB::table('jobs')->where('queue', 'attendance')->count());
        $this->artisan('queue:work', ['--once' => true, '--memory' => 1024, '--queue' => 'attendance'])->assertExitCode(0);
        $record = AttendanceRecord::where('event_id', $event->id)->where('event_day_session_id', $session->id)->sole();
        $this->assertSame('09:00', $record->time_in->format('H:i'));
        $this->assertSame('11:00', $record->time_out->format('H:i'));
        Auth::forgetGuards();
        $this->withToken($secondToken)->postJson('/api/v1/attendance/sync', $second)->assertOk()->assertJsonPath('ingested_count', 2);
        $this->assertSame(1, DB::table('jobs')->where('queue', 'attendance')->count());
        $this->artisan('queue:work', ['--once' => true, '--memory' => 1024, '--queue' => 'attendance'])->assertExitCode(0);
        $record->refresh();
        $this->assertSame('08:00', $record->time_in->format('H:i'));
        $this->assertSame('12:00', $record->time_out->format('H:i'));
        $this->withToken($secondToken)->postJson('/api/v1/attendance/sync', $second)->assertOk()->assertJsonPath('scan_results.0.status', 'already_stored');
        $this->assertSame(0, DB::table('jobs')->where('queue', 'attendance')->count());
        $this->assertSame(4, RawScan::where('event_id', $event->id)->distinct()->count('dedup_key'));
        $this->assertSame(1, AttendanceRecord::where('event_id', $event->id)->count());
        $this->assertSame('08:00', $record->fresh()->time_in->format('H:i'));
        $this->assertSame('12:00', $record->fresh()->time_out->format('H:i'));
    }

    public function test_persistence_service_keeps_mixed_batches_idempotent(): void
    {
        [$event, $scope] = $this->eventContext();
        $candidate = $this->rawScanCandidate($event, $scope, 'mixed-existing', 'UNKNOWN-MIXED');
        $service = app(AttendanceSyncPersistenceService::class);
        $cache = app(EventAnalyticsCache::class);
        $summaryCalls = 0;

        $cache->remember($event, function () use (&$summaryCalls): array {
            $summaryCalls++;

            return ['calls' => $summaryCalls];
        });

        $this->assertCount(1, $service->persist($event, $scope, [$candidate]));

        $summary = $cache->remember($event, function () use (&$summaryCalls): array {
            $summaryCalls++;

            return ['calls' => $summaryCalls];
        });

        $this->assertSame(['calls' => 2], $summary);
        $newCandidate = $this->rawScanCandidate($event, $scope, 'mixed-new', 'UNKNOWN-MIXED-NEW');
        $competingCandidate = [
            ...$candidate,
            'id' => (string) Str::uuid(),
        ];

        $persisted = $service->persist($event, $scope, [$competingCandidate, $newCandidate]);

        $this->assertCount(1, $persisted);
        $this->assertSame('mixed-new', $persisted->first()->dedup_key);
        $this->assertSame(2, RawScan::query()->where('event_id', $event->id)->count());
        $this->assertSame(2, PendingStudentLink::query()->where('event_id', $event->id)->count());
    }

    public function test_resolution_job_is_idempotent_and_preserves_attendance_identity(): void
    {
        [$event, $scope, $day, $student] = $this->attendanceContext();
        RawScan::create($this->rawScanCandidate($event, $scope, 'resolution-in', $student->qr_code_value, $student->id, 'time_in'));
        RawScan::create($this->rawScanCandidate($event, $scope, 'resolution-out', $student->qr_code_value, $student->id, 'time_out'));
        $existing = $this->createAttendanceRecord($event, $scope, $day, $student);
        $cache = app(EventAnalyticsCache::class);
        $summaryCalls = 0;

        $cache->remember($event, function () use (&$summaryCalls): array {
            $summaryCalls++;

            return ['calls' => $summaryCalls];
        });

        $job = new ResolveAttendanceJob($event->id, [$student->id], $scope->id);
        $job->handle($cache);

        $summary = $cache->remember($event, function () use (&$summaryCalls): array {
            $summaryCalls++;

            return ['calls' => $summaryCalls];
        });

        $this->assertSame(['calls' => 2], $summary);
        $job->handle($cache);

        $this->assertSame(1, AttendanceRecord::query()
            ->where('event_id', $event->id)
            ->where('event_participation_scope_id', $scope->id)
            ->where('event_day_id', $day->id)
            ->where('student_id', $student->id)
            ->count());
        $existing->refresh();
        $this->assertNotNull($existing->time_in);
        $this->assertNotNull($existing->time_out);
    }

    public function test_resolution_job_has_scoped_overlap_and_retry_policy(): void
    {
        $job = new ResolveAttendanceJob('event-id', ['student-id'], 'scope-id');
        $middleware = $job->middleware();

        $this->assertSame(0, $job->tries);
        $this->assertSame(3, $job->maxExceptions);
        $this->assertSame(120, $job->timeout);
        $this->assertSame([5, 30, 90], $job->backoff);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0]);
        $this->assertSame('attendance-resolution:event-id:scope-id', $middleware[0]->key);
        $this->assertSame(5, $middleware[0]->releaseAfter);
        $this->assertSame(180, $middleware[0]->expiresAfter);
    }

    public function test_batches_waiting_for_the_same_event_never_use_up_their_attempts(): void
    {
        config(['queue.default' => 'database']);
        [$event, $scope, , $student] = $this->attendanceContext();
        RawScan::create($this->rawScanCandidate($event, $scope, 'waiting-batch', $student->qr_code_value, $student->id));

        $job = new ResolveAttendanceJob($event->id, [$student->id], $scope->id);
        $otherBatch = Cache::lock($job->middleware()[0]->getLockKey($job), 3600);
        $this->assertTrue($otherBatch->get());
        dispatch($job);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--queue' => 'attendance', '--tries' => 3, '--sleep' => 0]);
            $this->travel(10)->seconds();
        }

        $this->assertSame(0, DB::table('failed_jobs')->count(), 'Waiting for another batch must not fail the job.');
        $this->assertSame(1, DB::table('jobs')->count());

        $otherBatch->release();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--queue' => 'attendance', '--tries' => 3, '--sleep' => 0]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, AttendanceRecord::query()->where('event_id', $event->id)->where('student_id', $student->id)->count());
    }

    public function test_resolution_job_still_gives_up_after_three_real_errors(): void
    {
        config(['queue.default' => 'database']);
        ResolveAttendanceJob::dispatch((string) Str::uuid(), [(string) Str::uuid()]);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->assertSame(0, DB::table('failed_jobs')->count());
            $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--queue' => 'attendance', '--tries' => 3, '--sleep' => 0]);
            $this->travel(2)->minutes();
        }

        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_stalled_scans_are_queued_again_only_when_no_attendance_work_remains(): void
    {
        config(['queue.default' => 'database']);
        [$event, $scope, , $student] = $this->attendanceContext();
        RawScan::create($this->rawScanCandidate($event, $scope, 'stalled', $student->qr_code_value, $student->id));
        RawScan::create($this->rawScanCandidate($event, $scope, 'unlinked', 'UNKNOWN-QR'));

        $this->artisan('eaes:requeue-stalled-scans')->assertSuccessful();
        $this->assertSame(0, DB::table('jobs')->count(), 'A recent scan is not stalled.');

        $this->travel(11)->minutes();
        $this->artisan('eaes:requeue-stalled-scans')->assertSuccessful();
        $this->artisan('eaes:requeue-stalled-scans')->assertSuccessful();
        $this->assertSame(1, DB::table('jobs')->count(), 'Queued work must not be duplicated.');

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--queue' => 'attendance', '--sleep' => 0]);
        $this->assertSame(1, AttendanceRecord::query()->where('event_id', $event->id)->where('student_id', $student->id)->count());

        $this->artisan('eaes:requeue-stalled-scans')->assertSuccessful();
        $this->assertSame(0, DB::table('jobs')->count(), 'Processed and unlinked scans are left alone.');
    }

    public function test_migration_preflight_aborts_before_creating_indexes_for_duplicate_attendance(): void
    {
        [$event, $scope, $day, $student] = $this->attendanceContext();
        $migration = require database_path('migrations/2026_08_08_163440_add_scanner_sync_concurrency_constraints.php');
        $migration->down();

        try {
            $this->createAttendanceRecord($event, $scope, $day, $student);
            $this->createAttendanceRecord($event, $scope, $day, $student);

            try {
                $migration->up();
                $this->fail('Expected duplicate attendance preflight to abort the migration.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('type=attendance', $exception->getMessage());
                $this->assertSame(2, AttendanceRecord::query()->where('event_id', $event->id)->count());
            }
        } finally {
            AttendanceRecord::query()->where('event_id', $event->id)->delete();
            $migration->up();
        }
    }

    public function test_migration_preflight_aborts_before_creating_indexes_for_duplicate_pending_links(): void
    {
        [$event, $scope] = $this->eventContext();
        $migration = require database_path('migrations/2026_08_08_163440_add_scanner_sync_concurrency_constraints.php');
        $migration->down();

        try {
            $this->createPendingLink($event, $scope, 'duplicate-pending-link');
            $this->createPendingLink($event, $scope, 'duplicate-pending-link');

            try {
                $migration->up();
                $this->fail('Expected duplicate pending-link preflight to abort the migration.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('type=pending_link', $exception->getMessage());
                $this->assertSame(2, PendingStudentLink::query()->where('event_id', $event->id)->count());
            }
        } finally {
            PendingStudentLink::query()->where('event_id', $event->id)->delete();
            $migration->up();
        }
    }

    /**
     * @return array{Event, EventParticipationScope}
     */
    private function eventContext(): array
    {
        $university = University::create([
            'name' => 'University of Southern Mindanao',
            'domain' => 'usm.edu.ph',
        ]);
        $college = College::create([
            'university_id' => $university->id,
            'name' => 'College of Concurrency',
            'code' => 'CC',
        ]);
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'Concurrency Society',
            'acronym' => 'CS',
            'type' => 'society',
        ]);
        $event = Event::create([
            'organization_id' => $organization->id,
            'title' => 'Concurrency Event',
            'status' => 'approved',
            'start_date' => Carbon::today(),
            'end_date' => Carbon::today(),
        ]);
        $scope = EventParticipationScope::create([
            'event_id' => $event->id,
            'participation_role' => EventParticipationScope::ROLE_ORGANIZER,
            'participant_type' => 'organization',
            'organization_id' => $organization->id,
            'participant_name_snapshot' => $organization->acronym,
            'ppa_required' => false,
            'ppa_status' => EventParticipationScope::PPA_NOT_REQUIRED,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);

        return [$event, $scope];
    }

    /**
     * @return array{Event, EventParticipationScope, EventDay, User, User}
     */
    private function attendanceContext(): array
    {
        [$event, $scope] = $this->eventContext();
        $day = EventDay::create([
            'event_id' => $event->id,
            'day_number' => 1,
            'date' => Carbon::today(),
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
        ]);
        $student = User::create([
            'name' => 'Concurrency Student',
            'email' => 'student-'.Str::uuid().'@usm.edu.ph',
            'organization_id' => $scope->organization_id,
            'college_id' => $scope->organization->college_id,
            'student_id_number' => '2026-'.random_int(1000, 9999),
            'qr_code_value' => 'QR-'.Str::uuid(),
        ]);
        $student->assignRole('Student');
        $scanner = User::create([
            'name' => 'Concurrency Scanner',
            'email' => 'scanner-'.Str::uuid().'@usm.edu.ph',
        ]);
        $this->assignAdminScope($scanner, $scope->organization);
        $scanner->assignRole('Scanner');

        return [$event, $scope, $day, $student, $scanner];
    }

    private function createAttendanceRecord(Event $event, EventParticipationScope $scope, EventDay $day, User $student, array $attributes = []): AttendanceRecord
    {
        return AttendanceRecord::create([
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope->id,
            'event_day_id' => $day->id,
            'student_id' => $student->id,
            'society_status' => 'present_on_time',
            'competition_status' => 'present_on_time',
            'left_early' => false,
            ...$attributes,
        ]);
    }

    private function createPendingLink(Event $event, EventParticipationScope $scope, string $qrCode): PendingStudentLink
    {
        return PendingStudentLink::create([
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope->id,
            'organization_id' => $scope->organization_id,
            'qr_code_value' => $qrCode,
            'status' => 'pending',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rawScanCandidate(Event $event, EventParticipationScope $scope, string $dedupKey, string $qrCode, ?string $studentId = null, string $scanType = 'time_in'): array
    {
        return [
            'id' => (string) Str::uuid(),
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope->id,
            'event_day_id' => null,
            'scanner_session_id' => null,
            'scanner_user_id' => null,
            'captured_by_organization_id' => $scope->organization_id,
            'captured_by_admin_scope' => $scope->participation_role,
            'student_id' => $studentId,
            'qr_code_value' => $qrCode,
            'scan_type' => $scanType,
            'scanned_at' => Carbon::today()->setTime($scanType === 'time_in' ? 8 : 12, 0),
            'server_received_at' => now(),
            'device_id' => 'concurrency-device',
            'manual_entry' => false,
            'dedup_key' => $dedupKey,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function scanPayload(string $dedupKey, string $qrCode, string $scanType, EventDay $day): array
    {
        return [
            'dedup_key' => $dedupKey,
            'scan_type' => $scanType,
            'scanned_at' => Carbon::parse($day->date)->setTime($scanType === 'time_in' ? 8 : 12, 0)->toDateTimeString(),
            'device_id' => 'concurrency-device',
            'manual_entry' => false,
            'qr_code_value' => $qrCode,
        ];
    }

    private function assignAdminScope(User $scanner, Organization $organization): void
    {
        app(AdminAssignmentService::class)->createAssignment(
            user: $scanner,
            roleName: 'Society Admin',
            organization: $organization,
            college: $organization->college,
            academicYear: '2026-2027',
            termStart: '2026-07-01',
            termEnd: '2027-06-30',
            positionTitle: 'Concurrency test scanner',
            approvedBy: $scanner,
            isPrimaryAdmin: ! AdminAssignment::query()
                ->where('organization_id', $organization->id)
                ->where('role_name', 'Society Admin')
                ->where('status', AdminAssignment::STATUS_ACTIVE)
                ->exists(),
        );
    }

    private function scannerTokenForEvent(Event $event, User $scanner): string
    {
        // These fixtures represent queued scans captured before the server cutover.
        DB::table('scanner_time_cutover')->update(['cutover_ms' => now()->endOfDay()->addDay()->getTimestampMs()]);
        [$session, $token] = app(ScannerSessionService::class)->createSession(
            event: $event,
            scannerUser: $scanner,
            issuedBy: $scanner,
            revokeExisting: false,
        );
        $session->update(['issued_at' => Carbon::createFromTimestampMs((int) DB::table('scanner_time_cutover')->value('cutover_ms'))->setTimezone(config('app.timezone'))->subSecond()]);

        return $token;
    }
}
