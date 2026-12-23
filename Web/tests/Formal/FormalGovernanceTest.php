<?php

namespace Tests\Formal;

use App\Models\Event;
use App\Models\Organization;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\OfficerAuthorityProjectionService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Group;

class FormalGovernanceTest extends FormalTestCase
{
    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-38')]
    public function test_ft_38_submitted_and_returned_roster_do_not_grant_officer_authority(): void
    {
        [$organization, $year, $osa] = $this->context();
        $president = $this->student($organization);
        $adviser = User::factory()->create(['user_type' => 'faculty_or_staff'])->assignRole('Faculty');
        app(AdminAssignmentService::class)->appointInstitutional($adviser, 'Organization Adviser', $year, $organization, $osa);
        $roster = OrganizationOfficerRoster::factory()->for($organization)->for($year, 'schoolYear')->submitted($president)->create();
        OrganizationOfficer::factory()->for($roster, 'roster')->for($president, 'user')->president()->create();
        OrganizationOfficer::factory()->for($roster, 'roster')->for($adviser, 'user')->adviser()->create();

        $this->assertFalse($president->adminAssignments()->exists());
        $this->assertFalse($president->hasRole('Society Admin'));
        $this->actingAs($adviser)->post(route('dashboard.officer-rosters.request-changes', [$organization, $roster]), [
            'remarks' => 'Correct the fictional roster attestation.',
            '_roster_workspace' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(OrganizationOfficerRoster::STATUS_CHANGES_REQUESTED, $roster->fresh()->status);
        $this->assertFalse($president->adminAssignments()->exists());
        $this->assertFalse($president->fresh()->hasRole('Society Admin'));
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. D-07 outgoing officer. */
    #[Group('FT-38')]
    public function test_ft_38_outgoing_officer_loses_previous_year_event_access_when_transition_closes(): void
    {
        [$organization, $year, $osa] = $this->context();
        $outgoingYear = $year;
        $president = $this->student($organization);
        $roster = OrganizationOfficerRoster::factory()->for($organization)->for($outgoingYear, 'schoolYear')->verified($osa)->create();
        OrganizationOfficer::factory()->for($roster, 'roster')->for($president, 'user')->president()->create([
            'effective_start' => '2026-07-01',
        ]);
        app(OfficerAuthorityProjectionService::class)->synchronize($roster, $osa);
        $event = Event::factory()->for($organization)->create([
            'school_year_id' => $outgoingYear->id,
            'status' => Event::STATUS_APPROVED,
            'start_date' => today()->subWeek(),
            'end_date' => today()->subWeek(),
        ]);
        $url = route('dashboard.events.show', $event);
        $this->actingAs($president->fresh())->get($url)->assertOk()->assertSee($event->title);

        $this->actingAs($osa)->postJson(route('dashboard.school-years.transition.close', $year), [
            'reason' => 'Formal transition is complete.',
        ])->assertOk();

        $this->actingAs($president->fresh())->get($url)->assertForbidden()->assertDontSee($event->title);
    }

    /** @return array{Organization, SchoolYear, User} */
    private function context(): array
    {
        $this->travelTo(Carbon::parse('2026-11-25 09:00', 'Asia/Manila'));
        $osa = $this->grantOsaAuthority(User::factory()->create());
        $organization = Organization::factory()->create();
        $year = SchoolYear::factory()->active($osa)->create([
            'label' => '2026-2027', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30',
            'transition_started_at' => now()->subDay(),
            'transition_ends_at' => now()->addWeek(),
            'transition_opened_by' => $osa->id,
        ]);

        return [$organization, $year, $osa];
    }
}
