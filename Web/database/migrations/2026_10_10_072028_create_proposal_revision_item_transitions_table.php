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
        Schema::create('proposal_revision_item_transitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('revision_item_id')->constrained('proposal_revision_items')->cascadeOnDelete();
            $table->string('status');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['revision_item_id', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposal_revision_item_transitions');
    }
};
