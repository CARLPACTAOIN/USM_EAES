<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Department;
use App\Models\Event;
use App\Models\Organization;
use App\Models\ProposalProcessStepDependency;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\AdminAssignmentService;
use App\Services\ProposalWorkflowTaskService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProposalWorkflowEligibilityPauseTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('appointments')]
    public function test_appointment_replacement_pauses_tasks_and_osa_can_restore_them(string $roleName, string $roleKey, string $scopeKey, string $status, bool $revisionPending = false): void
    {
        $this->seed(RolePermissionSeeder::class);

        $osa = User::factory()->create()->assignRole('Super Admin (OSA)');
        $otherOsa = User::factory()->create()->assignRole('Super Admin (OSA)');
        $formerApprover = User::factory()->create()->assignRole('Faculty');
        $replacement = User::factory()->create()->assignRole('Faculty');
        $year = SchoolYear::factory()->active($osa)->create([
            'starts_on' => today()->subMonth(),
            'ends_on' => today()->addMonths(10),
        ]);
        $college = College::factory()->create();
        $department = Department::factory()->for($college)->create();
        $scope = $scopeKey === 'department' ? $department : $college;
        $assignments = app(AdminAssignmentService::class);
        $assignments->appointInstitutional($formerApprover, $roleName, $year, $scope, $osa);

        $organization = Organization::create([
            'name' => 'Computing Society',
            'acronym' => 'CS',
            'type' => 'society',
            'status' => 'active',
            'college_id' => $college->id,
            'department_id' => $department->id,
        ]);
        $event = Event::factory()->for($organization)->create([
            'status' => Event::STATUS_UNDER_REVIEW,
            'school_year_id' => $year->id,
        ]);
        $run = ProposalWorkflowRun::factory()->for($event)->create();
        $task = ProposalWorkflowTask::factory()->for($run, 'workflowRun')->create([
            'title' => $roleName.' review',
            'status' => $status,
            'assigned_user_id' => $formerApprover->id,
            'assigned_role' => $roleKey,
            'assigned_scope' => $scopeKey,
            'metadata' => ['assignment' => ['scope' => [
                $scopeKey.'_id' => $scope->id,
                'school_year_id' => $year->id,
            ]]],
        ]);

        if ($status === ProposalWorkflowTask::STATUS_BLOCKED) {
            $prerequisite = ProposalWorkflowTask::factory()->for($run, 'workflowRun')->create();
            ProposalProcessStepDependency::create([
                'step_id' => $task->process_step_id,
                'prerequisite_step_id' => $prerequisite->process_step_id,
            ]);
        }

        $assignments->appointInstitutional($replacement, $roleName, $year, $scope, $osa);
        $task->refresh();
        $this->assertSame(ProposalWorkflowTask::STATUS_PAUSED, $task->status);
        $this->assertTrue(data_get($task->metadata, 'eligibility.paused'));
        $this->assertSame($status, data_get($task->metadata, 'eligibility.previous_status'));

        // A repeat check must neither replace the original status nor duplicate the alert.
        app(ProposalWorkflowTaskService::class)->pauseIneligibleApproverTasks($formerApprover->id);
        $taskUrl = route('dashboard.workflow-tasks.show', $task);
        foreach ([$osa, $otherOsa] as $recipient) {
            $alerts = $recipient->notifications()->get()->where('data.kind', 'workflow_task_paused');
            $this->assertCount(1, $alerts);
            $this->assertSame("Approver no longer eligible: {$task->title} for {$event->title}", $alerts->first()->data['title']);
            $this->assertSame($taskUrl, $alerts->first()->data['action_url']);
        }

        $this->actingAs($replacement->fresh())
            ->post(route('dashboard.workflow-tasks.decide', $task), ['decision' => 'approved'])
            ->assertForbidden();

        $this->actingAs($osa)->get(route('dashboard.workflow-tasks.index'))
            ->assertOk()
            ->assertSee('Needs reassignment')
            ->assertSee($taskUrl, false);

        $this->get($taskUrl)->assertOk()->assertSee('Paused: needs reassignment');
        $this->get(route('dashboard.events.checklist', $event))->assertOk()->assertSee('Paused: needs reassignment');

        if ($revisionPending) {
            $run->update(['status' => ProposalWorkflowRun::STATUS_REVISION_REQUESTED]);
            $event->update(['status' => Event::STATUS_REVISION_REQUESTED]);
        }

        $this->post(route('dashboard.workflow-tasks.reassign', $task), [
            'new_assignee_id' => $replacement->id,
            'reason' => 'The current institutional appointee now holds the approval role.',
        ])->assertRedirect($taskUrl);

        $this->assertSame($revisionPending ? ProposalWorkflowTask::STATUS_PAUSED : $status, $task->fresh()->status);
        $this->assertFalse($task->fresh()->needsReassignment());
        $this->assertSame($replacement->id, $task->fresh()->assigned_user_id);

        if ($status === ProposalWorkflowTask::STATUS_AVAILABLE && ! $revisionPending) {
            $this->actingAs($replacement->fresh())
                ->post(route('dashboard.workflow-tasks.decide', $task), ['decision' => 'approved'])
                ->assertRedirect($taskUrl);
            $this->assertSame(ProposalWorkflowTask::STATUS_APPROVED, $task->fresh()->status);
        }
    }

    public static function appointments(): array
    {
        return [
            'available Chair' => ['Department Chairperson', 'dept_chair', 'department', ProposalWorkflowTask::STATUS_AVAILABLE],
            'available Dean' => ['College Dean', 'college_dean', 'college', ProposalWorkflowTask::STATUS_AVAILABLE],
            'blocked Chair' => ['Department Chairperson', 'dept_chair', 'department', ProposalWorkflowTask::STATUS_BLOCKED],
            'Chair reassignment during revision' => ['Department Chairperson', 'dept_chair', 'department', ProposalWorkflowTask::STATUS_AVAILABLE, true],
        ];
    }
}
