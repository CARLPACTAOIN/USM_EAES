<?php

namespace Tests\Formal;

use App\Models\Event;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\EventLifecycleService;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Group;

/** Supplementary: Internal events were approved on 2026-12-22, after the 71 formal cases were fixed. */
class FormalInternalEventTest extends FormalTestCase
{
    #[Group('SUP-03')]
    public function test_sup_03_internal_event_skips_approval_and_evaluation_and_is_visible_only_to_its_organizer(): void
    {
        $this->travelTo(today()->setTime(8, 5));
        $year = SchoolYear::factory()->create(['status' => 'active']);
        $organization = Organization::factory()->create(['name' => 'Formal Internal Society', 'type' => 'society', 'status' => 'active']);
        $organizer = $this->organizer($organization, $year);
        $outsider = $this->organizer(Organization::factory()->create(['type' => 'society', 'status' => 'active']), $year);
        $member = $this->student($organization);
        OrganizationMembership::query()->updateOrCreate(
            ['user_id' => $member->id, 'school_year_id' => $year->id],
            ['organization_id' => $organization->id, 'status' => 'active'],
        );

        // The organizer publishes directly: no approval route, permit, or evaluation form is created.
        $this->actingAs($organizer)->post(route('dashboard.internal-events.store'), [
            'title' => 'Formal members assembly', 'location_type' => 'on-campus', 'location_details' => 'Formal Hall',
            'action' => 'publish', 'confirmation' => '1', 'event_late_cutoff_min' => 10, 'left_early_buffer_min' => 5,
            'sessions' => [['date' => today()->toDateString(), 'start_time' => '08:00', 'end_time' => '10:00']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $event = Event::query()->where('title', 'Formal members assembly')->sole();
        $this->assertSame('approved', $event->status);
        foreach (['workflowRuns', 'permitVersions', 'evaluationFormVersions'] as $relation) {
            $this->assertFalse($event->$relation()->exists(), $relation);
        }

        // The organizer can open the event and its attendance report, but there is no evaluation report.
        $this->get(route('dashboard.events.show', $event))->assertOk()->assertSee('Formal members assembly');
        $this->get(route('dashboard.events.exports.attendance.excel', $event))->assertOk();
        $this->get(route('dashboard.events.exports.evaluations.excel', $event))->assertForbidden();

        // OSA sees only the count. OSA and other organizations are refused by direct link.
        $osa = $this->grantOsaAuthority(User::factory()->create());
        Auth::forgetGuards();
        $this->actingAs($osa)->get(route('dashboard.organizations.show', $organization))->assertOk()
            ->assertViewHas('internalCount', 1)->assertDontSee($event->title);
        foreach ([$osa, $outsider] as $user) {
            Auth::forgetGuards();
            $this->actingAs($user);
            foreach (['show', 'analytics', 'exports.attendance.excel'] as $route) {
                $this->get(route('dashboard.events.'.$route, $event))->assertForbidden();
            }
            $this->get(route('dashboard.events'))->assertOk()->assertDontSee($event->title);
        }

        // A member cannot evaluate it, and it completes without opening an evaluation period.
        Auth::forgetGuards();
        $this->actingAs($member)->postJson('/api/v1/evaluations', ['event_id' => $event->id])->assertForbidden();
        app(EventLifecycleService::class)->update($event, today()->setTime(10, 1));
        $this->assertSame('completed', $event->fresh()->status);
        $this->assertFalse($event->fresh()->evaluation_open);
    }

    private function organizer(Organization $organization, SchoolYear $year): User
    {
        $user = User::factory()->create(['organization_id' => $organization->id, 'college_id' => $organization->college_id]);
        $user->adminAssignments()->create([
            'role_name' => 'Society Admin', 'organization_id' => $organization->id, 'college_id' => $organization->college_id,
            'school_year_id' => $year->id, 'academic_year' => $year->label, 'status' => 'active',
        ]);

        return $user->assignRole('Society Admin');
    }
}
