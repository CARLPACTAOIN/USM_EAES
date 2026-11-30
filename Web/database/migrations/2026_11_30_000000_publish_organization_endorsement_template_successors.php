<?php

use App\Services\OrganizerStepApplicabilityTemplateCutover;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(OrganizerStepApplicabilityTemplateCutover::class)->apply();
    }

    public function down(): void
    {
        // Published versions and bound runs are retained.
    }
};
