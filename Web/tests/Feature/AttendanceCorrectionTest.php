<?php

namespace Tests\Feature;

use App\Exports\EventAttendanceExport;
use App\Exports\Sheets\ArraySheet;
use App\Jobs\ResolveAttendanceJob;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventParticipationScope;
use App\Models\Organization;
use App\Models\Program;
use App\Models\RawScan;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Support\EventExportData;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AttendanceCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $society;

    private User $officer;

    private User $student;

    private Event $event;

    private EventParticipationScope $scope;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $year = SchoolYear::factory()->active(User::factory()->create())->create();
        $program = Program::factory()->create();
        $this->society = $this->society($program);
        $this->officer = $this->admin($this->society, $year);
        $this->student = $this->member($program);

        $date = today()->subDay();
        $this->event = Event::factory()->for($this->society)->create(['status' => 'approved', 'school_year_id' => $year->id, 'start_date' => $date, 'end_date' => $date]);
        $this->event->eventDays()->create(['day_number' => 1, 'date' => $date, 'start_time' => '08:00:00', 'end_time' => '17:00:00']);
        $this->scope = EventParticipationScope::firstOrCreate(
            ['event_id' => $this->event->id, 'organization_id' => $this->society->id],
            ['school_year_id' => $year->id, 'participation_role' => EventParticipationScope::ROLE_ORGANIZER, 'ppa_required' => false, 'status' => EventParticipationScope::STATUS_ACTIVE],
        );
    }

    public function test_missed_time_in_restores_the_time_out_and_is_labeled(): void
    {
        $timeOut = $this->phoneScan('time_out', '17:00');

        $this->correct('time_in', '08:20')->assertSessionHasNoErrors();

        $record = AttendanceRecord::sole();
        $this->assertSame(['08:20', '17:00'], [$record->time_in->format('H:i'), $record->time_out->format('H:i')]);
        $this->assertSame(['late_cutoff' => true, 'complete' => true, 'corrected' => true], [
            'late_cutoff' => str_starts_with($record->society_status, 'late'),
            'complete' => $record->completion_status === 'complete',
            'corrected' => $record->is_corrected,
        ]);
        $this->assertNull($timeOut->fresh()->rejection_reason);

        $audit = AuditLog::where('action', 'attendance-correction-added')->sole();
        $this->assertSame([$this->officer->id, 'Battery died'], [$audit->admin_id, $audit->details['reason']]);

        $rows = EventExportData::build($this->event->fresh(), $this->officer)['attendance_rows'];
        $this->assertSame(['Corrected by organizer', 'Yes'], [last($rows[0]), last($rows[1])]);
        $this->get(route('dashboard.events.attendance-corrections', $this->event))->assertOk()->assertSee('Battery died')->assertSee($this->officer->name);
        $this->get(route('dashboard.events.show', $this->event))->assertOk()->assertSee('Correct attendance');
        $this->actingAs($this->student)->get(route('portal'))->assertOk()->assertSee('Corrected by organizer');
    }

    public function test_removing_a_correction_rebuilds_the_record_from_real_scans(): void
    {
        $this->phoneScan('time_in', '08:30');
        $this->correct('time_in', '07:55')->assertSessionHasNoErrors();
        $this->assertSame('present_on_time', AttendanceRecord::sole()->society_status);

        $correction = RawScan::whereNotNull('correction_reason')->sole();
        $this->delete(route('dashboard.events.attendance-corrections.destroy', [$this->event, $correction]))->assertSessionHasNoErrors();

        $record = AttendanceRecord::sole();
        $this->assertSame(['08:30', false], [$record->time_in->format('H:i'), $record->is_corrected]);
        $this->assertSame(1, AuditLog::where('action', 'attendance-correction-removed')->count());

        $phoneScan = RawScan::sole();
        $this->delete(route('dashboard.events.attendance-corrections.destroy', [$this->event, $phoneScan]))->assertNotFound();
    }

    public function test_corrections_that_make_no_sense_are_refused(): void
    {
        $this->correct('time_out', '17:00')->assertSessionHasErrors(['scan_type' => 'Add the missing Time-In first. A Time-Out needs a Time-In before it.']);
        $this->correct('time_in', '03:00')->assertSessionHasErrors('scanned_at');
        $this->correct('time_in', '08:00', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->correct('time_in', '08:00', ['student_id' => $this->officer->id])->assertSessionHasErrors('student_id');
        $this->correct('time_in', '08:00', ['student_id' => User::factory()->create(['user_type' => 'student'])->id])->assertSessionHasErrors('student_id');

        $this->phoneScan('time_in', '08:00');
        $this->correct('time_in', '08:10')->assertSessionHasErrors(['scanned_at' => "{$this->student->name} already has a Time-In at 8:00 AM for this session."]);
        $this->assertSame(0, RawScan::whereNotNull('correction_reason')->count());
    }

    public function test_only_the_event_officers_can_correct_and_only_once_it_has_started(): void
    {
        $url = route('dashboard.events.attendance-corrections', $this->event);
        $outsider = $this->admin($this->society(Program::factory()->create()), SchoolYear::active());
        $this->actingAs($outsider)->get($url)->assertForbidden();
        $this->correct('time_in', '08:00', actor: $outsider)->assertForbidden();
        $this->actingAs($this->student)->get($url)->assertForbidden();

        $this->actingAs($this->officer)->getJson(route('dashboard.events.attendance-corrections.search', ['event' => $this->event, 'scope' => $this->scope->id, 'q' => $this->student->email]))
            ->assertOk()->assertJsonPath('0.id', $this->student->id);

        $this->event->update(['start_date' => today()->addDay(), 'end_date' => today()->addDay()]);
        $this->get($url)->assertForbidden();
    }

    public function test_excel_exports_keep_typed_text_as_text(): void
    {
        $this->student->update(['name' => '=HYPERLINK("http://example.test","Click")']);
        $this->phoneScan('time_in', '08:00');
        $this->correct('time_out', '17:00')->assertSessionHasNoErrors();

        $path = tempnam(sys_get_temp_dir(), 'export');
        file_put_contents($path, Excel::raw(new EventAttendanceExport(EventExportData::build($this->event->fresh(), $this->officer)), ExcelFormat::XLSX));
        $cell = IOFactory::createReader('Xlsx')->load($path)->getSheetByName('Attendance')->getCell('D2');
        unlink($path);

        $this->assertSame([DataType::TYPE_STRING, $this->student->name], [$cell->getDataType(), $cell->getValue()]);
        $this->assertInstanceOf(ArraySheet::class, (new EventAttendanceExport(['summary_rows' => [], 'attendance_rows' => []]))->sheets()[1]);
    }

    private function correct(string $type, string $time, array $overrides = [], ?User $actor = null)
    {
        return $this->actingAs($actor ?? $this->officer)->post(route('dashboard.events.attendance-corrections.store', $this->event), [
            'scope_id' => $this->scope->id,
            'student_id' => $this->student->id,
            'scan_type' => $type,
            'scanned_at' => $this->event->start_date->format('Y-m-d').'T'.$time,
            'reason' => 'Battery died',
            ...$overrides,
        ]);
    }

    private function phoneScan(string $type, string $time): RawScan
    {
        $scan = RawScan::create([
            'event_id' => $this->event->id,
            'event_participation_scope_id' => $this->scope->id,
            'student_id' => $this->student->id,
            'qr_code_value' => 'QR-1',
            'scan_type' => $type,
            'scanned_at' => $this->event->start_date->format('Y-m-d')." {$time}:00",
            'device_id' => 'phone',
            'dedup_key' => "phone-{$type}",
        ]);
        ResolveAttendanceJob::dispatchSync($this->event->id, [$this->student->id], $this->scope->id);

        return $scan;
    }

    private function society(Program $program): Organization
    {
        $society = Organization::factory()->create([
            'type' => 'society', 'status' => 'active',
            'college_id' => $program->department->college_id, 'department_id' => $program->department_id,
        ]);
        $society->programs()->attach($program);

        return $society;
    }

    private function member(Program $program): User
    {
        $student = User::factory()->create([
            'user_type' => 'student', 'organization_id' => $this->society->id, 'program_id' => $program->id,
            'department_id' => $program->department_id, 'college_id' => $program->department->college_id,
            'student_id_number' => '23-00001', 'qr_code_value' => 'QR-1', 'year_level' => '1st_year',
        ])->assignRole('Student');
        $student->organizationMemberships()->create([
            'organization_id' => $this->society->id, 'membership_type' => 'primary_academic', 'source' => 'profile',
            'school_year_id' => SchoolYear::active()->id, 'status' => 'active', 'verified_at' => now(),
        ]);

        return $student;
    }

    private function admin(Organization $organization, SchoolYear $year): User
    {
        $user = User::factory()->create();
        app(AdminAssignmentService::class)->createAssignment(
            user: $user, roleName: 'Society Admin', organization: $organization, college: null, academicYear: $year->label,
            termStart: today()->subMonth()->toDateString(), termEnd: today()->addMonths(3)->toDateString(),
            positionTitle: 'President', approvedBy: $user, isPrimaryAdmin: true,
        );

        return $user->fresh();
    }
}
