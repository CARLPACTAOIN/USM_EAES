<?php

namespace Database\Factories;

use App\Models\ProposalRevisionCycle;
use App\Models\ProposalRevisionItem;
use App\Models\ProposalWorkflowTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProposalRevisionItem>
 */
class ProposalRevisionItemFactory extends Factory
{
    protected $model = ProposalRevisionItem::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'revision_cycle_id' => ProposalRevisionCycle::factory(),
            'workflow_task_id' => ProposalWorkflowTask::factory(),
            'target_type' => 'packet_section',
            'target_key' => 'objectives',
            'target_label' => 'Rationale and objectives',
            'target_description' => 'Correct the proposal objectives.',
            'target_anchor' => 'packet-objectives',
            'item_note' => null,
            'organizer_response' => null,
            'baseline' => [],
            'target_fingerprint' => fake()->sha1(),
            'status' => ProposalRevisionItem::STATUS_NEEDS_CORRECTION,
            'addressed_at' => null,
            'submitted_at' => null,
            'confirmed_at' => null,
        ];
    }
}
