<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participant_permit_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('event_participation_scope_id')
                ->constrained(indexName: 'participant_permit_scope_fk')->restrictOnDelete();
            $table->foreignUuid('parent_permit_version_id')
                ->constrained('event_permit_versions', indexName: 'participant_permit_parent_fk')->restrictOnDelete();
            $table->foreignUuid('workflow_run_id')
                ->constrained('proposal_workflow_runs', indexName: 'participant_permit_run_fk')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('verification_reference')->unique();
            $table->json('participant_snapshot');
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->timestamp('superseded_at')->nullable();
            $table->text('amendment_reason')->nullable();
            $table->timestamps();

            $table->unique(['event_participation_scope_id', 'version_number'], 'participant_permit_scope_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participant_permit_versions');
    }
};
