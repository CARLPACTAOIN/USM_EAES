<?php

namespace Database\Factories;

use App\Models\ProposalRevisionCycle;
use App\Models\ProposalWorkflowRun;
use App\Models\ProposalWorkflowTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProposalRevisionCycle>
 */
class ProposalRevisionCycleFactory extends Factory
{
    protected $model = ProposalRevisionCycle::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workflow_run_id' => ProposalWorkflowRun::factory(),
            'cycle_number' => 1,
            'status' => ProposalRevisionCycle::STATUS_OPEN,
            'opened_by_task_id' => ProposalWorkflowTask::factory(),
            'organizer_user_id' => User::factory(),
            'confirmation_owner_id' => User::factory(),
            'overall_remarks' => fake()->sentence(),
            'baseline' => [],
            'opened_at' => now(),
            'resubmitted_at' => null,
            'closed_at' => null,
            'completed_at' => null,
            'metadata' => [],
        ];
    }
}
