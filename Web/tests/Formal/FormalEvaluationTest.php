<?php

namespace Tests\Formal;

use App\Models\AttendanceRecord;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Organization;
use App\Models\User;
use App\Support\EventEvaluationForm;
use Carbon\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;

class FormalEvaluationTest extends FormalTestCase
{
    /** Frozen at 2026-11-25 13:00 Asia/Manila. */
    #[Group('ST-09')]
    #[Group('FT-44')]
    public function test_ft_44_locked_form_displays_separate_optional_overall_comment(): void
    {
        [$event, $day, $student] = $this->evaluationContext();
        $this->attendance($event, $day, $student);
        $html = $this->actingAs($student)->get(route('portal.evaluation', $event))
            ->assertOk()->assertSee('Formal relevance rating')->getContent();

        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $fields = (new \DOMXPath($document))->query('//form//textarea[@name="open_comment" and not(@required)]');
        $this->assertCount(1, $fields);
    }

    /** Frozen at 2026-11-25 13:00 Asia/Manila. */
    #[Group('FT-26')]
    public function test_ft_26_optional_evaluation_does_not_change_either_attendance_record(): void
    {
        [$event, $day, $submitter] = $this->evaluationContext();
        $nonSubmitter = $this->student($event->organization);
        $submittedAttendance = $this->attendance($event, $day, $submitter);
        $unsubmittedAttendance = $this->attendance($event, $day, $nonSubmitter);
        $beforeSubmitted = $submittedAttendance->fresh()->getRawOriginal();
        $beforeUnsubmitted = $unsubmittedAttendance->fresh()->getRawOriginal();

        $this->actingAs($submitter)->post(route('portal.evaluation.submit'), $this->answers($event))
            ->assertRedirectToRoute('portal')->assertSessionHas('success');
        $this->get(route('portal.evaluation', $event))->assertOk()->assertSee('Evaluation submitted');
        $this->actingAs($nonSubmitter)->get(route('portal.evaluation', $event))
            ->assertOk()->assertSee('Pending evaluation');

        $responses = Evaluation::where('event_id', $event->id);
        $this->assertSame($submitter->id, $responses->sole()->student_id);
        $this->assertSame($beforeSubmitted, $submittedAttendance->fresh()->getRawOriginal());
        $this->assertSame($beforeUnsubmitted, $unsubmittedAttendance->fresh()->getRawOriginal());
    }

    /** Frozen at 2026-11-25 13:00 Asia/Manila. */
    #[Group('FT-27a')]
    public function test_ft_27a_web_and_api_repeats_preserve_the_original_response(): void
    {
        [$event, $day, $student] = $this->evaluationContext();
        $this->attendance($event, $day, $student);
        $this->actingAs($student)->post(route('portal.evaluation.submit'), $this->answers($event))
            ->assertRedirectToRoute('portal')->assertSessionHas('success');
        $responses = Evaluation::where('event_id', $event->id);
        $original = $responses->sole()->getRawOriginal();

        $this->get(route('portal.evaluation', $event))->assertOk()
            ->assertSee('Evaluation submitted')->assertDontSee('Submit Evaluation');
        $changed = [...$this->answers($event), 'open_comment' => 'Changed fictional feedback'];
        $this->post(route('portal.evaluation.submit'), $changed)
            ->assertSessionHas('error', 'You have already submitted an evaluation for this event.');
        $this->assertSame($original, $responses->sole()->getRawOriginal());

        Sanctum::actingAs($student);
        $this->postJson('/api/v1/evaluations', $changed)->assertUnprocessable()->assertJsonPath('code', 'already_submitted');
        $this->assertSame($original, $responses->sole()->getRawOriginal());
    }

    /** Frozen at 2026-11-25 13:00 Asia/Manila. */
    #[Group('FT-27b')]
    public function test_ft_27b_student_without_attendance_is_denied_on_web_and_api(): void
    {
        [$event, , $student] = $this->evaluationContext();
        $this->actingAs($student)->get(route('portal.evaluation', $event))->assertOk()
            ->assertSee('You cannot evaluate this event')->assertDontSee('Submit Evaluation');
        $this->post(route('portal.evaluation.submit'), $this->answers($event))->assertForbidden();
        $this->assertDatabaseMissing('evaluations', ['event_id' => $event->id]);

        Sanctum::actingAs($student);
        $this->postJson('/api/v1/evaluations', $this->answers($event))->assertForbidden()->assertJsonPath('code', 'not_attendee');
        $this->assertDatabaseMissing('evaluations', ['event_id' => $event->id]);
    }

    /** Frozen at 2026-11-25 13:00 for setup and 11:00 for both requests, Asia/Manila. */
    #[Group('FT-27c')]
    public function test_ft_27c_early_evaluation_is_refused_on_web_and_api(): void
    {
        [$event, $day, $student] = $this->evaluationContext();
        $this->attendance($event, $day, $student);
        $this->travelTo(now()->setTime(11, 0));
        $this->assertClosedOnBothSurfaces($event, $student, 'Evaluation opens after the event', 'not_open');
    }

    /** Frozen at 2026-11-25 13:00 for setup and 2026-11-26 12:01 for both requests, Asia/Manila. */
    #[Group('FT-27d')]
    public function test_ft_27d_late_evaluation_is_refused_on_web_and_api_for_unsubmitted_attendee(): void
    {
        [$event, $day, $student] = $this->evaluationContext();
        $this->attendance($event, $day, $student);
        $this->travelTo(now()->addDay()->setTime(12, 1));
        $this->assertClosedOnBothSurfaces($event, $student, 'Window closed', 'closed');
    }

    private function assertClosedOnBothSurfaces(Event $event, User $student, string $message, string $code): void
    {
        $url = route('portal.evaluation', $event);
        $this->actingAs($student)->get($url)->assertOk()->assertSee($message)->assertDontSee('Submit Evaluation');
        $this->from($url)->post(route('portal.evaluation.submit'), $this->answers($event))
            ->assertRedirect($url)->assertSessionHas('error');
        $this->assertDatabaseMissing('evaluations', ['event_id' => $event->id]);

        Sanctum::actingAs($student);
        $this->postJson('/api/v1/evaluations', $this->answers($event))->assertForbidden()->assertJsonPath('code', $code);
        $this->assertDatabaseMissing('evaluations', ['event_id' => $event->id]);
    }

    /** @return array{Event, EventDay, User} */
    private function evaluationContext(): array
    {
        $this->travelTo(Carbon::parse('2026-11-25 13:00', 'Asia/Manila'));
        $organization = Organization::factory()->create();
        $student = $this->student($organization);
        $event = Event::factory()->for($organization)->create([
            'status' => Event::STATUS_APPROVED,
            'start_date' => today(),
            'end_date' => today(),
        ]);
        $day = $event->eventDays()->create([
            'day_number' => 1,
            'date' => today(),
            'start_time' => '08:00',
            'end_time' => '12:00',
        ]);
        EventEvaluationForm::createForEvent($event, null, [
            ['id' => 'relevance', 'label' => 'Formal relevance rating', 'type' => 'likert', 'required' => true],
        ]);

        return [$event, $day, $student];
    }

    private function attendance(Event $event, EventDay $day, User $student): AttendanceRecord
    {
        return AttendanceRecord::create([
            'event_id' => $event->id,
            'event_day_id' => $day->id,
            'student_id' => $student->id,
            'time_in' => today()->setTime(8, 0),
            'time_out' => today()->setTime(12, 0),
            'society_status' => 'present_on_time',
            'competition_status' => 'present_on_time',
            'completion_status' => 'complete',
        ]);
    }

    private function answers(Event $event): array
    {
        return ['event_id' => $event->id, 'section_scores' => ['relevance' => 4], 'open_comment' => 'Fictional feedback'];
    }
}
