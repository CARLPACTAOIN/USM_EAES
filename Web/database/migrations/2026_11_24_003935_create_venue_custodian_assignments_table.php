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
        Schema::create('venue_custodian_assignments', function (Blueprint $table) {
            $table->foreignUuid('venue_id')->constrained('venues')->cascadeOnDelete();
            $table->foreignUuid('admin_assignment_id')->constrained('admin_assignments')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['venue_id', 'admin_assignment_id']);
            $table->index('admin_assignment_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('venue_custodian_assignments');
    }
};
