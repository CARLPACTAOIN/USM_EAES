<?php

namespace Tests\Postgres;

use App\Jobs\ResolveAttendanceJob;
use App\Models\AttendanceRecord;
use App\Models\College;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\RawScan;
use App\Models\University;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Throwable;

/**
 * Several phones syncing one event at once, processed by two real Redis workers
 * as deploy/supervisor/eaes-workers.conf runs them (audit finding C-01).
 */
class AttendanceBurstPostgresTest extends TestCase
{
    use DatabaseTruncation;

    private const BATCHES = 10;

    private const SCANS_PER_BATCH = 200;

    private const DEADLINE_SECONDS = 240;

    /** @var array<int, Process> */
    private array $workers = [];

    private string $redisPrefix;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql' || ! env('EAES_RUN_POSTGRES_CONCURRENCY_TESTS')) {
            $this->markTestSkipped('PostgreSQL concurrency tests require phpunit.pgsql.xml.');
        }

        // A unique prefix keeps this run apart from development queues and locks.
        $this->redisPrefix = 'eaes-burst-'.Str::lower(Str::random(12)).':';
        config([
            'database.redis.options.prefix' => $this->redisPrefix,
            'queue.default' => 'redis',
        ]);
        app()->forgetInstance('redis');
        Redis::clearResolvedInstance('redis');

        try {
            Redis::connection()->ping();
        } catch (Throwable) {
            $this->markTestSkipped('The burst test requires a running Redis server.');
        }

        $this->seed(RolePermissionSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->workers as $worker) {
            $worker->stop(5);
        }

        if (isset($this->redisPrefix)) {
            foreach (['default', 'cache'] as $connection) {
                try {
                    // KEYS returns names with the prefix, which DEL adds again.
                    foreach (Redis::connection($connection)->keys('*') as $key) {
                        Redis::connection($connection)->del(Str::after($key, $this->redisPrefix));
                    }
                } catch (Throwable) {
                    // Redis was unavailable, so nothing was written.
                }
            }
        }

        parent::tearDown();
    }

    public function test_simultaneous_batches_for_one_event_are_all_resolved(): void
    {
        [$event, $scope] = $this->eventContext();
        $total = self::BATCHES * self::SCANS_PER_BATCH;

        foreach (array_chunk($this->studentsWithScans($event, $scope, $total), self::SCANS_PER_BATCH) as $studentIds) {
            ResolveAttendanceJob::dispatch($event->id, $studentIds, $scope->id);
        }

        $this->startWorkers(2);

        $deadline = microtime(true) + self::DEADLINE_SECONDS;
        do {
            usleep(500_000);
            $waiting = RawScan::query()->where('event_id', $event->id)->whereNull('processed_at')->count();
            $failed = DB::table('failed_jobs')->count();
        } while ($waiting > 0 && $failed === 0 && microtime(true) < $deadline);

        $recorded = AttendanceRecord::query()->where('event_id', $event->id)->count();

        $this->assertSame(0, $failed, "Batches were given up after {$recorded} of {$total} students were recorded.");
        $this->assertSame(0, $waiting);
        $this->assertSame($total, $recorded);
    }

    private function startWorkers(int $count): void
    {
        $env = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => DB::getDatabaseName(),
            'CACHE_STORE' => 'redis',
            'QUEUE_CONNECTION' => 'redis',
            'REDIS_PREFIX' => $this->redisPrefix,
        ];

        for ($i = 0; $i < $count; $i++) {
            $worker = new Process(
                [PHP_BINARY, 'artisan', 'queue:work', 'redis', '--queue=attendance', '--sleep=1', '--timeout=120', '--tries=3', '--max-time='.self::DEADLINE_SECONDS],
                base_path(),
                $env,
                timeout: null,
            );
            $worker->start();
            $this->workers[] = $worker;
        }
    }

    /**
     * @return array<int, string>
     */
    private function studentsWithScans(Event $event, EventParticipationScope $scope, int $count): array
    {
        $timestamp = now();
        $organization = $scope->organization;
        $students = [];
        $scans = [];

        for ($i = 1; $i <= $count; $i++) {
            $studentId = (string) Str::uuid();
            $students[] = [
                'id' => $studentId,
                'name' => "Burst Student {$i}",
                'email' => "burst-{$i}@usm.edu.ph",
                'user_type' => 'student',
                'organization_id' => $organization->id,
                'college_id' => $organization->college_id,
                'student_id_number' => sprintf('26-%05d', $i),
                'qr_code_value' => "BURST-{$i}",
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
            $scans[] = [
                'id' => (string) Str::uuid(),
                'event_id' => $event->id,
                'event_participation_scope_id' => $scope->id,
                'student_id' => $studentId,
                'qr_code_value' => "BURST-{$i}",
                'scan_type' => 'time_in',
                'scanned_at' => today()->setTime(8, 0),
                'server_received_at' => $timestamp,
                'device_id' => 'burst-device',
                'manual_entry' => false,
                'dedup_key' => "burst-{$i}",
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        foreach (array_chunk($students, 500) as $chunk) {
            User::query()->insert($chunk);
        }
        foreach (array_chunk($scans, 500) as $chunk) {
            RawScan::query()->insert($chunk);
        }

        $roleId = Role::findByName('Student', 'web')->id;
        $roleRows = array_map(fn (array $student): array => [
            'role_id' => $roleId,
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $student['id'],
        ], $students);
        foreach (array_chunk($roleRows, 500) as $chunk) {
            DB::table('model_has_roles')->insert($chunk);
        }

        return array_column($students, 'id');
    }

    /**
     * @return array{Event, EventParticipationScope}
     */
    private function eventContext(): array
    {
        $university = University::create(['name' => 'Burst University', 'domain' => 'burst.usm.edu.ph']);
        $college = College::create(['university_id' => $university->id, 'name' => 'Burst College', 'code' => 'BUC']);
        $organization = Organization::create([
            'college_id' => $college->id,
            'name' => 'Burst Organization',
            'acronym' => 'BUO',
            'type' => 'society',
        ]);
        $event = Event::create([
            'organization_id' => $organization->id,
            'title' => 'Burst Event',
            'status' => 'approved',
            'start_date' => today()->toDateString(),
            'end_date' => today()->toDateString(),
        ]);
        EventDay::create([
            'event_id' => $event->id,
            'day_number' => 1,
            'date' => today(),
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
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
}
