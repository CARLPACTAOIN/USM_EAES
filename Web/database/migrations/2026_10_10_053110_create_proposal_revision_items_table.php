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
        Schema::create('proposal_revision_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('revision_cycle_id')->constrained('proposal_revision_cycles')->cascadeOnDelete();
            $table->foreignUuid('workflow_task_id')->constrained('proposal_workflow_tasks')->restrictOnDelete();
            $table->string('target_type');
            $table->string('target_key');
            $table->string('target_label');
            $table->text('target_description')->nullable();
            $table->string('target_anchor')->nullable();
            $table->text('item_note')->nullable();
            $table->json('baseline')->nullable();
            $table->string('target_fingerprint')->nullable();
            $table->string('status')->default('open');
            $table->timestamp('addressed_at')->nullable();
            $table->timestamps();

            $table->unique(['revision_cycle_id', 'target_type', 'target_key']);
            $table->index(['workflow_task_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposal_revision_items');
    }
};
