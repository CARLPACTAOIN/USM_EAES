<?php

namespace Tests\Feature;

use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueBuilding;
use App\Services\VenueCatalogService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VenueBuildingServiceTest extends TestCase
{
    use RefreshDatabase;

    private VenueCatalogService $catalog;

    private User $osa;

    private User $custodian;

    private AdminAssignment $assignment;

    private VenueBuilding $building;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->catalog = app(VenueCatalogService::class);
        $this->osa = User::factory()->create()->assignRole('Super Admin (OSA)');
        $this->custodian = User::factory()->create()->assignRole('Venue Custodian');
        $this->assignment = AdminAssignment::create([
            'user_id' => $this->custodian->id, 'role_name' => 'Venue Custodian',
            'academic_year' => '2026-2027', 'status' => AdminAssignment::STATUS_ACTIVE, 'is_primary_admin' => false,
        ]);
        $this->building = $this->catalog->createBuilding($this->osa, [
            'name' => 'Library', 'campus_location' => 'Main', 'managing_office' => 'Office',
        ], [$this->assignment->id]);
    }

    public function test_custody_is_rechecked_for_direct_calls_including_after_expiry_and_moves(): void
    {
        $service = $this->catalog;
        $actor = $this->custodian;
        $own = $this->building;
        $other = VenueBuilding::factory()->create();
        $space = $service->createSpace($own, $actor, ['name' => 'Studio']);
        $foreign = $service->createSpace($other, $this->osa, ['name' => 'Studio']);
        $this->actingAs($actor);
        $this->assertTrue(Venue::inCustodyOf($actor)->sole()->is($space));
        $this->assertTrue(VenueBuilding::inCustodyOf($actor)->sole()->is($own));
        $this->assertTrue($space->load('custodianAssignments')->custodianAssignments->sole()->is($this->assignment));
        $this->deny(fn () => $service->createBuilding($actor, []));
        $this->deny(fn () => $service->updateBuilding($own, $actor, ['name' => 'Changed'], []));
        $this->deny(fn () => $service->retireBuilding($own, $actor));
        $this->deny(fn () => $service->reactivateBuilding($own, $actor));
        $this->deny(fn () => $service->moveSpace($space, $other, $actor));
        $this->deny(fn () => $service->createSpace($other, $actor, ['name' => 'New']));
        $this->deny(fn () => $service->upcomingEvents($foreign));
        $this->deny(fn () => $service->retireSpace($foreign, $actor));
        $this->deny(fn () => $service->reactivateSpace($foreign, $actor));
        $this->deny(fn () => $service->updateSpace($foreign, $actor, ['name' => 'Changed']));
        $service->moveSpace($space, VenueBuilding::factory()->create(), $this->osa);
        $this->deny(fn () => $service->updateSpace($space, $actor, ['name' => 'Changed']));
        $another = $service->createSpace($own, $actor, ['name' => 'Another']);
        $this->assignment->update(['term_end' => today()->subDay()]);
        $this->deny(fn () => $service->createSpace($own, $actor, ['name' => 'New']));
        $this->deny(fn () => $service->updateSpace($another, $actor, ['name' => 'Changed']));
        $this->deny(fn () => $service->retireSpace($another, $actor));
        $this->deny(fn () => $service->reactivateSpace($another, $actor));
        $this->deny(fn () => $service->upcomingEvents($another));
        $this->expectException(ValidationException::class);
        $service->updateBuilding($own, $this->osa, [], [$this->assignment->id]);
    }

    public function test_non_custodian_assignment_is_rejected_without_creating_a_building(): void
    {
        $assignment = AdminAssignment::create([
            'user_id' => $this->osa->id, 'role_name' => 'Super Admin (OSA)',
            'academic_year' => '2026-2027', 'status' => AdminAssignment::STATUS_ACTIVE, 'is_primary_admin' => false,
        ]);
        try {
            $this->catalog->createBuilding($this->osa, [
                'name' => 'East', 'campus_location' => 'Main', 'managing_office' => 'Office',
            ], [$assignment->id]);
            $this->fail('Non-custodian assignment accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('custodian_assignment_ids', $exception->errors());
        }
        $this->assertDatabaseMissing('venue_buildings', ['name' => 'East']);
    }

    public function test_copies_are_owned_by_building_and_changes_are_audited(): void
    {
        $other = VenueBuilding::factory()->create();
        $forged = ['building_id' => $other->id, 'managing_office' => 'Fake', 'campus_location' => 'Fake',
            'college_id' => College::factory()->create()->id, 'is_active' => false];
        $space = $this->catalog->createSpace($this->building, $this->custodian, ['name' => 'Library.'] + $forged);
        $this->assertSame('Library.', $space->label());
        $this->assertTrue($space->is_active);
        $space = $this->catalog->updateSpace($space, $this->custodian, ['name' => 'Room 1', 'inquiry_instructions' => 'Call'] + $forged);
        $this->assertSame('Room 1, Library', $space->label());
        $this->assertNull($space->college_id);
        $this->assertSame('Office', $space->managing_office);
        $this->assertSame('Main', $space->campus_location);
        $this->assertSame('Call', $space->inquiry_instructions);
        $copies = ['campus_location' => 'West', 'college_id' => $forged['college_id'], 'managing_office' => 'Dean'];
        $this->catalog->updateBuilding($this->building, $this->osa, $copies);
        $this->assertSame($copies, $space->fresh()->only(array_keys($copies)));
        $this->catalog->retireSpace($space, $this->custodian);
        $this->assertFalse($space->fresh()->is_active);
        $this->catalog->reactivateSpace($space, $this->custodian);
        $this->assertTrue($space->fresh()->is_active);
        foreach (['venue-created', 'venue-updated', 'venue-retired', 'venue-reactivated'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'target_id' => $space->id, 'admin_id' => $this->custodian->id]);
        }
        foreach (['building-created', 'building-custody-changed', 'building-updated'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'target_id' => $this->building->id, 'admin_id' => $this->osa->id]);
        }
    }

    public function test_normalized_uniqueness_applies_within_building_and_building_campus(): void
    {
        $other = $this->catalog->createBuilding($this->osa, ['name' => 'Library', 'campus_location' => 'West', 'managing_office' => 'Office']);
        $a = $this->catalog->createSpace($this->building, $this->osa, ['name' => 'Room 204']);
        $b = $this->catalog->createSpace($other, $this->osa, ['name' => 'ROOM   204.']);
        foreach ([
            fn () => $this->catalog->moveSpace($b, $this->building, $this->osa),
            fn () => $this->catalog->createSpace($this->building, $this->custodian, ['name' => ' room 204!']),
            fn () => $this->catalog->updateBuilding($other, $this->osa, ['campus_location' => ' Main. ']),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Duplicate accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('name', $exception->errors());
            }
        }
        $this->assertNotSame($a->building_id, $b->fresh()->building_id);
    }

    public function test_rollback_restores_shared_custody_without_losing_same_named_spaces(): void
    {
        $other = $this->catalog->createBuilding($this->osa, ['name' => 'East', 'campus_location' => 'Main', 'managing_office' => 'Office']);
        $this->catalog->createSpace($other, $this->osa, ['name' => 'Room 204']);
        $one = $this->catalog->createSpace($this->building, $this->osa, ['name' => 'Room 204']);
        $two = $this->catalog->createSpace($this->building, $this->osa, ['name' => 'Room 205']);
        $migration = require database_path('migrations/2026_12_23_025824_introduce_venue_buildings.php');
        $migration->down();
        foreach ([$one, $two] as $space) {
            $this->assertDatabaseHas('venue_custodian_assignments', ['venue_id' => $space->id, 'admin_assignment_id' => $this->assignment->id]);
        }
        $migration->up();
        $this->assertSame(3, Venue::has('building')->count());
        $this->assertSame(2, Venue::inCustodyOf($this->custodian)->count());
        $columns = collect(Schema::getColumns('venues'));
        $this->assertFalse($columns->firstWhere('name', 'building_id')['nullable']);
        $foreign = collect(Schema::getForeignKeys('venues'))->firstWhere('foreign_table', 'venue_buildings');
        $this->assertSame('restrict', $foreign['on_delete']);
    }

    private function deny(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Unauthorized operation succeeded.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }
}
