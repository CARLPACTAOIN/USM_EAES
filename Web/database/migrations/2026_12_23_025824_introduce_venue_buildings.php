<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->resizeLabels();
        Schema::create('venue_buildings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('campus_location');
            $table->foreignUuid('college_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('managing_office');
            $table->text('inquiry_instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();
            $table->text('normalized_name');
            $table->text('normalized_campus');
            $table->boolean('legacy_name_collision')->default(false);
        });

        // Reuse the initial space UUID so links transfer one-to-one, including legacy collisions.
        $columns = ['id', 'name', 'campus_location', 'college_id', 'managing_office', 'inquiry_instructions',
            'is_active', 'retired_at', 'created_at', 'updated_at', 'normalized_name', 'normalized_campus', 'legacy_name_collision'];
        DB::table('venue_buildings')->insertUsing($columns, DB::table('venues')->select($columns));
        DB::statement('CREATE UNIQUE INDEX buildings_name_campus_unique ON venue_buildings (normalized_name, normalized_campus) WHERE legacy_name_collision = false');
        $this->createPivot('building_custodian_assignments', 'building_id', 'venue_buildings');
        DB::table('building_custodian_assignments')->insertUsing(
            ['building_id', 'admin_assignment_id', 'created_at', 'updated_at'],
            DB::table('venue_custodian_assignments')->select('venue_id', 'admin_assignment_id', 'created_at', 'updated_at')
        );
        Schema::drop('venue_custodian_assignments');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE venues DROP CONSTRAINT IF EXISTS venues_name_campus_location_unique');
        }
        DB::statement('DROP INDEX IF EXISTS venues_name_campus_location_unique');
        Schema::table('venues', function (Blueprint $table): void {
            $table->uuid('building_id')->nullable();
        });
        DB::statement('DROP INDEX venues_normalized_name_campus_unique');
        DB::table('venues')->update(['building_id' => DB::raw('id'), 'legacy_name_collision' => false]);
        $this->alterVenues(function (Blueprint $table): void {
            $table->uuid('building_id')->nullable(false)->change();
            $table->foreign('building_id')->references('id')->on('venue_buildings')->restrictOnDelete();
            $table->unique(['building_id', 'normalized_name']);
        });
    }

    public function down(): void
    {
        // Different buildings may now have identical room names on the same campus.
        $seen = [];
        $exact = [];
        $duplicates = false;
        foreach (DB::table('venues')->orderBy('created_at')->orderBy('id')->get() as $venue) {
            $collision = isset($seen[$venue->normalized_campus][$venue->normalized_name]);
            $duplicates = $duplicates || isset($exact[$venue->campus_location][$venue->name]);
            DB::table('venues')->where('id', $venue->id)->update(['legacy_name_collision' => $collision]);
            $seen[$venue->normalized_campus][$venue->normalized_name] = true;
            $exact[$venue->campus_location][$venue->name] = true;
        }

        Schema::table('venues', fn (Blueprint $table) => $table->dropUnique(['building_id', 'normalized_name']));
        $this->alterVenues(function (Blueprint $table): void {
            $table->dropForeign(['building_id']);
        });
        $this->createPivot('venue_custodian_assignments', 'venue_id', 'venues');
        DB::table('venue_custodian_assignments')->insertUsing(
            ['venue_id', 'admin_assignment_id', 'created_at', 'updated_at'],
            DB::table('building_custodian_assignments as links')->join('venues', 'venues.building_id', '=', 'links.building_id')
                ->select('venues.id', 'links.admin_assignment_id', 'links.created_at', 'links.updated_at')
        );

        Schema::table('venues', fn (Blueprint $table) => $table->dropColumn('building_id'));
        DB::statement('CREATE UNIQUE INDEX venues_name_campus_location_unique ON venues (name, campus_location)'.($duplicates ? ' WHERE legacy_name_collision = false' : ''));
        DB::statement('CREATE UNIQUE INDEX venues_normalized_name_campus_unique ON venues (normalized_name, normalized_campus) WHERE legacy_name_collision = false');
        Schema::drop('building_custodian_assignments');
        Schema::drop('venue_buildings');
        $this->resizeLabels(rollback: true);
    }

    private function resizeLabels(bool $rollback = false): void
    {
        // SQLite does not enforce varchar lengths. On PostgreSQL, a full label can exceed 255 characters.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (['events', 'canonical_ppa_packets', 'event_permit_versions'] as $table) {
            $columns = $table === 'event_permit_versions' ? ['location_details', 'venue_name_snapshot'] : ['location_details'];
            foreach ($columns as $column) {
                // Never truncate issued evidence on rollback.
                if ($rollback && DB::table($table)->whereRaw("char_length({$column}) > 255")->exists()) {
                    continue;
                }
                $type = $rollback ? 'varchar(255)' : 'text';
                DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} TYPE {$type}");
            }
        }
    }

    private function createPivot(string $name, string $key, string $parent): void
    {
        Schema::create($name, function (Blueprint $table) use ($key, $parent): void {
            $table->foreignUuid($key)->constrained($parent)->cascadeOnDelete();
            $table->foreignUuid('admin_assignment_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary([$key, 'admin_assignment_id']);
            $table->index('admin_assignment_id');
        });
    }

    private function alterVenues(Closure $change): void
    {
        // SQLite rebuilds the table. Inside a test transaction foreign_keys cannot be disabled.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('venues', $change);

            return;
        }

        DB::transaction(function () use ($change): void {
            DB::statement('PRAGMA defer_foreign_keys = ON');
            try {
                Schema::table('venues', $change);
                if (DB::select('PRAGMA foreign_key_check')) {
                    throw new RuntimeException('Invalid references after rebuilding venues.');
                }
            } finally {
                DB::statement('PRAGMA defer_foreign_keys = OFF');
            }
        });
    }
};
