<?php

namespace Tests\Feature;

use App\Models\ProposalRevisionCycle;
use App\Models\ProposalRevisionItem;
use Tests\TestCase;

class ProposalRevisionResubmissionTest extends TestCase
{
    public function test_revision_lifecycle_uses_correction_detection_submission_and_confirmation_states(): void
    {
        $this->assertSame('needs_correction', ProposalRevisionItem::STATUS_NEEDS_CORRECTION);
        $this->assertSame('change_detected', ProposalRevisionItem::STATUS_CHANGE_DETECTED);
        $this->assertSame('submitted_for_confirmation', ProposalRevisionItem::STATUS_SUBMITTED_FOR_CONFIRMATION);
        $this->assertSame('confirmed', ProposalRevisionItem::STATUS_CONFIRMED);
        $this->assertSame('submitted_for_confirmation', ProposalRevisionCycle::STATUS_SUBMITTED);
        $this->assertSame('completed', ProposalRevisionCycle::STATUS_COMPLETED);
    }
}
