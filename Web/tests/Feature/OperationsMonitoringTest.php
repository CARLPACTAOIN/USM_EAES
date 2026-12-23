<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organization;
use App\Models\RawScan;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class OperationsMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $osa;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->osa = $this->grantOsaAuthority(User::factory()->create());
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'eventia-backup-test-'.uniqid();
        config(['queue.default' => 'database', 'cache.default' => 'array', 'services.eaes.backup.path' => $this->folder.'/backups']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_osa_is_told_once_a_day_when_scans_stop_being_processed(): void
    {
        $this->artisan('eaes:queue-health --alert')->assertSuccessful();
        $this->assertSame(0, $this->osa->notifications()->count());

        $scan = RawScan::create([
            'event_id' => Event::factory()->for(Organization::factory())->create()->id,
            'student_id' => User::factory()->create()->id,
            'scan_type' => 'time_in',
            'scanned_at' => now()->subHour(),
            'device_id' => 'phone',
            'dedup_key' => 'stalled',
        ]);
        $scan->forceFill(['created_at' => now()->subHour()])->save();

        $this->artisan('eaes:queue-health')->assertFailed();
        $this->assertSame(0, $this->osa->notifications()->count(), 'A manual check only prints.');

        $this->artisan('eaes:queue-health --alert')->assertFailed();
        $this->artisan('eaes:queue-health --alert')->assertFailed();
        $this->assertStringContainsString('1 scans have waited', $this->osa->notifications()->sole()->data['message']);
        $this->actingAs($this->osa)->get(route('dashboard.notifications'))->assertOk()->assertSee('Eventia needs attention from the server administrator');
    }

    public function test_health_check_and_backup_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events());
        $this->assertTrue($events->contains(fn ($event): bool => str_contains((string) $event->command, 'eaes:queue-health --alert')));

        $backup = $events->first(fn ($event): bool => str_contains((string) $event->command, 'eaes:backup'));
        $this->assertFalse($backup->filtersPass($this->app));
        config(['services.eaes.backup.enabled' => true]);
        $this->assertTrue($backup->filtersPass($this->app));
    }

    public function test_backup_is_readable_and_replaces_only_old_backups_or_alerts_osa(): void
    {
        $storage = storage_path();
        File::ensureDirectoryExists($this->folder.'/app/private/proposal-documents');
        File::put($this->folder.'/app/private/proposal-documents/plan.pdf', 'proposal');
        File::ensureDirectoryExists($this->folder.'/backups');
        File::put($old = $this->folder.'/backups/eventia-20260101-020000.dump', 'old');
        File::put($unrelated = $this->folder.'/backups/notes.txt', 'keep');
        touch($old, now()->subDays(30)->getTimestamp());
        touch($unrelated, now()->subDays(30)->getTimestamp());
        $this->app->useStoragePath($this->folder);

        $onPostgres = config('database.default') === 'pgsql';
        $exitCode = $this->artisan('eaes:backup')->run();
        $this->app->useStoragePath($storage);

        $this->assertFileExists($unrelated);
        if (! $onPostgres) {
            $this->assertSame(1, $exitCode);
            $this->assertFileExists($old);
            $this->assertStringContainsString('automatic backup failed', $this->osa->notifications()->sole()->data['message']);

            return;
        }

        $this->assertSame(0, $exitCode);
        $this->assertFileDoesNotExist($old);
        $this->assertGreaterThan(1000, File::size(File::glob($this->folder.'/backups/eventia-*.dump')[0]));
        $zip = new ZipArchive;
        $zip->open(File::glob($this->folder.'/backups/eventia-*-files.zip')[0]);
        $this->assertSame('proposal', $zip->getFromName('app/private/proposal-documents/plan.pdf'));
        $zip->close();
    }
}
