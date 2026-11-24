<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['event_scanner_assignments', 'scanner_sessions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('closure_kind')->nullable();
                $table->timestamp('routine_closed_at', 3)->nullable();
            });
            DB::table($tableName)->where('status', 'revoked')->update(['closure_kind' => 'legacy_unresolved']);
        }
    }

    public function down(): void
    {
        foreach (['event_scanner_assignments', 'scanner_sessions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['closure_kind', 'routine_closed_at']);
            });
        }
    }
};
