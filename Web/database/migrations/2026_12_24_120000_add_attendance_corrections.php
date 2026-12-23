<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raw_scans', function (Blueprint $table): void {
            $table->text('correction_reason')->nullable();
            $table->foreignUuid('corrected_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->boolean('is_corrected')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', fn (Blueprint $table) => $table->dropColumn('is_corrected'));
        Schema::table('raw_scans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('corrected_by');
            $table->dropColumn('correction_reason');
        });
    }
};
