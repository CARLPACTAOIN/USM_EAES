<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\PendingQrLinks;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\PendingStudentLink;
use App\Models\Program;
use App\Models\RawScan;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AttendanceSyncPersistenceService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class StudentIdentityTest extends TestCase
{
    use RefreshDatabase;

    private SchoolYear $year;

    private Program $program;

    private Organization $society;

    private User $osa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->osa = $this->grantOsaAuthority(User::factory()->create());
        $this->year = SchoolYear::active() ?? SchoolYear::factory()->active($this->osa)->create();
        $this->program = Program::factory()->create();
        $this->society = Organization::factory()->create([
            'type' => 'society', 'status' => 'active',
            'college_id' => $this->program->department->college_id, 'department_id' => $this->program->department_id,
        ]);
        $this->society->programs()->attach($this->program);
    }

    public function test_student_id_and_qr_lock_after_the_first_save(): void
    {
        $student = $this->student();
        $this->register($student, '23-00001', 'QR-MINE')->assertSessionHasNoErrors();
        $this->assertSame('student-identity-registered', AuditLog::where('target_id', $student->id)->where('action', 'like', 'student-%')->sole()->action);

        $this->register($student, '23-00002', 'QR-FRIEND')->assertSessionHasErrors(['student_id_number', 'qr_code_value']);
        $this->register($student, '23-00001', 'QR-MINE', ['year_level' => '4th_year'])->assertSessionHasNoErrors();

        $student->refresh();
        $this->assertSame(['23-00001', 'QR-MINE', '4th_year'], [$student->student_id_number, $student->qr_code_value, $student->year_level]);
        $this->get(route('portal.profile'))->assertOk()->assertSee('Locked. If it is wrong, ask OSA to correct it.');
    }

    public function test_osa_corrects_or_clears_an_identity_with_a_logged_reason(): void
    {
        $wrongOwner = $this->student();
        $this->register($wrongOwner, '23-00001', 'QR-REAL')->assertSessionHasNoErrors();
        $realOwner = $this->student();
        $this->register($realOwner, '23-00001', 'QR-REAL')->assertSessionHasErrors(['student_id_number', 'qr_code_value']);

        $url = route('dashboard.student-ids.update', $wrongOwner);
        $this->patch($url, ['student_id_number' => '', 'qr_code_value' => '', 'reason' => 'Mine'])->assertForbidden();

        $this->actingAs($this->osa)->get(route('dashboard.student-ids', ['student' => $wrongOwner->id]))
            ->assertOk()->assertSee('QR-REAL')->assertSee('Registered by the student');
        $this->patch($url, ['student_id_number' => '23-00009'])->assertSessionHasErrors('reason');
        $this->patch($url, ['student_id_number' => '23-00009', 'qr_code_value' => '', 'reason' => 'Checked both ID cards.'])
            ->assertSessionHasNoErrors();

        $wrongOwner->refresh();
        $this->assertSame(['23-00009', null], [$wrongOwner->student_id_number, $wrongOwner->qr_code_value]);
        $audit = AuditLog::where('action', 'student-identity-corrected')->sole();
        $this->assertSame([$this->osa->id, 'QR-REAL', 'Checked both ID cards.'], [$audit->admin_id, $audit->details['before']['qr_code_value'], $audit->details['reason']]);

        $this->register($realOwner, '23-00001', 'QR-REAL')->assertSessionHasNoErrors();
        $this->actingAs($this->osa)->patch($url, ['student_id_number' => '23-00001', 'qr_code_value' => '', 'reason' => 'x'])
            ->assertSessionHasErrors(['student_id_number' => "This student ID number is registered to {$realOwner->name} ({$realOwner->email}). Clear it there first."]);
    }

    public function test_registering_links_earlier_scans_of_the_qr_and_the_typed_id(): void
    {
        [$event, $scope] = $this->event();
        $this->scan($event, $scope, 'QR-LATE', 'time_in', 8);
        $this->scan($event, $scope, '23-00005', 'time_out', 17);
        $this->scan($event, $scope, 'QR-STRANGER', 'time_in', 8);

        $student = $this->student();
        $this->register($student, '23-00005', 'QR-LATE')->assertSessionHasNoErrors();

        $record = AttendanceRecord::where('student_id', $student->id)->sole();
        $this->assertNotNull($record->time_in);
        $this->assertNotNull($record->time_out);
        $this->assertSame(['QR-STRANGER'], PendingStudentLink::where('status', 'pending')->pluck('qr_code_value')->all());
        $this->assertTrue(AuditLog::where('action', 'resolve-pending-student-link')->first()->details['automatic']);
    }

    public function test_scans_outside_the_audience_are_not_matched(): void
    {
        [$event, $scope] = $this->event();
        $this->scan($event, $scope, 'QR-OUTSIDER', 'time_in', 8);

        $outsider = $this->student();
        $outsider->update(['qr_code_value' => 'QR-OUTSIDER']);
        Livewire::actingAs($this->osa)->test(PendingQrLinks::class)
            ->call('matchRegistered')
            ->assertSee('No new matches.');

        $this->assertSame('pending', PendingStudentLink::sole()->status);
    }

    public function test_bulk_match_and_bulk_flag(): void
    {
        [$event, $scope] = $this->event();
        $student = $this->student();
        $this->register($student, '23-00007', 'QR-KNOWN')->assertSessionHasNoErrors();
        foreach (['QR-KNOWN', 'VISITOR-1', 'VISITOR-2', 'VISITOR-3'] as $qr) {
            $this->scan($event, $scope, $qr, 'time_in', 8);
        }
        $visitors = PendingStudentLink::whereIn('qr_code_value', ['VISITOR-1', 'VISITOR-2'])->pluck('id')->all();

        Livewire::actingAs($this->osa)->test(PendingQrLinks::class)
            ->call('matchRegistered')->assertSee('Linked 1 QR code to registered students.')
            ->call('flagSelected')->assertHasErrors('selectedLinks')
            ->set('selectedLinks', $visitors)->assertSee('Flag 2 selected')
            ->set('bulkFlagNotes', 'Visitors')
            ->call('flagSelected')->assertSee('Flagged 2 QR codes.');

        $this->assertSame($student->id, PendingStudentLink::where('qr_code_value', 'QR-KNOWN')->sole()->resolved_student_id);
        $this->assertSame(['VISITOR-3'], PendingStudentLink::where('status', 'pending')->pluck('qr_code_value')->all());
        $this->assertSame(2, AuditLog::where('action', 'flag-pending-student-link')->count());
    }

    private function student(): User
    {
        return User::factory()->create(['user_type' => 'student'])->assignRole('Student');
    }

    private function register(User $student, string $id, string $qr, array $overrides = [])
    {
        return $this->actingAs($student)->post(route('portal.profile.update'), [
            'college_id' => $this->program->department->college_id,
            'department_id' => $this->program->department_id,
            'program_id' => $this->program->id,
            'organization_id' => $this->society->id,
            'year_level' => '3rd_year',
            'student_id_number' => $id,
            'qr_code_value' => $qr,
            'privacy_consent' => '1',
            ...$overrides,
        ]);
    }

    /** @return array{0: Event, 1: EventParticipationScope} */
    private function event(): array
    {
        $date = today()->subDay();
        $event = Event::factory()->for($this->society)->create(['status' => 'approved', 'school_year_id' => $this->year->id, 'start_date' => $date, 'end_date' => $date]);
        $event->eventDays()->create(['day_number' => 1, 'date' => $date, 'start_time' => '08:00:00', 'end_time' => '17:00:00']);
        $scope = EventParticipationScope::firstOrCreate(
            ['event_id' => $event->id, 'organization_id' => $this->society->id],
            ['school_year_id' => $this->year->id, 'participation_role' => EventParticipationScope::ROLE_ORGANIZER, 'status' => EventParticipationScope::STATUS_ACTIVE],
        );

        return [$event, $scope];
    }

    private function scan(Event $event, EventParticipationScope $scope, string $value, string $type, int $hour): void
    {
        app(AttendanceSyncPersistenceService::class)->persist($event, $scope, [[
            'id' => (string) Str::uuid(),
            'event_id' => $event->id,
            'event_participation_scope_id' => $scope->id,
            'student_id' => null,
            'qr_code_value' => $value,
            'scan_type' => $type,
            'scanned_at' => $event->start_date->copy()->setTime($hour, 0),
            'server_received_at' => now(),
            'device_id' => 'identity-device',
            'manual_entry' => false,
            'dedup_key' => (string) Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]]);
    }

    public function test_osa_moves_a_staff_member_with_an_s_address_to_a_staff_account(): void
    {
        $staff = $this->student();
        $registered = $this->student();
        $this->register($registered, '23-00001', 'QR-1')->assertSessionHasNoErrors();

        $this->actingAs($this->osa)->get(route('dashboard.student-ids', ['student' => $staff->id]))->assertOk()->assertSee('Change to staff account');
        $this->post(route('dashboard.student-ids.staff', $staff), ['staff_reason' => 'Library staff'])->assertSessionHasNoErrors();
        $this->post(route('dashboard.student-ids.staff', $registered), ['staff_reason' => 'x'])->assertSessionHasErrors('staff_reason');

        $staff->refresh();
        $this->assertSame(['faculty_or_staff_pending', ['Faculty']], [$staff->user_type, $staff->getRoleNames()->all()]);
        $this->assertSame('student', $registered->fresh()->user_type);
        $this->assertSame('Library staff', AuditLog::where('action', 'student-account-moved-to-staff')->sole()->details['reason']);
    }

    public function test_student_agrees_to_the_privacy_notice_once(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('Data Privacy Act of 2012')->assertSee('Office of Student Affairs');
        $this->get(route('login'))->assertOk()->assertSee(route('privacy'));

        $student = $this->student();
        $this->register($student, '23-00001', 'QR-1', ['privacy_consent' => null])
            ->assertSessionHasErrors(['privacy_consent' => 'Read the privacy notice and tick the box to continue.']);
        $this->assertNull($student->fresh()->student_id_number);

        $this->register($student, '23-00001', 'QR-1')->assertSessionHasNoErrors();
        $this->assertNotNull($student->fresh()->privacy_accepted_at);
        $this->register($student->fresh(), '23-00001', 'QR-1', ['privacy_consent' => null])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditLog::where('action', 'privacy-notice-accepted')->count());

        // A student registered before the notice, or before a newer version, is asked in the portal.
        $student->fresh()->forceFill(['privacy_accepted_version' => '2020-01-01'])->save();
        $this->actingAs($student->fresh())->get(route('portal'))->assertOk()->assertSee('Review how Eventia uses your data');
        $this->post(route('portal.privacy.accept'))->assertRedirect(route('portal'));
        $this->get(route('portal'))->assertOk()->assertDontSee('Review how Eventia uses your data');
    }

    public function test_never_linked_scans_are_deleted_only_after_the_configured_period(): void
    {
        [$event, $scope] = $this->event();
        $this->scan($event, $scope, 'QR-NOBODY', 'time_in', 8);
        $event->update(['start_date' => today()->subDays(400), 'end_date' => today()->subDays(400)]);
        [$recent, $recentScope] = $this->event();
        $this->scan($recent, $recentScope, 'QR-RECENT', 'time_in', 8);

        $this->artisan('eaes:prune-unlinked-scans')->assertSuccessful();
        $this->assertSame(2, RawScan::count());

        config(['services.eaes.unlinked_scan_retention_days' => 365]);
        $this->artisan('eaes:prune-unlinked-scans')->assertSuccessful();
        $this->assertSame(['QR-RECENT'], RawScan::pluck('qr_code_value')->all());
        $this->assertSame(['QR-RECENT'], PendingStudentLink::pluck('qr_code_value')->all());
        $this->get(route('privacy'))->assertSee('are deleted 365 days after the event');
    }
}
