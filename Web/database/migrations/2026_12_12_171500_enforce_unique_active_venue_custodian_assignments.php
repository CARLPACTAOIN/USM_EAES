<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE admin_assignments IN SHARE ROW EXCLUSIVE MODE');
        }

        $custodians = DB::table('admin_assignments')
            ->where('role_name', 'Venue Custodian')->where('status', 'active');
        $years = DB::table('school_years')->pluck('id', 'label');

        foreach ((clone $custodians)->whereNull('school_year_id')->get() as $assignment) {
            if ($yearId = $years->get($assignment->academic_year)) {
                DB::table('admin_assignments')->where('id', $assignment->id)->update(['school_year_id' => $yearId]);
            }
        }

        $kept = [];
        $now = now();
        foreach ($custodians->whereNotNull('school_year_id')->orderBy('created_at')->orderBy('id')->get() as $assignment) {
            $key = $assignment->user_id.':'.$assignment->school_year_id;

            if (! isset($kept[$key])) {
                $kept[$key] = $assignment->id;

                continue;
            }

            // Keep historical links and copy coverage to the retained assignment for this same person.
            foreach (DB::table('venue_custodian_assignments')->where('admin_assignment_id', $assignment->id)->get() as $link) {
                DB::table('venue_custodian_assignments')->insertOrIgnore([
                    'venue_id' => $link->venue_id,
                    'admin_assignment_id' => $kept[$key],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('admin_assignments')->where('id', $assignment->id)->update([
                'status' => 'revoked',
                'revoked_at' => $now,
                'revocation_reason' => 'Duplicate active Venue Custodian assignment (F-025). Retained assignment '.$kept[$key].'.',
                'updated_at' => $now,
            ]);
        }

        DB::statement("CREATE UNIQUE INDEX admin_assignments_active_custodian_year_unique ON admin_assignments (user_id, school_year_id) WHERE role_name = 'Venue Custodian' AND status = 'active' AND school_year_id IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX admin_assignments_active_custodian_year_unique');
    }
};
