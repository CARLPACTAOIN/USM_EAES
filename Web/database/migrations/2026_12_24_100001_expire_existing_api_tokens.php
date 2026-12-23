<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Tokens issued before expiry was introduced get the same limit, counted from now. */
    public function up(): void
    {
        DB::table('personal_access_tokens')
            ->whereNull('expires_at')
            ->update(['expires_at' => now()->addDays((int) config('services.eaes.mobile_token_days', 30))]);
    }

    public function down(): void
    {
        // The earlier tokens cannot be told apart, and signing in again issues a new one.
    }
};
