<?php

namespace Tests\Formal;

use App\Models\AttendanceRecord;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Support\EventEvaluationForm;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

class FormalAnalyticsReportsTest extends FormalTestCase
{
    /**
     * Frozen at 2026-11-25 13:00 Asia/Manila, then 2026-11-26 12:01 once evaluation has closed.
     * Expected results follow the evaluator confidentiality rules approved 2026-12-22.
     */
    #[Group('FT-29')]
    #[Group('ST-10')]
    public function test_ft_29_downloaded_reports_contain_full_scoped_rows_and_aggregate_feedback(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 13:00', 'Asia/Manila'));
        $organization = Organization::factory()->create(['name' => 'Formal Export Society', 'acronym' => 'FES']);
        $event = $this->event($organization, 'Formal Export Workshop');
        $form = EventEvaluationForm::createForEvent($event, null, [
            ['id' => 'rating', 'label' => 'Formal aggregate rating', 'type' => 'likert', 'required' => true],
            ['id' => 'suggestions', 'label' => 'Formal suggestions', 'type' => 'open_ended', 'required' => false],
        ]);
        $students = [
            $this->student($organization, ['name' => 'Aster Doe', 'student_id_number' => '26-99001', 'year_level' => '2nd_year']),
            $this->student($organization, ['name' => 'Cedar Roe', 'student_id_number' => '26-99002', 'year_level' => '3rd_year']),
            $this->student($organization, ['name' => 'Fern Poe', 'student_id_number' => '26-99003']),
            $this->student($organization, ['name' => 'Hazel Moe', 'student_id_number' => '26-99004']),
            $this->student($organization, ['name' => 'Rowan Coe', 'student_id_number' => '26-99005']),
        ];
        $ratings = [3, 5, 3, 5, 4];
        $scope = $event->participationScopes()->create([
            'participation_role' => 'organizer', 'participant_type' => 'organization',
            'organization_id' => $organization->id, 'participant_name_snapshot' => $organization->name,
            'ppa_status' => 'not_required', 'status' => 'active',
        ]);
        $session = $event->eventDays()->sole()->sessions()->create([
            'session_number' => 1, 'name' => 'Formal Session', 'start_time' => '08:00', 'end_time' => '12:00',
        ]);
        foreach ($students as $index => $student) {
            $attendance = $this->record($event, $student, 8, 'present_on_time', 'complete');
            $attendance->update(['event_participation_scope_id' => $scope->id, 'event_day_session_id' => $session->id]);
            Evaluation::create([
                'event_id' => $event->id,
                'student_id' => $student->id,
                'evaluation_form_version_id' => $form->id,
                'section_scores' => ['rating' => $ratings[$index]],
                'text_answers' => ['suggestions' => 'Private written response marker'],
                'open_comment' => 'Private overall comment marker',
                'submitted_at' => now(),
            ]);
        }
        $foreignOrg = Organization::factory()->create();
        $foreign = $this->student($foreignOrg, ['name' => 'Foreign Export Student']);
        $this->record($this->event($foreignOrg, 'Foreign Export Event'), $foreign, 8, 'present_on_time', 'complete');

        $admin = $this->grantOsaAuthority(User::factory()->create());
        $attendanceUrl = route('dashboard.events.exports.attendance.excel', $event);
        $dashboard = $this->actingAs($admin)->get(route('dashboard.events.analytics', [
            'event' => $event, 'tab' => 'attendance', 'q' => 'Aster',
        ]))->assertOk();
        $html = $dashboard->getContent();
        $this->assertTrue(str_contains($html, 'wire:key="participant-drilldown-'.$students[0]->id.'"'));
        $this->assertFalse(str_contains($html, 'wire:key="participant-drilldown-'.$students[1]->id.'"'));
        $this->assertTrue(str_contains($html, 'href="'.$attendanceUrl.'"'));

        $attendance = $this->workbookRows($this->get($attendanceUrl))['Attendance'];
        $this->assertSame('Student name', $attendance[0][3]);
        $this->assertNotContains('Evaluation submitted', $attendance[0]);
        $this->assertSame(array_map(fn (User $student, string $yearLevel): array => [
            'Day 1', 'Formal Session', $organization->name, $student->name, $student->student_id_number, $student->program_code, $yearLevel, 'FES',
            'Nov 25, 2026 08:00 AM', 'Nov 25, 2026 12:00 PM', 'Present On Time', '15', 'No', 'Complete', 'No',
        ], $students, ['2nd Year', '3rd Year', '3rd Year', '3rd Year', '3rd Year']), array_slice($attendance, 1));
        $attendancePdf = $this->pdfText($this->get(route('dashboard.events.exports.attendance.pdf', $event)));
        foreach ([$event->title, $students[0]->name, $students[1]->name, '26-99001', '26-99002'] as $text) {
            $this->assertStringContainsString($text, $attendancePdf);
        }
        $this->assertStringNotContainsString($foreign->name, $attendancePdf);

        $openWorkbook = $this->workbookRows($this->get(route('dashboard.events.exports.evaluations.excel', $event)));
        $this->assertSame([
            ['Question', 'Result'],
            ['Results appear after evaluation closes on Nov 26, 2026 12:00 PM.', 'Hidden'],
        ], $openWorkbook['Evaluations']);

        $this->travelTo(Carbon::parse('2026-11-26 12:01', 'Asia/Manila'));
        $evaluationWorkbook = $this->workbookRows($this->get(route('dashboard.events.exports.evaluations.excel', $event)));
        $this->assertSame([
            ['Question', 'Result'],
            ['Formal aggregate rating', '4'],
            ['Formal suggestions', '5 written answers'],
        ], $evaluationWorkbook['Evaluations']);
        $evaluationPdf = $this->pdfText($this->get(route('dashboard.events.exports.evaluations.pdf', $event)));
        $this->assertMatchesRegularExpression(
            '/^\h*4\h+5 written answers\h*\R+\h*Formal aggregate rating\h+Formal suggestions/m',
            $evaluationPdf,
        );
        foreach (['Private written response marker', 'Private overall comment marker', ...array_map(fn (User $student): string => $student->name, $students)] as $private) {
            $this->assertStringNotContainsString($private, $evaluationPdf);
            $this->assertStringNotContainsString($private, json_encode($evaluationWorkbook, JSON_THROW_ON_ERROR));
        }

        foreach (['attendance.excel', 'attendance.pdf', 'evaluations.excel', 'evaluations.pdf'] as $report) {
            $this->actingAs($foreign)->get(route("dashboard.events.exports.{$report}", $event))->assertForbidden();
        }
    }

    /** Frozen at 2026-11-25 13:00 Asia/Manila. */
    #[Group('FT-41')]
    public function test_ft_41_portal_attendance_matches_two_official_records_independently_of_evaluation(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 13:00', 'Asia/Manila'));
        $organization = Organization::factory()->create();
        $student = $this->student($organization);
        $anotherStudent = $this->student($organization);
        $evaluated = $this->event($organization, 'Formal Evaluated Workshop');
        $unevaluated = $this->event($organization, 'Formal Unevaluated Workshop');
        $foreign = $this->event($organization, 'Formal Other Student Workshop');
        $complete = $this->record($evaluated, $student, 8, 'present_on_time', 'complete');
        $partial = $this->record($unevaluated, $student, 10, 'late_cutoff', 'partial');
        $this->record($foreign, $anotherStudent, 8, 'present_on_time', 'complete');
        Evaluation::create(['event_id' => $evaluated->id, 'student_id' => $student->id, 'section_scores' => ['attainment_of_objectives' => 4], 'submitted_at' => now()]);

        $html = $this->actingAs($student)->get(route('portal'))->assertOk()->assertDontSee($foreign->title)->getContent();
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $items = (new \DOMXPath($document))->query('//section[@aria-labelledby="recent-attendance"]//ul/li');
        $rows = collect(iterator_to_array($items))->map(fn ($item) => preg_replace('/\s+/', ' ', trim($item->textContent)))->all();
        $this->assertEqualsCanonicalizing([
            $evaluated->title.' '.$complete->fresh()->time_in->format('M d, g:i A').' Complete On time',
            $unevaluated->title.' '.$partial->fresh()->time_in->format('M d, g:i A').' Partial Late',
        ], $rows);
    }

    private function event(Organization $organization, string $title): Event
    {
        $event = Event::factory()->for($organization)->create([
            'title' => $title,
            'status' => Event::STATUS_APPROVED,
            'start_date' => today(),
            'end_date' => today(),
            'event_late_cutoff_min' => 15,
        ]);
        $event->eventDays()->create([
            'day_number' => 1, 'date' => today(), 'start_time' => '08:00', 'end_time' => '12:00',
        ]);

        return $event;
    }

    private function record(Event $event, User $student, int $hour, string $punctuality, string $completion): AttendanceRecord
    {
        return AttendanceRecord::create([
            'event_id' => $event->id,
            'event_day_id' => $event->eventDays()->sole()->id,
            'student_id' => $student->id,
            'time_in' => today()->setTime($hour, 0),
            'time_out' => $completion === 'complete' ? today()->setTime(12, 0) : null,
            'society_status' => $punctuality,
            'competition_status' => $punctuality,
            'completion_status' => $completion,
        ]);
    }

    private function workbookRows(TestResponse $response): array
    {
        $response->assertOk()->assertDownload();
        $file = $response->baseResponse->getFile()->getPathname();
        try {
            $book = IOFactory::createReader('Xlsx')->load($file);
            $sheets = [];
            foreach ($book->getWorksheetIterator() as $sheet) {
                $sheets[$sheet->getTitle()] = array_map(fn (array $row) => array_map('strval', $row), $sheet->toArray());
            }

            return $sheets;
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
            unlink($file);
        }
    }

    private function pdfText(TestResponse $response): string
    {
        $response->assertOk()->assertDownload();
        $bytes = $response->getContent();
        $this->assertTrue(str_starts_with($bytes, '%PDF-'));
        $file = tempnam(sys_get_temp_dir(), 'eventia-formal-pdf-');
        try {
            file_put_contents($file, $bytes);

            return (new Process(['pdftotext', '-layout', $file, '-']))->mustRun()->getOutput();
        } finally {
            unlink($file);
        }
    }
}
