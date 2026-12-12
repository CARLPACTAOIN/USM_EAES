<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\PendingQrLinks;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PendingStudentLink;
use App\Models\RawScan;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
