<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scanner_sessions', fn (Blueprint $table) => $table->timestamp('roster_downloaded_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('scanner_sessions', fn (Blueprint $table) => $table->dropColumn('roster_downloaded_at'));
    }
};
