<?php

namespace Tests\Unit;

use App\Models\ProposalRevisionChange;
use App\Models\Venue;
use App\Support\ProposalRevisionChangePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProposalRevisionChangePresenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_labels_fields_resolves_venues_and_hides_derived_rows(): void
    {
        $old = Venue::factory()->create();
        $new = Venue::factory()->create();
        $change = fn (string $field, mixed $before, mixed $after): ProposalRevisionChange => new ProposalRevisionChange([
            'change_type' => ProposalRevisionChange::TYPE_PACKET_FIELD,
            'field_key' => $field,
            'before_value' => ['value' => $before],
            'after_value' => ['value' => $after],
        ]);

        $rows = app(ProposalRevisionChangePresenter::class)->present([
            $change('venue_id', $old->id, $new->id),
            $change('location_details', 'Old hall', 'New hall'),
            $change('venue_confirmation_document_original_name', 'img002.pdf', null),
            $change('venue_confirmation_document_path', 'private/a.pdf', null),
            $change('budget_cost', '5000.00', '4500'),
            $change('budget_breakdown', [['item' => 'Food', 'amount' => 5000]], [['item' => 'Food', 'amount' => 4500]]),
            $change('some_new_field', 'a', 'b'),
            new ProposalRevisionChange([
                'change_type' => ProposalRevisionChange::TYPE_ATTACHMENT,
                'field_key' => 'abc',
                'before_value' => null,
                'after_value' => ['attachment_type' => 'venue_confirmation', 'original_name' => 'letter.pdf'],
            ]),
        ]);

        $this->assertSame([
            ['label' => 'Venue', 'before' => $old->displayName(), 'after' => $new->displayName()],
            ['label' => 'Venue confirmation file', 'before' => 'img002.pdf', 'after' => 'None'],
            ['label' => 'Total budget', 'before' => 'PHP 5,000.00', 'after' => 'PHP 4,500.00'],
            ['label' => 'Budget breakdown', 'before' => '1 item: Food (PHP 5,000.00)', 'after' => '1 item: Food (PHP 4,500.00)'],
            ['label' => 'Some new field', 'before' => 'a', 'after' => 'b'],
            ['label' => 'Venue confirmation file', 'before' => 'None', 'after' => 'letter.pdf'],
        ], $rows);
    }
}
