<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (['web', 'api'] as $guard) {
            $scope = ['name' => 'invite-participant-scopes', 'guard_name' => $guard];
            DB::table('permissions')->insertOrIgnore($scope + ['created_at' => $now, 'updated_at' => $now]);
            $permissionId = DB::table('permissions')->where($scope)->value('id');

            $roleIds = DB::table('roles')->where('guard_name', $guard)
                ->whereIn('name', ['USG Admin', 'LSG Admin'])->pluck('id');
            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $roleIds = DB::table('roles')->whereIn('name', ['USG Admin', 'LSG Admin'])->pluck('id');
        $permissionIds = DB::table('permissions')->where('name', 'invite-participant-scopes')->pluck('id');

        DB::table('role_has_permissions')->whereIn('role_id', $roleIds)->whereIn('permission_id', $permissionIds)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
