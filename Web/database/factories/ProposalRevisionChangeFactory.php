<?php

namespace Database\Factories;

use App\Models\ProposalRevisionChange;
use App\Models\ProposalRevisionCycle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProposalRevisionChange>
 */
class ProposalRevisionChangeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'revision_cycle_id' => ProposalRevisionCycle::factory(),
            'change_type' => ProposalRevisionChange::TYPE_PACKET_FIELD,
            'field_key' => 'rationale',
            'before_value' => ['value' => 'Before'],
            'after_value' => ['value' => 'After'],
        ];
    }
}
