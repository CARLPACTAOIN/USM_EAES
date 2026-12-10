<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('admin_assignments')
            ->where('source_type', 'verified_officer')
            ->where('status', 'active')
            ->whereExists(fn (Builder $query) => $query->selectRaw('1')
                ->from('organization_officers')
                ->join('organization_officer_rosters', 'organization_officer_rosters.id', '=', 'organization_officers.officer_roster_id')
                ->join('school_years', 'school_years.id', '=', 'organization_officer_rosters.school_year_id')
                ->whereColumn('organization_officers.id', 'admin_assignments.source_id')
                ->whereColumn('school_years.id', 'admin_assignments.school_year_id')
                ->whereColumn('school_years.ends_on', 'admin_assignments.term_end')
                ->whereNull('organization_officers.effective_end'))
            ->update(['term_end' => null]);
    }

    public function down(): void
    {
        // Open-ended officer projections remain valid with the previous authority scope.
    }
};
