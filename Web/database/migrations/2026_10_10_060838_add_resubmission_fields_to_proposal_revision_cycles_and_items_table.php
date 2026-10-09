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
        Schema::table('proposal_revision_cycles', function (Blueprint $table): void {
            $table->timestamp('resubmitted_at')->nullable()->after('opened_at');
            $table->timestamp('completed_at')->nullable()->after('closed_at');
        });

        Schema::table('proposal_revision_items', function (Blueprint $table): void {
            $table->text('organizer_response')->nullable()->after('item_note');
            $table->timestamp('submitted_at')->nullable()->after('addressed_at');
            $table->timestamp('confirmed_at')->nullable()->after('submitted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('proposal_revision_items', function (Blueprint $table): void {
            $table->dropColumn(['organizer_response', 'submitted_at', 'confirmed_at']);
        });

        Schema::table('proposal_revision_cycles', function (Blueprint $table): void {
            $table->dropColumn(['resubmitted_at', 'completed_at']);
        });
    }
};
