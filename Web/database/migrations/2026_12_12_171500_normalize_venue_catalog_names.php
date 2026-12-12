<?php

use App\Models\Venue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venues', function (Blueprint $table): void {
            $table->text('normalized_name')->default('');
            $table->text('normalized_campus')->default('');
            $table->boolean('legacy_name_collision')->default(false);
        });

        $seen = [];
        foreach (DB::table('venues')->orderBy('created_at')->orderBy('id')->get() as $venue) {
            $name = Venue::normalizeCatalogKey($venue->name);
            $campus = Venue::normalizeCatalogKey($venue->campus_location);
            $collision = isset($seen[$campus][$name]);

            DB::table('venues')->where('id', $venue->id)->update([
                'normalized_name' => $name,
                'normalized_campus' => $campus,
                'legacy_name_collision' => $collision,
            ]);

            $seen[$campus][$name] = true;
        }

        // Preserve both venue identities and their historical references.
        DB::statement('CREATE UNIQUE INDEX venues_normalized_name_campus_unique ON venues (normalized_name, normalized_campus) WHERE legacy_name_collision = false');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX venues_normalized_name_campus_unique');

        Schema::table('venues', function (Blueprint $table): void {
            $table->dropColumn(['normalized_name', 'normalized_campus', 'legacy_name_collision']);
        });
    }
};
