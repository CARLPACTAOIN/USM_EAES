<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->enum('approval_mode', ['ppa', 'internal'])->default('ppa');
            $table->foreignUuid('internal_confirmed_by')->nullable()->constrained('users');
            $table->timestampTz('internal_confirmed_at')->nullable();
            $table->index(['organization_id', 'school_year_id', 'approval_mode', 'status'], 'events_internal_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex('events_internal_count');
            $table->dropConstrainedForeignId('internal_confirmed_by');
            $table->dropColumn(['internal_confirmed_at', 'approval_mode']);
        });
    }
};
