<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Duplicates are student answers, so a person decides which one to keep.
        $duplicates = DB::table('evaluations')
            ->select('event_id', 'student_id')
            ->groupBy('event_id', 'student_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($duplicates > 0) {
            throw new RuntimeException("{$duplicates} student(s) have more than one evaluation for the same event. Remove the extra rows from evaluations, then run this migration again.");
        }

        Schema::table('evaluations', function (Blueprint $table): void {
            $table->unique(['event_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table): void {
            $table->dropUnique(['event_id', 'student_id']);
        });
    }
};
