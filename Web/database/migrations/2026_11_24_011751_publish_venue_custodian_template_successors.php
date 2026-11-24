<?php

use App\Services\VenueCustodianTemplateCutover;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app(VenueCustodianTemplateCutover::class)->apply();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Published versions and bound runs are retained; repair via a forward cutover.
    }
};
