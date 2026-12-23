<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\EventAnalyticsParticipantFilters;
use App\Models\AttendanceRecord;
use App\Models\College;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\SchoolYear;
use App\Models\University;
use App\Models\User;
use App\Services\EventAnalyticsCache;
use App\Services\EventAnalyticsService;
use App\Services\OrganizationAnalyticsService;
use App\Services\ParticipationScopeService;
use App\Support\EvaluationPrivacy;
use App\Support\EventEvaluationForm;
use App\Support\EventExportData;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class EvaluationConfidentialityTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private SchoolYear $year;

    private User $admin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(18, 0));
        $this->seed(RolePermissionSeeder::class);
        $college = College::create([
            'university_id' => University::create(['name' => 'USM', 'domain' => 'usm.edu.ph'])->id,
            'name' => 'Computing', 'code' => 'CIT',
        ]);
        $this->year = SchoolYear::factory()->create(['status' => 'active']);
        $this->org = Organization::create([
            'college_id' => $college->id, 'name' => 'Local Society', 'acronym' => 'LS',
            'type' => 'society', 'status' => 'active',
        ]);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id, 'college_id' => $college->id])
            ->assignRole('Society Admin');
        $this->admin->adminAssignments()->create([
            'role_name' => 'Society Admin', 'organization_id' => $this->org->id, 'college_id' => $college->id,
            'school_year_id' => $this->year->id, 'academic_year' => $this->year->label, 'status' => 'active',
        ]);
        $this->event = Event::create([
            'organization_id' => $this->org->id, 'school_year_id' => $this->year->id, 'title' => 'Skills workshop',
            'status' => 'approved', 'event_domain' => 'student_affairs',
            'start_date' => today(), 'end_date' => today(),
        ]);
        $this->event->eventDays()->create([
            'day_number' => 1, 'date' => today(), 'start_time' => '08:00', 'end_time' => '17:00',
        ]);
        EventEvaluationForm::createForEvent($this->event, null, [
            ['id' => 'rating', 'label' => 'Overall rating', 'type' => 'likert'],
            ['id' => 'pace', 'label' => 'Pace', 'type' => 'likert', 'required' => false],
            ['id' => 'improve', 'label' => 'What should improve?', 'type' => 'open_ended'],
        ]);
        $this->event = $this->event->fresh();
        app(ParticipationScopeService::class)->ensureOrganizerScope($this->event);
    }

    private function respond(int $count, string $yearLevel = '1st_year', array $scores = ['rating' => 2]): void
    {
        foreach (range(1, $count) as $ignored) {
            $student = User::factory()->create(['organization_id' => $this->org->id, 'year_level' => $yearLevel])->assignRole('Student');
            OrganizationMembership::create([
                'user_id' => $student->id, 'organization_id' => $this->org->id, 'school_year_id' => $this->year->id,
                'status' => 'active', 'year_level' => $yearLevel,
            ]);
            AttendanceRecord::create([
                'event_id' => $this->event->id, 'event_day_id' => $this->event->eventDays()->value('id'),
                'event_participation_scope_id' => $this->event->organizerParticipationScope->id,
                'student_id' => $student->id, 'time_in' => today()->setTime(8, 0),
                'society_status' => 'present_on_time', 'competition_status' => 'present_on_time', 'completion_status' => 'partial',
            ]);
            $number = Evaluation::count() + 1;
            Evaluation::create([
                'event_id' => $this->event->id, 'student_id' => $student->id, 'section_scores' => $scores,
                'text_answers' => ['improve' => "Answer $number"], 'open_comment' => "Comment $number", 'submitted_at' => now(),
            ]);
        }
    }

    private function page()
    {
        app(EventAnalyticsCache::class)->invalidateEvent($this->event->id);

        return $this->get(route('dashboard.events.analytics', $this->event))->assertOk();
    }

    public function test_results_stay_hidden_while_evaluation_is_open_even_with_enough_responses(): void
    {
        $this->respond(6);
        $this->actingAs($this->admin);
        $this->page()->assertSee('Results appear after evaluation closes')->assertDontSee('Comment 1')->assertDontSee('Answer 1');
        foreach ([route('dashboard.events.analytics.data', $this->event), "/api/v1/events/{$this->event->id}/analytics"] as $url) {
            $this->getJson($url)->assertOk()->assertJsonPath('evaluations.total_submitted', 6)
                ->assertJsonPath('evaluations.average_rating', null)->assertJsonPath('evaluations.category_averages', [])
                ->assertJsonPath('evaluations.rating_distribution', []);
        }
        $rows = json_encode(EventExportData::build($this->event, $this->admin)['evaluation_rows']);
        $this->assertStringContainsString('Results appear after evaluation closes', $rows);
        $this->assertStringNotContainsString('Overall rating', $rows);
    }

    public function test_results_stay_hidden_below_five_responses_and_appear_at_five(): void
    {
        $this->respond(4);
        $this->travel(2)->days();
        $this->actingAs($this->admin);
        $this->page()->assertSee('fewer than 5 students responded')->assertDontSee('Comment 1');
        $this->assertNull(app(EventAnalyticsService::class)->summary($this->event)['evaluations']['average_rating']);
        $this->assertStringContainsString('Hidden', json_encode(EventExportData::build($this->event->fresh(), $this->admin)['evaluation_rows']));

        $this->respond(1);
        $this->page()->assertDontSee('fewer than 5 students responded')->assertSee('Comment 1')->assertSee('Answer 5');
        $this->assertEquals(2, app(EventAnalyticsService::class)->summary($this->event)['evaluations']['average_rating']);
        $this->assertContains(['Overall rating', '2'], EventExportData::build($this->event->fresh(), $this->admin)['evaluation_rows']);
    }

    public function test_a_question_few_people_answered_is_hidden_and_left_out_of_the_overall_average(): void
    {
        $this->respond(5);
        $this->respond(1, scores: ['rating' => 2, 'pace' => 5]);
        $this->travel(2)->days();
        $evaluations = app(EventAnalyticsService::class)->summary($this->event)['evaluations'];
        $pace = collect($evaluations['category_averages'])->firstWhere('key', 'pace');

        $this->assertNull($pace['average']);
        $this->assertSame([null], collect($pace['distribution'])->unique()->values()->all());
        $this->assertEquals(2, $evaluations['average_rating']);
        $this->assertContains(['Pace', 'Hidden (too few responses)'], EventExportData::build($this->event->fresh(), $this->admin)['evaluation_rows']);
        $this->event->update(['status' => 'completed']);
        $this->assertEquals(2, app(OrganizationAnalyticsService::class)->organizationMetrics($this->org)['avg_evaluation_score']);
    }

    public function test_no_one_sees_who_wrote_an_answer_or_who_has_evaluated(): void
    {
        $this->respond(5);
        $this->travel(2)->days();
        $service = app(EventAnalyticsService::class);
        $this->assertEqualsCanonicalizing(['Comment 1', 'Comment 2', 'Comment 3', 'Comment 4', 'Comment 5'], $service->commentsForEvent($this->event)->all());
        $this->assertCount(5, $service->textAnswersForEvent($this->event)->first()['answers']);
        $this->assertArrayNotHasKey('evaluation_submitted', $service->participantRows($this->event)->first());
        $this->assertNotContains('Evaluation submitted', EventExportData::build($this->event->fresh(), $this->admin)['attendance_rows'][0]);

        Livewire::actingAs($this->admin)->test(EventAnalyticsParticipantFilters::class, ['eventId' => $this->event->id])
            ->assertDontSee('Missing evaluation')->assertDontSee('Submitted');
        foreach ([$this->admin, $this->grantOsaAuthority(User::factory()->create())] as $viewer) {
            Auth::forgetGuards();
            $this->actingAs($viewer, 'web');
            $this->page()->assertSee('Comment 1')->assertSee('without names and in random order')->assertDontSee('<th>Student</th></tr></thead>', false);
        }
    }

    public function test_filtered_averages_cannot_isolate_a_small_group(): void
    {
        $this->respond(6);
        $this->respond(2, '4th_year', ['rating' => 5]);
        $this->travel(2)->days();
        $this->event->update(['status' => 'completed']);
        $score = fn (?string $level): float => app(OrganizationAnalyticsService::class)
            ->organizationMetrics($this->org, yearLevel: $level)['avg_evaluation_score'];

        $this->assertEquals(2.75, $score(null));
        $this->assertEquals(0, $score('4th_year'), 'Two responses must stay hidden.');
        $this->assertEquals(0, $score('1st_year'), 'Six of eight would reveal the other two by subtraction.');
        $this->assertTrue(EvaluationPrivacy::canShowSlice(5, 10));
    }

    public function test_students_are_told_their_evaluation_is_confidential(): void
    {
        $this->respond(1);
        Evaluation::query()->delete();
        $this->actingAs(User::find(AttendanceRecord::value('student_id')))
            ->get(route('portal.evaluation', $this->event))->assertOk()->assertSee("Organizers won't see your name.", false);
    }
}
