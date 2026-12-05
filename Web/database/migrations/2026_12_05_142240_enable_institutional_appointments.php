<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['Organization Adviser', 'Department Chairperson', 'College Dean', 'Chief Security'] as $role) {
            foreach (['web', 'api'] as $guard) {
                DB::table('roles')->insertOrIgnore([
                    'name' => $role,
                    'guard_name' => $guard,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->replacePrimaryIndex(includeDepartment: true);
    }

    public function down(): void
    {
        // Keep scoped uniqueness when institutional history already exists.
        if (DB::table('admin_assignments')->where('source_type', 'osa_designation')->doesntExist()) {
            DB::statement('DROP INDEX IF EXISTS admin_assignments_designation_primary_unique');
            $this->replacePrimaryIndex(includeDepartment: false);
        }
    }

    private function replacePrimaryIndex(bool $includeDepartment): void
    {
        if (! in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            return;
        }

        $empty = '00000000-0000-0000-0000-000000000000';
        $legacyOnly = $includeDepartment ? " AND (source_type IS NULL OR source_type != 'osa_designation')" : '';

        DB::statement('DROP INDEX IF EXISTS admin_assignments_active_primary_unique');
        DB::statement("CREATE UNIQUE INDEX admin_assignments_active_primary_unique ON admin_assignments (role_name, COALESCE(CAST(organization_id AS TEXT), '{$empty}'), COALESCE(CAST(college_id AS TEXT), '{$empty}'), academic_year) WHERE status = 'active' AND is_primary_admin = true{$legacyOnly}");

        if ($includeDepartment) {
            DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS admin_assignments_designation_primary_unique ON admin_assignments (role_name, school_year_id, COALESCE(CAST(organization_id AS TEXT), '{$empty}'), COALESCE(CAST(department_id AS TEXT), '{$empty}'), COALESCE(CAST(college_id AS TEXT), '{$empty}')) WHERE status = 'active' AND is_primary_admin = true AND source_type = 'osa_designation'");
        }
    }
};
