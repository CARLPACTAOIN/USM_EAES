<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProposalRevisionCycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_revision_cycle_storage_has_the_required_integrity_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('proposal_revision_cycles', ['workflow_run_id', 'cycle_number', 'status', 'opened_by_task_id', 'overall_remarks', 'baseline', 'resubmitted_at', 'completed_at']));
        $this->assertTrue(Schema::hasColumns('proposal_revision_items', ['revision_cycle_id', 'workflow_task_id', 'target_type', 'target_key', 'item_note', 'organizer_response', 'target_fingerprint', 'submitted_at', 'confirmed_at']));
        $this->assertTrue(Schema::hasColumns('proposal_revision_changes', ['revision_cycle_id', 'change_type', 'field_key', 'before_value', 'after_value']));
    }
}
