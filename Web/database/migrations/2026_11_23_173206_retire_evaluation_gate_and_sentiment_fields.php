<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('attendance_records')
            ->whereNotNull('time_in')
            ->whereNotNull('time_out')
            ->where('left_early', false)
            ->where('completion_status', 'partial')
            ->update(['completion_status' => 'complete']);

        $partialIndexes = DB::getDriverName() === 'sqlite'
            ? DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'attendance_records' AND sql IS NOT NULL AND upper(sql) LIKE '% WHERE %'")
            : [];

        foreach ($partialIndexes as $index) {
            DB::statement('DROP INDEX IF EXISTS "'.str_replace('"', '""', $index->name).'"');
        }

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('validated_by');
            $table->dropColumn(['valid', 'force_validated']);
        });

        Schema::table('evaluations', function (Blueprint $table): void {
            $table->dropColumn(['sentiment', 'sentiment_score']);
        });

        foreach ($partialIndexes as $index) {
            DB::statement($index->sql);
        }

        DB::table('permissions')->whereIn('name', ['force-validate-any', 'force-validate-own'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $partialIndexes = DB::getDriverName() === 'sqlite'
            ? DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'attendance_records' AND sql IS NOT NULL AND upper(sql) LIKE '% WHERE %'")
            : [];

        foreach ($partialIndexes as $index) {
            DB::statement('DROP INDEX IF EXISTS "'.str_replace('"', '""', $index->name).'"');
        }

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->boolean('valid')->default(false);
            $table->boolean('force_validated')->default(false);
            $table->foreignUuid('validated_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('evaluations', function (Blueprint $table): void {
            $table->string('sentiment')->nullable();
            $table->float('sentiment_score')->nullable();
        });

        foreach ($partialIndexes as $index) {
            DB::statement($index->sql);
        }
    }
};
