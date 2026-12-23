<?php

namespace Tests\Feature;

use App\Jobs\ResolveAttendanceJob;
use App\Models\AttendanceRecord;
use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationOfficer;
use App\Models\OrganizationOfficerRoster;
use App\Models\Program;
use App\Models\RawScan;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\EventAnalyticsCache;
use App\Services\OfficerRosters\OfficerRosterOfficerSynchronizer;
use App\Services\OfficerRosterService;
use App\Services\OrganizationAnalyticsService;
use App\Services\ParticipationScopeService;
use App\Services\StudentProfileService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentSecondaryMembershipTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private SchoolYear $year;

    private Organization $society;

    private Organization $lsg;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->year = SchoolYear::factory()->active(User::factory()->create())->create();
        $this->society = $this->createSociety();
        $this->lsg = Organization::factory()->create(['type' => 'lsg', 'college_id' => $this->society->college_id]);
        $this->student = User::factory()->create(['user_type' => 'student'])->assignRole('Student');

        $this->actingAs($this->student)->post(route('portal.profile.update'), $this->profileData($this->society))
            ->assertSessionHasNoErrors();
    }

    public function test_student_can_list_add_remove_and_rejoin_other_organizations(): void
    {
        $usg = Organization::factory()->create(['type' => 'usg', 'college_id' => null]);
        $club = Organization::factory()->create(['type' => 'non_academic_org', 'college_id' => null]);
        $profile = route('portal.profile');

        $this->get($profile)->assertOk()
            ->assertSeeText('You have no other organizations for this School Year.')
            ->assertViewHas('availableOtherOrganizations', fn ($options) => $options->count() === 3
                && $options->contains($this->lsg) && $options->contains($usg) && $options->contains($club));

        $lsgMembership = $this->join($this->lsg);
        $this->assertSame('secondary_org', $lsgMembership->membership_type);
        $this->assertSame('secondary_org', $this->join($usg)->membership_type);
        $this->assertSame('non_academic', $this->join($club)->membership_type);
        $this->assertNotNull($lsgMembership->verified_at);
        $this->assertNull($lsgMembership->verified_by);
        $this->assertSame('profile', $lsgMembership->source);
        $this->assertSame($this->year->id, $lsgMembership->school_year_id);
        $this->assertSame($this->student->college_id, $lsgMembership->college_id);
        $this->assertSame($this->student->department_id, $lsgMembership->department_id);
        $this->assertSame($this->student->program_id, $lsgMembership->program_id);
        $this->assertSame($this->society->id, $this->student->fresh()->organization_id);

        $removeUrl = route('portal.profile.organizations.destroy', $lsgMembership);
        $this->get($profile)->assertOk()->assertSeeText($this->lsg->name)
            ->assertSee($removeUrl)->assertSee('data-confirm-title=', false)
            ->assertViewHas('availableOtherOrganizations', fn ($options) => $options->isEmpty());

        $this->delete($removeUrl)->assertRedirect($profile.'#other-organizations');
        $this->assertSame('inactive', $lsgMembership->fresh()->status);
        $this->get($profile)
            ->assertViewHas('otherMemberships', fn ($memberships) => ! $memberships->contains($lsgMembership))
            ->assertViewHas('availableOtherOrganizations', fn ($options) => $options->contains($this->lsg));
        $this->assertNotSame($lsgMembership->id, $this->join($this->lsg)->id);
    }

    #[DataProvider('ineligibleOrganizations')]
    public function test_unavailable_organizations_are_hidden_and_refused(string $type, bool $otherCollege, string $status): void
    {
        $organization = Organization::factory()->create([
            'type' => $type,
            'college_id' => $otherCollege ? College::factory()->create()->id : $this->student->college_id,
            'status' => $status,
        ]);

        $this->get(route('portal.profile'))
            ->assertViewHas('availableOtherOrganizations', fn ($options) => ! $options->contains($organization));
        $this->post(route('portal.profile.organizations.store'), ['other_organization_id' => $organization->id])
            ->assertSessionHasErrorsIn('otherOrganizations', ['other_organization_id' => 'Choose an organization available to you.']);
        $this->assertDatabaseMissing('organization_memberships', ['organization_id' => $organization->id]);
    }

    public static function ineligibleOrganizations(): array
    {
        return [
            'another society' => ['society', false, 'active'],
            'academic unit' => ['academic_unit', false, 'active'],
            'administrative office' => ['administrative_office', false, 'active'],
            'HR unit' => ['hr_unit', false, 'active'],
            'other college LSG' => ['lsg', true, 'active'],
            'other college club' => ['non_academic_org', true, 'active'],
            'inactive USG' => ['usg', false, 'inactive'],
        ];
    }

    public function test_duplicate_and_primary_additions_are_refused_and_database_guards_uniqueness(): void
    {
        $membership = $this->join($this->lsg);

        foreach ([$this->society, $this->lsg] as $organization) {
            $this->post(route('portal.profile.organizations.store'), ['other_organization_id' => $organization->id])
                ->assertSessionHasErrorsIn('otherOrganizations', ['other_organization_id' => 'You already belong to this organization for this School Year.']);
        }
        $this->assertSame(2, $this->student->activeOrganizationMemberships()->count());

        $this->expectException(UniqueConstraintViolationException::class);
        $membership->replicate()->save();
    }

    public function test_only_owned_active_other_memberships_can_be_removed(): void
    {
        $primary = $this->student->activeOrganizationMemberships()->sole();
        $membership = $this->join($this->lsg);
        $this->delete(route('portal.profile.organizations.destroy', $primary))->assertNotFound();

        $otherStudent = User::factory()->create()->assignRole('Student');
        $this->actingAs($otherStudent)->delete(route('portal.profile.organizations.destroy', $membership))->assertNotFound();
        $this->assertSame('active', $membership->fresh()->status);
    }

    public function test_verified_office_blocks_only_removal_of_the_membership_it_depends_on(): void
    {
        $membership = $this->join($this->lsg);
        $usg = $this->join(Organization::factory()->create(['type' => 'usg']));
        $officer = $this->createVerifiedOffice($this->lsg);

        $this->delete(route('portal.profile.organizations.destroy', $membership))
            ->assertSessionHasErrorsIn('otherOrganizations', ['remove_membership']);
        $this->assertSame('active', $membership->fresh()->status);

        $this->delete(route('portal.profile.organizations.destroy', $usg))->assertSessionHasNoErrors();
        $this->post(route('portal.profile.update'), $this->profileData($this->createSociety($this->society->college)))
            ->assertSessionHasNoErrors();
        $this->assertSame('active', $membership->fresh()->status);

        $officer->update(['status' => OrganizationOfficer::STATUS_REVOKED]);
        $this->delete(route('portal.profile.organizations.destroy', $membership))->assertSessionHasNoErrors();
        $this->assertSame('inactive', $membership->fresh()->status);
    }

    public function test_college_change_deactivates_only_other_memberships_scoped_to_the_former_college(): void
    {
        $lsg = $this->join($this->lsg);
        $collegeClub = $this->join(Organization::factory()->create(['type' => 'non_academic_org', 'college_id' => $this->student->college_id]));
        $universityClub = $this->join(Organization::factory()->create(['type' => 'non_academic_org', 'college_id' => null]));
        $usg = $this->join(Organization::factory()->create(['type' => 'usg', 'college_id' => null]));

        $this->post(route('portal.profile.update'), $this->profileData($this->society))->assertSessionHasNoErrors();
        $this->assertSame(5, $this->student->activeOrganizationMemberships()->count());

        $nextSociety = $this->createSociety();
        $this->post(route('portal.profile.update'), $this->profileData($nextSociety))->assertSessionHasNoErrors();

        $this->assertSame('inactive', $lsg->fresh()->status);
        $this->assertSame('inactive', $collegeClub->fresh()->status);
        $this->assertSame('active', $universityClub->fresh()->status);
        $this->assertSame('active', $usg->fresh()->status);
        $this->assertSame($nextSociety->id, $this->student->fresh()->organization_id);
    }

    public function test_college_change_requires_resolving_an_active_office_in_a_membership_that_would_be_removed(): void
    {
        $membership = $this->join($this->lsg);
        $this->createVerifiedOffice($this->lsg);

        $this->post(route('portal.profile.update'), $this->profileData($this->createSociety()))
            ->assertSessionHasErrors('college_id');
        $this->assertSame('active', $membership->fresh()->status);
        $this->assertSame($this->society->college_id, $this->student->fresh()->college_id);
    }

    public function test_program_covered_non_academic_organization_can_still_become_the_primary(): void
    {
        $organization = Organization::factory()->create(['type' => 'non_academic_org', 'college_id' => null]);
        $organization->programs()->attach($this->student->program_id);
        $membership = $this->join($organization);

        $this->post(route('portal.profile.update'), [
            ...$this->profileData($this->society),
            'organization_id' => $organization->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('inactive', $membership->fresh()->status);
        $this->assertSame('primary_academic', $this->student->activeOrganizationMemberships()->sole()->membership_type);
        $this->assertSame($organization->id, $this->student->fresh()->organization_id);
    }

    public function test_school_year_confirmation_requires_primary_and_creates_no_other_memberships(): void
    {
        $previousMembership = $this->join($this->lsg);
        $this->year->update(['status' => SchoolYear::STATUS_CLOSED]);
        $nextYear = SchoolYear::factory()->active($this->year->activatedBy)->create();

        $this->get(route('portal.profile'))
            ->assertViewHas('otherMemberships', fn ($memberships) => $memberships->isEmpty())
            ->assertViewHas('yearToConfirm', fn ($year) => $year->is($nextYear));
        $this->delete(route('portal.profile.organizations.destroy', $previousMembership))->assertNotFound();
        $this->post(route('portal.profile.organizations.store'), ['other_organization_id' => $this->lsg->id])
            ->assertSessionHasErrorsIn('otherOrganizations', ['other_organization_id']);

        // An existing other membership alone cannot satisfy confirmation.
        $otherMembership = $previousMembership->replicate();
        $otherMembership->school_year_id = $nextYear->id;
        $otherMembership->save();
        $this->assertTrue(app(StudentProfileService::class)->schoolYearAwaitingConfirmation($this->student)->is($nextYear));
        $otherMembership->delete();

        $this->post(route('portal.profile.update'), $this->profileData($this->society))->assertSessionHasNoErrors();
        $current = $this->student->activeOrganizationMemberships()->where('school_year_id', $nextYear->id)->sole();
        $this->assertSame('primary_academic', $current->membership_type);
        $this->assertSame('active', $previousMembership->fresh()->status);
        $this->assertNull(app(StudentProfileService::class)->schoolYearAwaitingConfirmation($this->student));
    }

    public function test_society_student_with_lsg_membership_is_eligible_for_an_lsg_roster(): void
    {
        $rosters = app(OfficerRosterService::class);
        $this->assertFalse($rosters->eligibleMembers($this->lsg)->contains($this->student));
        $this->join($this->lsg);
        $this->assertTrue($rosters->eligibleMembers($this->lsg)->contains($this->student));
        $this->assertTrue($rosters->eligibleMembers($this->society)->contains($this->student));

        $roster = OrganizationOfficerRoster::factory()->for($this->year)->for($this->lsg)->create();
        $synchronizer = app(OfficerRosterOfficerSynchronizer::class);
        $synchronizer->syncOfficers($roster, $this->lsg, [[
            'user_id' => $this->student->id,
            'position_key' => OrganizationOfficer::POSITION_PRESIDENT,
            'position_title' => 'President',
        ]]);
        $synchronizer->validateExistingOfficers($roster, $this->lsg);
        $this->assertSame($this->student->id, $roster->officers()->sole()->user_id);
    }

    public function test_membership_audiences_hydration_and_attendance_follow_the_scanned_scope(): void
    {
        $this->travelTo(today()->setHour(10));
        $scopes = app(ParticipationScopeService::class);
        $event = $this->approvedEvent($this->lsg);
        $hostScope = $scopes->ensureOrganizerScope($event);
        $societyScope = $this->participantScope($event, $hostScope, $this->society, 'society');
        $societyEvent = $this->approvedEvent($this->society);
        $societyHostScope = $scopes->ensureOrganizerScope($societyEvent);
        $lsgMemberScope = $this->participantScope($societyEvent, $societyHostScope, $this->lsg, 'organization');
        $this->assertFalse($scopes->audienceQuery($lsgMemberScope)->whereKey($this->student)->exists());

        $this->join($this->lsg);

        foreach ([$hostScope, $societyScope, $societyHostScope, $lsgMemberScope] as $scope) {
            $this->assertSame([$this->student->id], $scopes->audienceQuery($scope)->pluck('users.id')->all());
        }

        $assignment = EventScannerAssignment::create([
            'event_id' => $societyEvent->id,
            'school_year_id' => $this->year->id,
            'event_participation_scope_id' => $lsgMemberScope->id,
            'scanner_user_id' => $this->student->id,
            'assigned_by_user_id' => $this->year->activated_by,
            'status' => EventScannerAssignment::STATUS_ACTIVE,
        ]);
        $token = $this->student->createToken('membership-scanner', ['scanner-assignments'])->plainTextToken;
        Auth::guard('web')->logout();
        Auth::forgetGuards();
        $activation = $this->withToken($token)->postJson("/api/v1/scanner/assignments/{$assignment->id}/activate", [
            'app_version' => '1.1.0',
            'device_id' => 'membership-scanner',
        ])->assertOk();
        Auth::forgetGuards();
        $this->withToken($activation->json('token'))->getJson("/api/v1/events/{$societyEvent->id}/hydrate?device_id=membership-scanner")
            ->assertOk()
            ->assertJsonPath('event_participation_scope_id', $lsgMemberScope->id)
            ->assertJsonCount(1, 'roster')
            ->assertJsonPath('roster.0.student_id', $this->student->id);

        $day = $event->eventDays()->sole();
        foreach (['time_in' => '08:00:00', 'time_out' => '17:00:00'] as $type => $time) {
            RawScan::create([
                'event_id' => $event->id,
                'event_day_id' => $day->id,
                'event_participation_scope_id' => $societyScope->id,
                'student_id' => $this->student->id,
                'qr_code_value' => $this->student->qr_code_value,
                'scan_type' => $type,
                'scanned_at' => today()->setTimeFromTimeString($time),
                'server_received_at' => now(),
                'device_id' => 'membership-scanner',
                'manual_entry' => false,
                'dedup_key' => 'membership-'.$type,
            ]);
        }

        $resolution = new ResolveAttendanceJob($event->id, [$this->student->id]);
        $resolution->handle(app(EventAnalyticsCache::class));
        $resolution->handle(app(EventAnalyticsCache::class));
        $record = AttendanceRecord::where('event_id', $event->id)->where('student_id', $this->student->id)->sole();
        $this->assertSame($societyScope->id, $record->event_participation_scope_id);
        $this->assertSame('complete', $record->completion_status);
    }

    public function test_organization_analytics_counts_the_student_once_in_each_organization(): void
    {
        $analytics = app(OrganizationAnalyticsService::class);
        $this->assertSame(0, $analytics->organizationMetrics($this->lsg, schoolYear: $this->year->id)['total_members']);
        $membership = $this->join($this->lsg);
        $membership->replicate()->fill(['status' => 'inactive'])->save();

        foreach ([$this->lsg, $this->society] as $organization) {
            $this->assertSame(1, $analytics->organizationMetrics($organization, schoolYear: $this->year->id)['total_members']);
        }
    }

    private function createSociety(?College $college = null): Organization
    {
        $department = Department::factory()->for($college ?? College::factory()->create())->create();
        $program = Program::factory()->for($department)->create();
        $society = Organization::factory()->for($department)->for($department->college)->create();
        $society->programs()->attach($program);

        return $society;
    }

    private function profileData(Organization $society): array
    {
        return [
            'college_id' => $society->college_id,
            'department_id' => $society->department_id,
            'program_id' => $society->programs()->sole()->id,
            'organization_id' => $society->id,
            'year_level' => '3rd_year',
            'student_id_number' => '24-00123',
            'qr_code_value' => 'QR-SECONDARY-MEMBERSHIP',
            'privacy_consent' => '1',
        ];
    }

    private function join(Organization $organization): OrganizationMembership
    {
        $this->post(route('portal.profile.organizations.store'), ['other_organization_id' => $organization->id])
            ->assertRedirect(route('portal.profile').'#other-organizations')
            ->assertSessionHasNoErrors();

        return $this->student->activeOrganizationMemberships()->where('organization_id', $organization->id)->sole();
    }

    private function createVerifiedOffice(Organization $organization): OrganizationOfficer
    {
        $roster = OrganizationOfficerRoster::factory()->for($organization)->for($this->year)
            ->verified($this->year->activatedBy)->create();

        return OrganizationOfficer::factory()->for($roster, 'roster')->for($this->student)->create();
    }

    private function approvedEvent(Organization $organization): Event
    {
        $event = Event::factory()->for($organization)->create([
            'school_year_id' => $this->year->id,
            'status' => Event::STATUS_APPROVED,
            'lifecycle_phase' => 'active',
            'start_date' => today(),
            'end_date' => today(),
        ]);
        $event->eventDays()->create(['date' => today(), 'day_number' => 1, 'start_time' => '08:00', 'end_time' => '17:00']);

        return $event;
    }

    private function participantScope(Event $event, EventParticipationScope $host, Organization $organization, string $type): EventParticipationScope
    {
        return $event->participationScopes()->create([
            'parent_scope_id' => $host->id,
            'school_year_id' => $this->year->id,
            'organization_id' => $organization->id,
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'participant_type' => $type,
            'participant_name_snapshot' => $organization->name,
            'ppa_required' => true,
            'ppa_status' => EventParticipationScope::PPA_APPROVED,
            'approved_at' => now(),
            'capture_mode' => 'self_scanning',
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);
    }
}
