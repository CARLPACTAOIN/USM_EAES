<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('proposal_revision_cycles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workflow_run_id')->constrained('proposal_workflow_runs')->cascadeOnDelete();
            $table->unsignedInteger('cycle_number');
            $table->string('status')->default('open');
            $table->foreignUuid('opened_by_task_id')->constrained('proposal_workflow_tasks')->restrictOnDelete();
            $table->foreignUuid('organizer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('confirmation_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('overall_remarks');
            $table->json('baseline')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['workflow_run_id', 'cycle_number']);
            $table->index(['workflow_run_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX proposal_revision_cycles_one_open_per_run ON proposal_revision_cycles (workflow_run_id) WHERE status = 'open'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS proposal_revision_cycles_one_open_per_run');
        Schema::dropIfExists('proposal_revision_cycles');
    }
};
