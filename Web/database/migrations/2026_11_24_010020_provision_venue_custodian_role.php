<?php

use App\Models\AdminAssignment;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Role::firstOrCreate(['name' => 'Venue Custodian', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Venue Custodian', 'guard_name' => 'api']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        AdminAssignment::query()->where('role_name', 'Venue Custodian')->currentlyEffective()->with('user')->each(function (AdminAssignment $assignment): void {
            $assignment->user?->assignRole('Venue Custodian');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Role assignments may exist after this migration, so retain them on rollback.
    }
};
