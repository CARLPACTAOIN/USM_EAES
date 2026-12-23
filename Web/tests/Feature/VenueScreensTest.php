<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\CustodianSpaces;
use App\Livewire\Dashboard\VenueAvailability;
use App\Livewire\Dashboard\VenueCatalog;
use App\Models\AdminAssignment;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueBuilding;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VenueScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_custodian_maintains_spaces_only_in_their_own_buildings(): void
    {
        [$custodian, $assignment] = $this->custodian();
        $building = VenueBuilding::factory()->create(['name' => 'CBDEM Building']);
        $building->custodianAssignments()->sync([$assignment->id]);
        $foreign = Venue::factory()->for(VenueBuilding::factory()->create(['name' => 'Foreign Building']), 'building')->create(['name' => 'Foreign Room']);

        $this->actingAs($custodian)->get(route('dashboard.my-spaces'))->assertOk()
            ->assertSee('CBDEM Building')->assertSee('No spaces yet')->assertDontSee('Foreign Building');

        $page = Livewire::actingAs($custodian)->test(CustodianSpaces::class)
            ->call('addSpace', $building->id)->set('spaceName', 'Room 204')->call('saveSpace')
            ->assertHasNoErrors()->assertDispatched('close-modal')->assertSee('Room 204');
        $space = $building->spaces()->sole();
        $this->assertTrue($space->is_active);

        $page->call('addSpace', $building->id)->set('spaceName', 'room  204')->call('saveSpace')->assertHasErrors('spaceName');
        $page->call('editSpace', $space->id)->set('spaceName', 'Room 205')->call('saveSpace')->assertHasNoErrors();
        $this->assertSame('Room 205', $space->fresh()->name);

        foreach ([['addSpace', $foreign->building_id], ['editSpace', $foreign->id], ['confirmRetireSpace', $foreign->id], ['reactivateSpace', $foreign->id]] as [$action, $id]) {
            $this->assertNotReachable(fn () => Livewire::actingAs($custodian)->test(CustodianSpaces::class)->call($action, $id));
        }
        $this->assertTrue($foreign->fresh()->is_active);
    }

    public function test_space_access_ends_with_the_assignment(): void
    {
        [$custodian, $assignment] = $this->custodian();
        $space = Venue::factory()->create();
        $space->building->custodianAssignments()->sync([$assignment->id]);
        $page = Livewire::actingAs($custodian)->test(CustodianSpaces::class)->call('confirmRetireSpace', $space->id);

        $assignment->update(['term_end' => today()->subDay()]);

        $this->assertNotReachable(fn () => $page->call('retireSpace'));
        $this->assertTrue($space->fresh()->is_active);
        $this->actingAs($custodian)->get(route('dashboard.my-spaces'))->assertForbidden();
        Livewire::actingAs($custodian)->test(VenueCatalog::class)->assertForbidden();
    }

    public function test_retiring_a_space_lists_its_upcoming_events_first(): void
    {
        [$custodian, $assignment] = $this->custodian();
        $space = Venue::factory()->create(['name' => 'Main Hall']);
        $space->building->custodianAssignments()->sync([$assignment->id]);
        $event = Event::factory()->create(['organization_id' => Organization::factory(), 'title' => 'Upcoming Assembly', 'status' => Event::STATUS_APPROVED, 'venue_id' => $space->id,
            'location_type' => 'on-campus', 'start_date' => today()->addWeek(), 'end_date' => today()->addWeek()]);

        Livewire::actingAs($custodian)->test(CustodianSpaces::class)
            ->call('confirmRetireSpace', $space->id)->assertSee('Upcoming Assembly')->assertSee('These events are not cancelled')
            ->call('retireSpace')->assertSet('notice', 'Main Hall was retired. Its scheduled events were not cancelled.');

        $this->assertFalse($space->fresh()->is_active);
        $this->assertSame(Event::STATUS_APPROVED, $event->fresh()->status);
    }

    public function test_osa_sees_gaps_searches_by_space_and_moves_spaces(): void
    {
        $osa = User::factory()->create();
        $osa->assignRole('Super Admin (OSA)');
        $from = VenueBuilding::factory()->create(['name' => 'Old Building']);
        $to = VenueBuilding::factory()->create(['name' => 'New Building']);
        $space = Venue::factory()->for($from, 'building')->create(['name' => 'Room 204']);

        $page = Livewire::actingAs($osa)->test(VenueCatalog::class)
            ->assertSee('No custodian')->assertSee('No spaces yet')
            ->set('search', 'Room 204')->assertSee('Old Building')->assertDontSee('New Building')
            ->set('search', '')->call('openBuilding', $from->id)->assertSee('Room 204')
            ->call('startMove', $space->id)
            ->set('targetBuildingId', $from->id)->call('moveSpace')->assertHasErrors('targetBuildingId')
            ->set('targetBuildingId', $to->id)->call('moveSpace')->assertHasNoErrors();
        $this->assertSame($to->id, $space->fresh()->building_id);

        Venue::factory()->for($from, 'building')->create(['name' => 'Room 204']);
        $page->call('startMove', $space->id)->set('targetBuildingId', $from->id)->call('moveSpace')
            ->assertHasErrors('targetBuildingId')->assertSee(Venue::DUPLICATE_NAME_MESSAGE);
    }

    public function test_availability_groups_same_named_spaces_by_building_with_inherited_instructions(): void
    {
        $osa = User::factory()->create();
        $osa->assignRole('Super Admin (OSA)');
        $osa->givePermissionTo('create-proposals');
        foreach (['Alpha Building', 'Beta Building'] as $name) {
            $building = VenueBuilding::factory()->create(['name' => $name, 'inquiry_instructions' => "Ask $name"]);
            Venue::factory()->for($building, 'building')->create(['name' => 'Room 204', 'inquiry_instructions' => null]);
        }

        Livewire::actingAs($osa)->test(VenueAvailability::class)
            ->assertSeeInOrder(['Alpha Building', 'Room 204, Alpha Building', 'Ask Alpha Building', 'Beta Building', 'Room 204, Beta Building', 'Ask Beta Building']);
    }

    private function assertNotReachable(callable $action): void
    {
        // Older Livewire versions throw here; newer ones return the 404 the browser receives.
        try {
            $response = $action();
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }

        $response->assertNotFound();
    }

    /** @return array{User, AdminAssignment} */
    private function custodian(): array
    {
        $user = User::factory()->create();
        $user->assignRole('Venue Custodian');

        return [$user, AdminAssignment::create([
            'user_id' => $user->id,
            'role_name' => 'Venue Custodian',
            'academic_year' => '2026-2027',
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => false,
        ])];
    }
}
