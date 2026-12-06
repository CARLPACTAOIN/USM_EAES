<?php

use App\Services\ProposalWorkflowService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(ProposalWorkflowService::class)->ensureDefaultPublishedParticipantTemplate();
    }

    public function down(): void
    {
        // Published versions and bound runs are retained.
    }
};
