<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scanner_sessions', function (Blueprint $table) {
            $table->unsignedInteger('last_upload_rejected_count')->default(0);
            $table->foreignUuid('device_loss_audit_log_id')->nullable()->constrained('audit_logs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('scanner_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('device_loss_audit_log_id');
            $table->dropColumn('last_upload_rejected_count');
        });
    }
};
