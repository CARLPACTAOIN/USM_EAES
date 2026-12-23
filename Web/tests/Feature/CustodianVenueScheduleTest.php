<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\CustodianVenueSchedule;
use App\Models\AdminAssignment;
use App\Models\College;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Organization;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\Venue;
use App\Services\VenueAvailabilityService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustodianVenueScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_custodian_sees_only_events_in_venues_under_their_custody(): void
    {
        [$custodian, $assignment] = $this->custodian();
        [, $otherAssignment] = $this->custodian();
        $gym = $this->venue('Main Gym', 'Kabacan', $assignment);
        $sameName = $this->venue('Main Gym', 'Kidapawan', $otherAssignment);

        $this->event($gym, 'Approved Assembly', Event::STATUS_APPROVED);
        $this->event($gym, 'Submitted Seminar', Event::STATUS_SUBMITTED);
        $this->event($gym, 'Draft Party', Event::STATUS_DRAFT);
        $this->event($gym, 'Rejected Rally', Event::STATUS_REJECTED);
        $this->event($sameName, 'Other Campus Event', Event::STATUS_APPROVED);

        $this->actingAs($custodian)->get(route('dashboard.venue-schedule'))->assertOk()
            ->assertSeeInOrder(['Approved Assembly', 'Occupied'])
            ->assertSeeInOrder(['Submitted Seminar', 'Tentative'])
            ->assertSee('9:00 AM to 1:00 PM')
            ->assertDontSee('Draft Party')
            ->assertDontSee('Rejected Rally')
            ->assertDontSee('Other Campus Event');
    }

    public function test_range_and_venue_filters_and_foreign_venue_ids(): void
    {
        [$custodian, $assignment] = $this->custodian();
        $gym = $this->venue('Main Gym', 'Kabacan', $assignment);
        $hall = $this->venue('Library Hall', 'Kabacan', $assignment);
        $foreign = $this->venue('Foreign Hall', 'Kabacan');
        $this->event($gym, 'Today Event', Event::STATUS_APPROVED, 0);
        $this->event($hall, 'Later Event', Event::STATUS_APPROVED, 10);
        $this->event($hall, 'Distant Event', Event::STATUS_APPROVED, 60);
        $this->event($gym, 'Past Event', Event::STATUS_COMPLETED, -1);
        $this->event($foreign, 'Foreign Event', Event::STATUS_APPROVED);

        Livewire::actingAs($custodian)->test(CustodianVenueSchedule::class)
            ->assertViewHas('occupiedToday', 1)
            ->assertSee('Today Event')->assertSee('Later Event')
            ->assertDontSee('Distant Event')->assertDontSee('Past Event')
            ->set('range', 'today')->assertSee('Today Event')->assertDontSee('Later Event')
            ->set('range', 'all')->assertSee('Distant Event')
            ->set('venue', $gym->id)->assertSee('Today Event')->assertDontSee('Distant Event')
            ->set('venue', $foreign->id)->assertDontSee('Foreign Event')->assertSee('No events recorded for these dates')
            ->set('venue', 'not-a-uuid')->assertOk();
    }

    public function test_access_requires_an_effective_custodian_assignment(): void
    {
        [$custodian, $assignment] = $this->custodian();
        $chief = User::factory()->create();
        $chief->assignRole('Chief Security');
        $student = User::factory()->create();
        $student->assignRole('Student');

        $this->actingAs($chief)->get(route('dashboard.venue-schedule'))->assertForbidden();
        $this->actingAs($student)->get(route('dashboard.venue-schedule'))->assertForbidden();
        $this->actingAs($custodian)->get(route('dashboard.venue-schedule'))->assertOk()
            ->assertSee('No venues are in your custody');

        $component = Livewire::actingAs($custodian)->test(CustodianVenueSchedule::class);
        $assignment->update(['term_end' => today()->subDay()]);
        $component->set('range', 'all')->assertForbidden();
    }

    public function test_access_ends_when_the_assignment_school_year_closes(): void
    {
        [$custodian, $assignment] = $this->custodian();
        $osa = User::factory()->create();
        $year = SchoolYear::factory()->active($osa)->create();
        $assignment->update(['school_year_id' => $year->id]);
        $gym = $this->venue('Main Gym', 'Kabacan', $assignment);

        $this->assertTrue(Venue::query()->inCustodyOf($custodian)->whereKey($gym)->exists());
        $this->actingAs($custodian)->get(route('dashboard.venue-schedule'))->assertOk();

        SchoolYear::query()->whereKey($year)->update(['status' => SchoolYear::STATUS_CLOSED]);

        $this->assertFalse(Venue::query()->inCustodyOf($custodian)->exists());
        $this->get(route('account.show'))->assertOk()->assertDontSee('Venue schedule');
        $this->get(route('dashboard.venue-schedule'))->assertForbidden();
    }

    public function test_internal_event_details_stay_private(): void
    {
        [$custodian, $assignment] = $this->custodian();
        $gym = $this->venue('Main Gym', 'Kabacan', $assignment);
        $this->event($gym, 'Confidential Staff Meeting', Event::STATUS_APPROVED)
            ->forceFill(['approval_mode' => 'internal'])->save();

        $this->actingAs($custodian)->get(route('dashboard.venue-schedule'))->assertOk()
            ->assertSee('Occupied')
            ->assertSee('Event details are private')
            ->assertDontSee('Confidential Staff Meeting');
    }

    public function test_overlaps_match_the_exact_venue_and_time_and_skip_the_event_itself(): void
    {
        $gym = $this->venue('Main Gym', 'Kabacan');
        $sameName = $this->venue('Main Gym', 'Kidapawan');
        $mine = $this->event($gym, 'My Proposal', Event::STATUS_DRAFT);
        $this->event($gym, 'Approved Assembly', Event::STATUS_APPROVED);
        $this->event($gym, 'Submitted Seminar', Event::STATUS_SUBMITTED);
        $this->event($gym, 'Another Day', Event::STATUS_APPROVED, 6);
        $this->event($sameName, 'Other Campus Event', Event::STATUS_APPROVED);
        $overlaps = fn (string $start, string $end): array => collect(app(VenueAvailabilityService::class)
            ->overlapsFor($this->withHours($mine, $start, $end)))->pluck('event')->sort()->values()->all();

        $this->assertSame(['Approved Assembly (PSITS)', 'Submitted Seminar (PSITS)'], $overlaps('11:00', '13:00'));
        // 12:30 falls in the approved event's cleanup hour only; 13:00 is clear of both.
        $this->assertSame(['Approved Assembly (PSITS)'], $overlaps('12:30', '14:00'));
        $this->assertSame([], $overlaps('13:00', '14:00'));
        // Hours not set yet: compare the whole day.
        $this->assertCount(2, $overlaps('', ''));

        $mine->update(['venue_id' => null]);
        $this->assertNull(app(VenueAvailabilityService::class)->overlapsFor($mine));
    }

    public function test_typed_venue_names_count_only_when_they_identify_one_venue(): void
    {
        $gym = $this->venue('Main Gym', 'Kabacan');
        $mine = $this->withHours($this->event($gym, 'My Proposal', Event::STATUS_DRAFT), '10:00', '12:00');
        $typed = $this->event($gym, 'Typed Venue Event', Event::STATUS_APPROVED);
        $typed->update(['venue_id' => null, 'location_details' => ' main  GYM ']);
        $service = app(VenueAvailabilityService::class);

        $this->assertSame('Typed Venue Event (PSITS)', $service->overlapsFor($mine)[0]['event']);

        $this->venue('Main Gym', 'Kidapawan');
        $this->assertSame([], $service->overlapsFor($mine));
        $typed->update(['location_details' => $gym->displayName()]);
        $this->assertCount(1, $service->overlapsFor($mine));
    }

    public function test_overlaps_near_midnight_keep_the_setup_hour(): void
    {
        $gym = $this->venue('Main Gym', 'Kabacan');
        $late = $this->event($gym, 'Night Concert', Event::STATUS_APPROVED);
        $late->eventDays()->update(['start_time' => '20:00', 'end_time' => '23:30']);
        $mine = $this->withHours($this->event($gym, 'My Proposal', Event::STATUS_DRAFT), '21:00', '22:00');

        $this->assertCount(1, app(VenueAvailabilityService::class)->overlapsFor($mine));
    }

    private function withHours(Event $event, string $start, string $end): Event
    {
        $event->update(['target_demographics' => ['event_days' => [[
            'date' => $event->start_date->toDateString(), 'start_time' => $start, 'end_time' => $end,
        ]]]]);

        return $event->fresh();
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

    private function venue(string $name, string $campus, ?AdminAssignment $assignment = null): Venue
    {
        $venue = Venue::factory()->create(['name' => $name, 'campus_location' => $campus]);
        $venue->custodianAssignments()->sync($assignment ? [$assignment->id] : []);

        return $venue;
    }

    private function event(Venue $venue, string $title, string $status, int $daysFromToday = 5): Event
    {
        $organization = Organization::firstOrCreate(['acronym' => 'PSITS'], [
            'college_id' => College::factory()->create()->id,
            'name' => 'PSITS',
            'type' => 'society',
            'status' => 'active',
        ]);
        $date = today()->addDays($daysFromToday)->toDateString();
        $event = Event::create([
            'organization_id' => $organization->id,
            'title' => $title,
            'proposal_category' => 'activity',
            'status' => $status,
            'lifecycle_phase' => 'scheduled',
            'event_domain' => 'student_affairs',
            'start_date' => $date,
            'end_date' => $date,
            'location_type' => 'on-campus',
            'venue_id' => $venue->id,
            'location_details' => $venue->displayName(),
        ]);
        EventDay::create([
            'event_id' => $event->id, 'day_number' => 1, 'date' => $date,
            'start_time' => '10:00', 'end_time' => '12:00',
        ]);

        return $event;
    }
}
