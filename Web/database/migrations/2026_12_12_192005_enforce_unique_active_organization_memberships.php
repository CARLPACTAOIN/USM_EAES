<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE UNIQUE INDEX organization_memberships_active_year_unique ON organization_memberships (user_id, organization_id, school_year_id) WHERE status = 'active' AND school_year_id IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX organization_memberships_active_year_unique');
    }
};
