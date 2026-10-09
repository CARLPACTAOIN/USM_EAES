<?php

namespace Database\Factories;

use App\Models\ProposalRevisionItem;
use App\Models\ProposalRevisionItemTransition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProposalRevisionItemTransition>
 */
class ProposalRevisionItemTransitionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'revision_item_id' => ProposalRevisionItem::factory(),
            'status' => 'needs_correction',
            'occurred_at' => now(),
        ];
    }
}
