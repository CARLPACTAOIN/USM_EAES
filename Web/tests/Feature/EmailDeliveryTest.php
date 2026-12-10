<?php

namespace Tests\Feature;

use App\Jobs\DispatchEmails;
use App\Mail\EventiaNotificationMail;
use App\Models\AttendanceRecord;
use App\Models\EmailDelivery;
use App\Models\Evaluation;
use App\Models\Event;
use App\Models\EventDay;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\EventWorkflowNotification;
use App\Services\EmailDeliveryService;
use App\Services\EventLifecycleService;
use App\Services\EventNotificationService;
use App\Support\EventEvaluationForm;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class EmailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://eventia.example',
            'app.env' => 'testing',
            'mail.default' => 'array',
            'queue.default' => 'sync',
            'services.eaes.email_enabled' => true,
            'services.eaes.email_daily_cap' => 450,
            'services.eaes.email_workflow_reserve' => 150,
            'services.eaes.email_redirect_to' => null,
        ]);
    }

    public function test_workflow_email_and_in_app_notification_survive_repeated_enqueue_requests(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $payload = ['title' => 'PPA needs review', 'body' => 'Review the PPA.', 'action_url' => '/dashboard/events'];
        $notifications = app(EventNotificationService::class);

        DB::transaction(function () use ($notifications, $user, $payload): void {
            $this->assertTrue($notifications->notifyUser($user, 'workflow-test', $payload));
            $this->assertFalse($notifications->notifyUser($user, 'workflow-test', $payload));
            app(EmailDeliveryService::class)->enqueueWorkflow($user, 'workflow-test', $payload);

            $this->assertDatabaseHas('email_deliveries', ['status' => EmailDelivery::PENDING]);
            Mail::assertNothingSent();
        });
        $this->assertFalse(app(EventNotificationService::class)->notifyUser($user, 'workflow-test', $payload));

        $this->assertDatabaseCount('email_deliveries', 1);
        $this->assertDatabaseHas('email_deliveries', ['status' => EmailDelivery::SENT, 'attempts' => 1]);
        $this->assertDatabaseCount('notifications', 1);
        $notification = $user->notifications()->sole();
        $this->assertSame(EventWorkflowNotification::class, $notification->type);
        $this->assertSame('/dashboard/events', $notification->data['link']);
        $this->assertSame('Review the PPA.', $notification->data['message']);
        Mail::assertSentCount(1);
        Mail::assertSent(EventiaNotificationMail::class, $user->email);
    }

    public function test_disabled_email_and_direct_notifications_do_not_enqueue(): void
    {
        Mail::fake();
        config(['services.eaes.email_enabled' => false]);
        $user = User::factory()->create();
        $this->notify($user, 'disabled');

        config(['services.eaes.email_enabled' => true]);
        $user->notify(new EventWorkflowNotification(['title' => 'Direct notification']));

        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseEmpty('email_deliveries');
        Mail::assertNothingSent();
    }

    public function test_rolling_back_discards_email_and_after_commit_dispatch(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        DB::beginTransaction();
        $this->notify($user);
        $this->assertDatabaseCount('email_deliveries', 1);
        DB::rollBack();

        $this->assertDatabaseEmpty('email_deliveries');
        $this->assertDatabaseEmpty('notifications');
        Queue::assertNothingPushed();
    }

    public function test_failed_outbox_insert_does_not_poison_the_business_transaction(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        DB::transaction(function () use ($user): void {
            app(EventNotificationService::class)->notifyUser($user, 'workflow-test', [
                'title' => 'Workflow changed',
                'event_id' => (string) Str::uuid(),
            ]);
            $user->update(['name' => 'Business action completed']);
        });

        $this->assertSame('Business action completed', $user->fresh()->name);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseEmpty('email_deliveries');
        Mail::assertNothingSent();
    }

    public function test_smtp_exception_preserves_the_business_action_and_retries_to_failed(): void
    {
        config(['mail.default' => 'smtp', 'services.eaes.email_redirect_to' => 'test@example.net']);
        $manager = Mockery::mock(MailManager::class);
        $manager->shouldReceive('mailer->to->send')->times(3)
            ->andThrow(new TransportException('Sensitive transport response'));
        Mail::swap($manager);
        $user = User::factory()->create();

        DB::transaction(function () use ($user): void {
            $user->update(['name' => 'Updated workflow recipient']);
            $this->notify($user);
        });
        $this->assertSame('Updated workflow recipient', $user->fresh()->name);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('email_deliveries', ['status' => EmailDelivery::PENDING, 'attempts' => 1]);

        $this->artisan('eaes:dispatch-emails')->assertSuccessful();
        $this->assertDatabaseCount('email_delivery_attempts', 1);
        $this->travel(1)->minute();
        $this->artisan('eaes:dispatch-emails')->assertSuccessful();
        $this->assertDatabaseHas('email_deliveries', ['status' => EmailDelivery::PENDING, 'attempts' => 2]);
        $this->travel(5)->minutes();
        $this->artisan('eaes:dispatch-emails')->assertSuccessful();

        $this->assertDatabaseHas('email_deliveries', [
            'status' => EmailDelivery::FAILED,
            'attempts' => 3,
            'last_error' => TransportException::class,
        ]);
        $this->assertDatabaseCount('email_delivery_attempts', 3);
    }

    public function test_nonproduction_composite_transport_defers_without_redirect_and_sends_only_to_redirect(): void
    {
        Mail::fake();
        Log::spy();
        config(['mail.default' => 'failover']);
        $user = User::factory()->create(['email' => 'demo@usm.edu.ph']);
        $this->notify($user);

        Log::shouldHaveReceived('warning')->with('Eventia email deferred because EAES_EMAIL_REDIRECT_TO is missing or invalid.');
        Mail::assertNothingSent();
        $this->assertDatabaseHas('email_deliveries', ['status' => EmailDelivery::PENDING, 'attempts' => 0]);
        $this->artisan('eaes:test-email', ['address' => $user->email])->assertFailed();

        config(['services.eaes.email_redirect_to' => 'safe@example.net']);
        $this->artisan('eaes:dispatch-emails')->assertSuccessful();
        $this->artisan('eaes:test-email', ['address' => $user->email])->assertSuccessful();

        Mail::assertSentCount(2);
        foreach (Mail::sent(EventiaNotificationMail::class) as $message) {
            $this->assertSame(['safe@example.net'], array_column($message->to, 'address'));
            $this->assertSame([], $message->cc);
            $this->assertSame([], $message->bcc);
        }
    }

    public function test_production_delivers_only_to_the_exact_institution_domain_and_ignores_redirect(): void
    {
        Mail::fake();
        config(['app.env' => 'production', 'services.eaes.email_redirect_to' => 'safe@example.net']);
        $internal = User::factory()->create(['email' => 'student@USM.EDU.PH']);
        $external = User::factory()->create(['email' => 'student@usm.edu.ph.example.net']);
        $this->notify($external);
        $this->notify($internal);

        Mail::assertSentCount(1);
        Mail::assertSent(EventiaNotificationMail::class, $internal->email);
        $this->assertDatabaseHas('email_deliveries', [
            'user_id' => $external->id, 'status' => EmailDelivery::FAILED, 'attempts' => 0,
        ]);
        $this->artisan('eaes:test-email', ['address' => $external->email])->assertFailed();
    }

    public function test_rolling_quota_defers_student_mail_and_prioritizes_workflow(): void
    {
        Mail::fake();
        config(['services.eaes.email_daily_cap' => 3, 'services.eaes.email_workflow_reserve' => 1]);
        [$event, $day] = $this->evaluationEvent();

        $studentIds = [];
        for ($i = 0; $i < 3; $i++) {
            $student = $this->student();
            $this->attend($event, $day, $student);
            $studentIds[] = $student->id;
        }

        DB::transaction(function () use ($event): void {
            app(EventLifecycleService::class)->update($event);
            $this->notify(User::factory()->create(), 'priority');
        });

        $this->assertSame(
            ['workflow', 'student', 'student'],
            DB::table('email_delivery_attempts')->orderBy('id')->pluck('category')->all()
        );
        $this->assertSame(1, EmailDelivery::where('status', EmailDelivery::PENDING)->count());

        $this->notify(User::factory()->create(), 'cap');
        $this->assertDatabaseHas('email_deliveries', ['delivery_key' => 'cap', 'status' => EmailDelivery::PENDING, 'attempts' => 0]);
        Mail::assertSentCount(3);

        $this->travel(24)->hours();
        $this->artisan('eaes:dispatch-emails')->assertSuccessful();
        $this->assertDatabaseHas('email_deliveries', ['delivery_key' => 'cap', 'status' => EmailDelivery::SENT, 'attempts' => 1]);
        $this->assertSame(1, EmailDelivery::whereIn('user_id', $studentIds)->where('status', EmailDelivery::EXPIRED)->count());
    }

    public function test_student_reserve_is_enforced_before_total_cap_is_reached(): void
    {
        Mail::fake();
        config(['services.eaes.email_daily_cap' => 2, 'services.eaes.email_workflow_reserve' => 1]);
        [$event, $day] = $this->evaluationEvent();
        $this->attend($event, $day, $this->student());
        $this->attend($event, $day, $this->student());
        app(EventLifecycleService::class)->update($event);

        Mail::assertSentCount(1);
        $this->assertDatabaseHas('email_deliveries', ['category' => 'student', 'status' => 'pending', 'attempts' => 0]);
        $this->notify(User::factory()->create(), 'reserved');
        $this->assertDatabaseHas('email_deliveries', ['delivery_key' => 'reserved', 'status' => 'sent']);
        Mail::assertSentCount(2);
    }

    public function test_evaluation_open_uses_portal_attendance_and_picks_up_late_resolved_students_once(): void
    {
        Mail::fake();
        [$event, $day] = $this->evaluationEvent();
        [$noForm, $noFormDay] = $this->evaluationEvent(false);
        $eligible = $this->student();
        $noAttendance = $this->student();
        $submitted = $this->student();
        $late = $this->student();
        $staff = User::factory()->create();

        $this->attend($event, $day, $eligible);
        $this->attend($event, $day, $submitted);
        $this->attend($event, $day, $staff);
        $this->attend($noForm, $noFormDay, $noAttendance);
        $this->submit($event, $submitted);

        $this->artisan('eaes:update-event-lifecycles')->assertSuccessful();
        $this->assertSame(EventLifecycleService::PHASE_EVALUATION_OPEN, $event->fresh()->lifecycle_phase);
        $this->assertSame([$eligible->id], EmailDelivery::pluck('user_id')->all());
        Mail::assertSent(EventiaNotificationMail::class, function (EventiaNotificationMail $mail) use ($eligible): bool {
            $mail->assertSeeInHtml('Closes Dec 1, 2026 4:00 PM UTC+08:00');
            $mail->assertSeeInText('Closes Dec 1, 2026 4:00 PM UTC+08:00');

            return $mail->hasTo($eligible->email);
        });

        $this->attend($event, $day, $late);
        $this->artisan('eaes:dispatch-emails')->expectsOutput('Enqueued 1 evaluation email(s).')->assertSuccessful();
        $this->artisan('eaes:dispatch-emails')->expectsOutput('Enqueued 0 evaluation email(s).')->assertSuccessful();

        $this->assertDatabaseCount('email_deliveries', 2);
        Mail::assertSentCount(2);
        Mail::assertSent(EventiaNotificationMail::class, $late->email);
    }

    public function test_pending_evaluation_mail_expires_after_close_submission_or_loss_of_attendance(): void
    {
        Mail::fake();
        config(['services.eaes.email_daily_cap' => 0, 'services.eaes.evaluation_window_hours' => 2]);
        [$event, $day] = $this->evaluationEvent();
        $submits = $this->student();
        $removed = $this->student();
        $untilClose = $this->student();
        $this->attend($event, $day, $submits);
        $removedAttendance = $this->attend($event, $day, $removed);
        $this->attend($event, $day, $untilClose);
        app(EventLifecycleService::class)->update($event);

        $this->submit($event, $submits);
        $removedAttendance->delete();
        $this->artisan('eaes:dispatch-emails')->assertSuccessful();
        foreach ([$submits, $removed] as $student) {
            $this->assertDatabaseHas('email_deliveries', ['user_id' => $student->id, 'status' => 'expired']);
        }
        $this->assertDatabaseHas('email_deliveries', ['user_id' => $untilClose->id, 'status' => 'pending']);

        $this->travelTo(app(EventLifecycleService::class)->evaluationClosesAt($event));
        config(['services.eaes.email_daily_cap' => 450]);
        $this->artisan('eaes:dispatch-emails')->assertSuccessful();
        $this->assertDatabaseHas('email_deliveries', ['user_id' => $untilClose->id, 'status' => 'expired', 'attempts' => 0]);
        Mail::assertNothingSent();
    }

    public function test_abandoned_claims_are_recovered_without_resetting_attempts(): void
    {
        Mail::fake();
        Queue::fake();
        $this->notify(User::factory()->create(), 'recovery');
        $this->notify(User::factory()->create(), 'exhausted');
        $this->notify(User::factory()->create(), 'fresh-claim');

        foreach (['recovery' => 1, 'exhausted' => 3, 'fresh-claim' => 1] as $key => $attempts) {
            EmailDelivery::where('delivery_key', $key)->update([
                'status' => EmailDelivery::SENDING,
                'claimed_at' => now()->subMinutes($key === 'fresh-claim' ? 14 : 16),
                'attempts' => $attempts,
            ]);
        }

        app()->call([new DispatchEmails, 'handle']);
        $this->assertDatabaseHas('email_deliveries', ['delivery_key' => 'recovery', 'status' => 'sent', 'attempts' => 2]);
        $this->assertDatabaseHas('email_deliveries', ['delivery_key' => 'exhausted', 'status' => 'failed', 'attempts' => 3]);
        $this->assertDatabaseHas('email_deliveries', ['delivery_key' => 'fresh-claim', 'status' => 'sending', 'attempts' => 1]);
        Mail::assertSentCount(1);
    }

    public function test_mail_parts_escape_html_and_omit_remarks_and_subject_line_breaks(): void
    {
        $user = User::factory()->create();
        Mail::alwaysTo('another-inbox@example.net');
        app(EventNotificationService::class)->notifyUser($user, 'rejected', [
            'title' => "Rejected\r\nBcc: attacker@example.net",
            'body' => 'The proposal was rejected. Remarks: sensitive reviewer text.',
            'remarks' => 'sensitive reviewer text',
            'event_title' => '<script>alert(1)</script>',
            'action_url' => 'http://request-host.example/dashboard/events?a=1&b=2',
        ]);

        $message = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('Rejected  Bcc: attacker@example.net', $message->getSubject());
        $this->assertSame($user->email, $message->getTo()[0]->getAddress());
        $this->assertSame([], $message->getBcc());
        $this->assertStringContainsString('https://eventia.example/dashboard/events?a=1&amp;b=2', $message->getHtmlBody());
        $this->assertStringContainsString('https://eventia.example/dashboard/events?a=1&b=2', $message->getTextBody());
        $this->assertStringContainsString('&lt;script&gt;', $message->getHtmlBody());
        $this->assertStringContainsString('<script>alert(1)</script>', $message->getTextBody());
        foreach ([$message->getHtmlBody(), $message->getTextBody()] as $part) {
            $this->assertStringNotContainsString('sensitive reviewer text', $part);
            $this->assertStringContainsString('Open Eventia to view the details', $part);
        }
        $this->assertStringContainsString('sensitive reviewer text', $user->notifications()->sole()->data['body']);
    }

    public function test_production_deployment_check_validates_enabled_email_configuration(): void
    {
        config(['services.eaes.email_daily_cap' => 150, 'mail.default' => 'log']);
        $this->artisan('eaes:deployment-check', ['--profile' => 'production'])
            ->expectsOutput('[fail] EAES_EMAIL_WORKFLOW_RESERVE must be less than EAES_EMAIL_DAILY_CAP.')
            ->expectsOutput('[fail] Production email requires a real mail transport.')
            ->assertFailed();

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.username' => null,
            'mail.mailers.smtp.password' => null,
            'mail.from.address' => null,
        ]);
        $this->artisan('eaes:deployment-check', ['--profile' => 'production'])
            ->expectsOutput('[fail] Production SMTP requires MAIL_USERNAME and MAIL_PASSWORD.')
            ->expectsOutput('[fail] Production SMTP requires a valid MAIL_FROM_ADDRESS.')
            ->assertFailed();

        config(['services.eaes.email_enabled' => false]);
        $this->artisan('eaes:deployment-check', ['--profile' => 'production'])
            ->doesntExpectOutput('[fail] Production SMTP requires MAIL_USERNAME and MAIL_PASSWORD.')
            ->doesntExpectOutput('[fail] EAES_EMAIL_WORKFLOW_RESERVE must be less than EAES_EMAIL_DAILY_CAP.')
            ->assertFailed();
    }

    private function notify(User $user, string $key = 'workflow-test'): void
    {
        app(EventNotificationService::class)->notifyUser($user, $key, ['title' => 'Workflow changed', 'body' => 'Open the dashboard.']);
    }

    /** @return array{Event, EventDay} */
    private function evaluationEvent(bool $withForm = true): array
    {
        $this->travelTo(Carbon::parse('2026-11-30 17:00:00', 'Asia/Manila'));
        $organizer = Organization::firstOrCreate(['acronym' => 'EMAIL-USG'], [
            'name' => 'Student Government',
            'type' => 'usg',
        ]);
        $event = Event::factory()->create([
            'organization_id' => $organizer->id,
            'status' => Event::STATUS_APPROVED,
            'title' => 'Student forum',
            'start_date' => '2026-11-30',
            'end_date' => '2026-11-30',
        ]);
        $day = $event->eventDays()->create([
            'day_number' => 1,
            'date' => '2026-11-30',
            'start_time' => '08:00',
            'end_time' => '16:00',
        ]);

        if ($withForm) {
            EventEvaluationForm::createForEvent($event, null, null);
        }

        return [$event, $day];
    }

    private function student(): User
    {
        $student = User::factory()->create();
        $student->assignRole(Role::findOrCreate('Student', 'web'));

        return $student;
    }

    private function attend(Event $event, EventDay $day, User $student): AttendanceRecord
    {
        return AttendanceRecord::create([
            'event_id' => $event->id,
            'event_day_id' => $day->id,
            'student_id' => $student->id,
            'time_in' => now(),
            'society_status' => 'present_on_time',
            'competition_status' => 'present_on_time',
        ]);
    }

    private function submit(Event $event, User $student): void
    {
        Evaluation::create([
            'event_id' => $event->id,
            'student_id' => $student->id,
            'evaluation_form_version_id' => $event->evaluation_form_version_id,
            'section_scores' => [],
            'submitted_at' => now(),
        ]);
    }
}
