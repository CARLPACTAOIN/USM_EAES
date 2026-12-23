<?php

namespace Tests\Formal;

use App\Models\EventParticipationScope;
use App\Models\EventScannerAssignment;
use App\Models\Organization;
use App\Models\Program;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\ParticipantWorkflowTestCase;

class FormalParticipantTest extends ParticipantWorkflowTestCase
{
    protected function beforeRefreshingDatabase(): void
    {
        self::assertSame('pgsql', DB::connection()->getDriverName());
        self::assertSame('eaes_formal_phpunit', DB::connection()->getDatabaseName());
    }

    /** Frozen at 2026-11-25 09:00 Asia/Manila. */
    #[Group('FT-14')]
    public function test_ft_14_participant_cannot_open_or_mutate_another_scopes_packet(): void
    {
        $this->freezeFormalDate();
        ['event' => $event, 'scope' => $scope, 'president' => $owner] = $this->createParticipantContext();
        $this->actingAs($owner)->post(route('dashboard.events.participant-scopes.submit', [$event, $scope]), $this->participantData($owner))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $scope->refresh();
        $packet = $scope->canonicalPpaPacket;
        $run = $scope->workflowRun;
        $models = [$scope, $packet, $run];
        $before = array_map(fn ($model) => $model->getRawOriginal(), $models);

        $otherOrganization = Organization::factory()->create();
        $other = $this->participantAdmin($otherOrganization, 'President');
        $otherScope = $event->participationScopes()->create([
            'participation_role' => EventParticipationScope::ROLE_PARTICIPANT,
            'participant_type' => 'society',
            'organization_id' => $otherOrganization->id,
            'school_year_id' => $this->year->id,
            'participant_name_snapshot' => $otherOrganization->name,
            'ppa_required' => true,
            'ppa_status' => EventParticipationScope::PPA_DRAFT,
            'status' => EventParticipationScope::STATUS_ACTIVE,
        ]);
        $this->actingAs($other)->get(route('dashboard.events.participant-scopes.edit', [$event, $otherScope]))->assertOk();
        $this->get(route('dashboard.events.participant-scopes.edit', [$event, $scope]))->assertForbidden();
        $this->post(route('dashboard.events.participant-scopes.draft', [$event, $scope]), ['delegate_count' => 99])->assertForbidden();
        $this->post(route('dashboard.events.participant-scopes.submit', [$event, $scope]), $this->participantData($other))->assertForbidden();

        $this->assertSame($before, array_map(fn ($model) => $model->fresh()->getRawOriginal(), $models));
    }

    /** Frozen at 2026-11-25 09:00 for parent approval and 2026-11-26 09:00 for activation, Asia/Manila. */
    #[Group('FT-40')]
    #[Group('ST-05')]
    public function test_ft_40_current_participant_approval_unlocks_only_its_own_roster(): void
    {
        $this->freezeFormalDate();
        $fixture = $this->createParticipantContext('society');
        ['event' => $event, 'scope' => $scope, 'organization' => $organization, 'president' => $president] = $fixture;
        $event->update(['start_date' => today()->addDay(), 'end_date' => today()->addDay()]);
        $organizer = $this->prepareParent($fixture);
        $this->approveParent($event, $organizer);
        $this->travelTo(now()->addDay());

        $scanner = $this->scannerCandidate($organization, 'formal.participant@usm.edu.ph', 'FORMAL-PARTICIPANT');
        $outsider = $this->scannerCandidate($event->organization, 'formal.organizer@usm.edu.ph', 'FORMAL-ORGANIZER');
        $assign = route('dashboard.events.scanner-assignments.store', $event);
        $payload = [
            'scanner_user_id' => $scanner->id,
            'event_participation_scope_id' => $scope->id,
            'label' => 'Formal participant gate',
        ];
        $this->actingAs($president)->post($assign, $payload)->assertSessionHasErrors('event_participation_scope_id');
        $this->assertDatabaseMissing('event_scanner_assignments', ['event_participation_scope_id' => $scope->id]);

        $this->post(route('dashboard.events.participant-scopes.submit', [$event, $scope]), $this->participantData($president))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $run = $scope->fresh()->workflowRun;
        $this->assertSame(2, $run->templateVersion->version_number);
        foreach ($run->tasks()->get() as $task) {
            if ($task->refresh()->status === 'available') {
                $this->actingAs($task->assignedUser)->post(route('dashboard.workflow-tasks.decide', $task), ['decision' => 'approved', 'remarks' => 'Reviewed before the event started.'])
                    ->assertSessionHasNoErrors()->assertSessionMissing('error');
            }
        }
        $this->assertSame(EventParticipationScope::PPA_APPROVED, $scope->fresh()->ppa_status);
        $this->actingAs($president)->post($assign, $payload)->assertSessionHas('success');
        $assignment = EventScannerAssignment::where('event_participation_scope_id', $scope->id)->sole();
        $this->assertSame($scanner->id, $assignment->scanner_user_id);
        $this->post($assign, [
            ...$payload,
            'scanner_user_id' => $outsider->id,
            'event_participation_scope_id' => $event->participationScopes()->where('participation_role', 'organizer')->sole()->id,
        ])->assertForbidden();

        Auth::forgetGuards();
        $device = 'formal-participant-device';
        $activation = $this->withToken($scanner->createToken('mobile', ['scanner-assignments'])->plainTextToken)
            ->postJson("/api/v1/scanner/assignments/{$assignment->id}/activate", ['device_id' => $device, 'app_version' => '1.1.0'])->assertOk();
        Auth::forgetGuards();
        $this->withToken($activation->json('token'))->getJson("/api/v1/events/{$event->id}/hydrate?device_id={$device}")
            ->assertOk()->assertJsonPath('event_id', $event->id)
            ->assertJsonPath('event_participation_scope_id', $scope->id)
            ->assertJsonPath('roster.0.student_id', $scanner->id)
            ->assertJsonPath('roster.0.qr_code_value', 'FORMAL-PARTICIPANT')
            ->assertJsonCount(1, 'roster');
        Auth::forgetGuards();
        $this->postJson('/api/v1/attendance/sync', [
            'event_id' => $event->id,
            'scans' => [[
                'dedup_key' => 'formal-cross-scope',
                'qr_code_value' => $outsider->qr_code_value,
                'scan_type' => 'time_in',
                'scanned_at' => $activation->json('server_time_utc'),
                'device_id' => $device,
                'time_anchor_id' => $activation->json('time_anchor_id'),
                'elapsed_ms_since_anchor' => 0,
                'manual_entry' => false,
            ]],
        ])->assertOk()->assertJsonPath('scan_results.0.reason', 'out_of_scope')->assertJsonPath('confirmed_keys', []);
        $this->assertDatabaseMissing('raw_scans', ['dedup_key' => 'formal-cross-scope']);
    }

    private function freezeFormalDate(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 09:00', 'Asia/Manila'));
        $this->year->update(['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
    }

    private function scannerCandidate(Organization $organization, string $email, string $qr): User
    {
        $program = $organization->department ? Program::factory()->for($organization->department)->create() : null;

        return User::factory()->create([
            'email' => $email,
            'user_type' => 'student',
            'organization_id' => $organization->id,
            'college_id' => $organization->college_id,
            'department_id' => $organization->department_id,
            'program_id' => $program?->id,
            'program_code' => $program?->code,
            'student_id_number' => $program ? '26-99003' : '26-99004',
            'qr_code_value' => $qr,
        ])->assignRole('Student');
    }
}
