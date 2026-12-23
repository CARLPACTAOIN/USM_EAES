<?php

namespace Tests\Formal;

use App\Mail\EventiaNotificationMail;
use App\Models\EmailDelivery;
use App\Models\Event;
use App\Models\Organization;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use App\Models\Venue;
use App\Services\AdminAssignmentService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\ParticipantWorkflowTestCase;

class FormalProposalWorkflowTest extends ParticipantWorkflowTestCase
{
    protected function beforeRefreshingDatabase(): void
    {
        self::assertSame('pgsql', DB::connection()->getDriverName());
        self::assertSame('eaes_formal_phpunit', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-25 09:00', 'Asia/Manila'));
        $this->year->update(['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-31')]
    public function test_ft_31_managed_venue_permit_is_locked_until_custodian_and_final_approval(): void
    {
        [$event, $organizer, $custodian] = $this->draft('on-campus');
        $this->submit($event, $organizer);
        $task = $this->openCustodian($event);
        $this->assertSame($custodian->id, $task->assigned_user_id);
        $this->assertPermitUnavailable($event, $organizer);

        $this->decide($task);
        $this->assertPermitUnavailable($event, $organizer);
        $this->approveAvailable($event);
        $this->assertSame(1, $event->currentPermitVersion()->sole()->version_number);
        $this->actingAs($organizer)->get(route('dashboard.events.permit-certificate', $event))->assertOk()->assertDownload();
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-32')]
    public function test_ft_32_off_campus_evidence_is_required_and_valid_evidence_leads_to_permit(): void
    {
        [$event, $organizer] = $this->draft('off-campus');
        $this->actingAs($organizer)->post(route('dashboard.events.submit', $event))
            ->assertSessionHas('error', fn (string $message) => str_contains(strtolower($message), 'confirmation'));
        $this->assertSame(Event::STATUS_DRAFT, $event->fresh()->status);
        $this->assertNull($event->fresh()->workflowRun);

        $this->patch(route('dashboard.proposal-drafts.save', $event), [
            'venue_confirmation_office' => 'Formal Community Center Office',
            'venue_confirmation_date' => today()->toDateString(),
            'venue_confirmation_document' => UploadedFile::fake()->create('formal-confirmation.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->submit($event, $organizer);

        $task = $event->fresh()->workflowRun->tasks()->where('step_key', 'venue_custodian_approval')->sole();
        $this->assertSame(ProposalWorkflowTask::STATUS_NOT_REQUIRED, $task->status);
        $this->assertSame(ProposalWorkflowTask::DECISION_NOT_REQUIRED, $task->approvalTrails()->sole()->decision);
        $this->approveAvailable($event);
        $permit = $event->currentPermitVersion()->sole();
        $this->assertSame('Formal Community Center Office', $permit->evidence_snapshot['venue_confirmation_office']);
        $this->assertSame('formal-confirmation.pdf', $permit->evidence_snapshot['venue_confirmation_document_original_name']);
        Storage::assertExists($permit->evidence_snapshot['venue_confirmation_document_path']);
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-33')]
    public function test_ft_33_online_proposal_reaches_permit_without_physical_venue_evidence(): void
    {
        [$event, $organizer] = $this->draft();
        $this->submit($event, $organizer);
        $this->approveAvailable($event);

        $permit = $event->currentPermitVersion()->sole();
        $this->assertSame(1, $permit->version_number);
        $this->assertNull($permit->evidence_snapshot['venue_confirmation_document_path']);
        $this->assertNull($permit->evidence_snapshot['venue_confirmation_office']);
        $this->actingAs($organizer)->get(route('dashboard.events.permit-certificate', $event))->assertOk()->assertDownload();
    }

    /** Frozen at 2026-11-25 09:00 for return and 09:01 for correction, Asia/Manila. */
    #[Group('FT-11')]
    #[Group('FT-39a')]
    public function test_ft_39a_custodian_revision_blocks_unchanged_packet_and_retains_remarks_on_reopen(): void
    {
        [$event, $organizer] = $this->draft('on-campus');
        $this->submit($event, $organizer);
        $task = $this->openCustodian($event);
        $remarks = 'Update the formal venue entrance and room details.';
        $this->decide($task, [
            'decision' => 'revision_requested',
            'remarks' => $remarks,
            'revision_target' => 'packet_section:venue',
        ]);
        $trail = $task->approvalTrails()->where('decision', 'revision_requested')->sole();
        $this->actingAs($organizer)->post(route('dashboard.events.submit', $event))->assertSessionHas('error');
        $this->assertSame(ProposalWorkflowTask::STATUS_REVISION_REQUESTED, $task->fresh()->status);

        $this->travelTo(now()->addMinute());
        $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'location_details' => 'Formal campus venue, entrance B, room 12',
        ])->assertOk();
        $this->submit($event, $organizer);
        $this->assertSame($task->workflow_run_id, $event->fresh()->workflowRun->id);
        $this->approveAvailable($event, $task->id);
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $task->fresh()->status);
        $this->assertSame($remarks, $trail->fresh()->remarks);
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-39b')]
    public function test_ft_39b_managed_venue_custodian_rejection_blocks_permit(): void
    {
        [$event, $organizer] = $this->draft('on-campus');
        $this->submit($event, $organizer);
        $task = $this->openCustodian($event);
        $remarks = 'Fictional venue is reserved for another activity.';
        $this->decide($task, ['decision' => 'rejected', 'remarks' => $remarks]);
        $this->assertSame(Event::STATUS_REJECTED, $event->fresh()->status);
        $this->assertSame($remarks, $task->approvalTrails()->where('decision', 'rejected')->sole()->remarks);
        $this->assertPermitUnavailable($event, $organizer);
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. Formal instrument D-02. */
    #[Group('FT-44')]
    public function test_ft_44_save_refuses_evaluation_with_no_likert_question(): void
    {
        [$event, $organizer] = $this->draft();
        $this->actingAs($organizer)->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'evaluation_questions' => [['label' => 'What did you learn?', 'type' => 'open_ended', 'required' => false]],
        ])->assertUnprocessable()->assertJsonPath('errors.evaluation_questions.0', 'Add at least one Likert scale question.');
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. Formal instrument D-02. */
    #[Group('FT-44')]
    public function test_ft_44_submit_refuses_open_ended_only_form(): void
    {
        [$event, $organizer] = $this->draft();
        // Saving this form is now refused (DEF-02). Store it directly to verify that
        // submission independently refuses an open-ended-only form (defense in depth).
        $event->forceFill(['target_demographics' => [
            ...($event->target_demographics ?? []),
            'evaluation_questions' => [['label' => 'What did you learn?', 'type' => 'open_ended', 'required' => false]],
        ]])->save();
        $this->actingAs($organizer)->post(route('dashboard.events.submit', $event))
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'evaluation questions'));
        $this->assertNull($event->fresh()->workflowRun);
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-44')]
    public function test_ft_44_submitted_form_refuses_ordinary_draft_edit(): void
    {
        [$event, $organizer] = $this->draft();
        $this->submit($event, $organizer);
        $lockedForm = $event->fresh()->evaluationFormVersion;
        $this->assertNotNull($lockedForm);
        $before = $lockedForm->fresh()->getRawOriginal();
        $response = $this->patchJson(route('dashboard.proposal-drafts.save', $event), [
            'evaluation_questions' => [['label' => 'Changed after submission', 'type' => 'likert', 'required' => true]],
        ]);
        $this->assertSame($before, $event->fresh()->evaluationFormVersion->getRawOriginal());
        $response->assertClientError();
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-30')]
    public function test_ft_30_generated_workflow_notification_opens_its_assigned_task(): void
    {
        [$event, $organizer] = $this->draft();
        $this->submit($event, $organizer);
        $task = $event->fresh()->workflowRun->tasks()->where('status', 'available')->sole();
        $recipient = $task->assignedUser;
        $url = route('dashboard.workflow-tasks.show', $task);
        $notification = $recipient->notifications()->get()->first(fn ($row) => $row->data['link'] === $url);
        $this->assertNotNull($notification);
        $this->actingAs($recipient)->get(route('dashboard.notifications'))->assertOk()->assertSee($url);
        $this->get($notification->data['link'])->assertOk()->assertSee($event->title);
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-37')]
    public function test_ft_37_workflow_email_renders_event_and_action_link_for_only_authorized_recipient(): void
    {
        config([
            'services.eaes.email_enabled' => true,
            'services.eaes.email_redirect_to' => null,
            'services.eaes.email_daily_cap' => 450,
            'services.eaes.email_workflow_reserve' => 150,
        ]);
        Mail::fake();
        [$event, $organizer] = $this->draft();
        $this->submit($event, $organizer);
        $task = $event->fresh()->workflowRun->tasks()->where('status', 'available')->sole();
        $recipient = $task->assignedUser;
        $url = route('dashboard.workflow-tasks.show', $task);

        $messages = Mail::sent(EventiaNotificationMail::class, fn (EventiaNotificationMail $mail) => $mail->hasTo($recipient->email));
        $this->assertCount(1, $messages);
        $html = $messages->sole()->render();
        $this->assertStringContainsString(e($event->title), $html);
        $this->assertStringContainsString('Open approval task', strip_tags($html));
        $this->assertDatabaseHas('email_deliveries', ['status' => EmailDelivery::SENT]);
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = (new \DOMXPath($document))->query('//a[@href]');
        $renderedUrl = collect(iterator_to_array($links))->map(fn ($anchor) => $anchor->getAttribute('href'))
            ->first(fn (string $href) => $href === $url);
        $this->assertSame($url, $renderedUrl);
        $this->actingAs($recipient)->get($renderedUrl)->assertOk()->assertSee($event->title);
        $outsider = $this->participantAdmin(Organization::factory()->create(), 'President');
        $this->actingAs($outsider)->get($renderedUrl)->assertForbidden();
    }

    /** @return array{Event, User, ?User} */
    private function draft(string $location = 'online'): array
    {
        $fixture = $this->createParticipantContext(withReviewers: false);
        $event = $fixture['event'];
        $event->update(['start_date' => today()->addWeek(), 'end_date' => today()->addWeek()]);
        $organizer = $this->prepareParent($fixture);
        $custodian = null;
        $venue = null;
        if ($location === 'on-campus') {
            $venue = Venue::factory()->create(['is_active' => true]);
            $custodian = User::factory()->create();
            $assignment = app(AdminAssignmentService::class)->createAssignment(
                $custodian, 'Venue Custodian', null, null, $this->year->label,
                '2026-07-01', '2027-06-30', 'Custodian', $this->osa, false,
            );
            $venue->custodianAssignments()->attach($assignment);
        }
        $locationData = [
            'location_type' => $location,
            'location_details' => 'Formal Workshop Location',
            'venue_id' => $venue?->id,
        ];
        $event->update($locationData);
        $event->canonicalPpaPacket()->update($locationData);

        return [$event->fresh(), $organizer, $custodian];
    }

    private function submit(Event $event, User $organizer): void
    {
        $this->actingAs($organizer)->post(route('dashboard.events.submit', $event))
            ->assertRedirectToRoute('dashboard.events.checklist', $event)->assertSessionHas('success');
    }

    private function openCustodian(Event $event): ProposalWorkflowTask
    {
        $task = $event->fresh()->workflowRun->tasks()->where('step_key', 'venue_custodian_approval')->sole();
        $this->approveAvailable($event, $task->id);
        $this->assertSame(ProposalWorkflowTask::STATUS_AVAILABLE, $task->fresh()->status);

        return $task->fresh();
    }

    private function approveAvailable(Event $event, ?string $stopBefore = null): void
    {
        $run = $event->fresh()->workflowRun;
        while ($task = $run->tasks()->where('status', 'available')->where('id', '!=', $stopBefore ?? $event->id)->first()) {
            $this->decide($task);
            $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $task->fresh()->status);
        }
    }

    private function decide(ProposalWorkflowTask $task, array $data = []): void
    {
        $this->actingAs($task->assignedUser)->post(route('dashboard.workflow-tasks.decide', $task), [
            'decision' => 'approved',
            ...$data,
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    private function assertPermitUnavailable(Event $event, User $organizer): void
    {
        $this->assertFalse($event->permitVersions()->exists());
        $this->actingAs($organizer)->get(route('dashboard.events.permit-certificate', $event))->assertNotFound();
    }
}
