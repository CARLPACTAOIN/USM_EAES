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
        Schema::create('proposal_revision_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('revision_cycle_id')->constrained('proposal_revision_cycles')->cascadeOnDelete();
            $table->string('change_type');
            $table->string('field_key');
            $table->json('before_value')->nullable();
            $table->json('after_value')->nullable();
            $table->timestamps();

            $table->index(['revision_cycle_id', 'change_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposal_revision_changes');
    }
};
