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
        Schema::create('scanner_time_cutover', function (Blueprint $table) {
            $table->bigInteger('cutover_ms');
        });
        DB::table('scanner_time_cutover')->insert(['cutover_ms' => now()->getTimestampMs()]);

        Schema::create('scanner_time_anchors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('scanner_session_id')->constrained('scanner_sessions')->cascadeOnDelete();
            $table->bigInteger('issued_at_ms');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scanner_time_anchors');
        Schema::dropIfExists('scanner_time_cutover');
    }
};
