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
        Schema::table('raw_scans', function (Blueprint $table) {
            $table->timestamp('scanned_at', 3)->change();
            $table->uuid('time_anchor_id')->nullable();
            $table->bigInteger('elapsed_ms_since_anchor')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raw_scans', function (Blueprint $table) {
            $table->dropColumn(['time_anchor_id', 'elapsed_ms_since_anchor']);
        });
    }
};
