<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(bool $additive = false): void
    {
        $permissionMethod = $additive ? 'givePermissionTo' : 'syncPermissions';

        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Create permissions
        $permissions = [
            // Super Admin / OSA specific
            'manage-organizations',
            'manage-venues',
            'approve-proposals',
            'approve-security-clearance',
            'view-all-analytics',
            'manage-global-settings',

            // Organizational administrative
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'set-late-threshold',
            'view-own-analytics',
            'view-college-analytics',
            'view-constituent-data',
            'invite-participant-scopes',
            'create-hr-events',
            'manage-faculty-roster',
            'assign-hr-scanners',
            'view-hr-analytics',
            'export-hr-attendance',

            // Scanners
            'scan-qr-codes',
            'manual-entry-id',

            // Common / Members
            'register-profile',
            'view-own-history',
            'submit-evaluations',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'api']);
        }

        // 2. Create roles and assign seeded permissions

        // Super Admin (OSA)
        $superAdmin = Role::firstOrCreate(['name' => 'Super Admin (OSA)', 'guard_name' => 'web']);
        $superAdmin->{$permissionMethod}([
            'manage-organizations',
            'manage-venues',
            'approve-proposals',
            'view-all-analytics',
            'manage-global-settings',
            'invite-participant-scopes',
            'create-hr-events',
            'manage-faculty-roster',
            'assign-hr-scanners',
            'view-hr-analytics',
            'export-hr-attendance',
        ]);
        $superAdminApi = Role::firstOrCreate(['name' => 'Super Admin (OSA)', 'guard_name' => 'api']);
        $superAdminApi->{$permissionMethod}([
            'manage-organizations',
            'manage-venues',
            'approve-proposals',
            'view-all-analytics',
            'manage-global-settings',
            'invite-participant-scopes',
            'create-hr-events',
            'manage-faculty-roster',
            'assign-hr-scanners',
            'view-hr-analytics',
            'export-hr-attendance',
        ]);

        // Venue Custodian decisions are authorized by their assigned workflow tasks.
        Role::firstOrCreate(['name' => 'Venue Custodian', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Venue Custodian', 'guard_name' => 'api']);

        foreach (['Organization Adviser', 'Department Chairperson', 'College Dean'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'api']);
        }

        // Chief Security / Office of Security
        $chiefSecurity = Role::firstOrCreate(['name' => 'Chief Security', 'guard_name' => 'web']);
        $chiefSecurity->{$permissionMethod}([
            'approve-security-clearance',
        ]);
        $chiefSecurityApi = Role::firstOrCreate(['name' => 'Chief Security', 'guard_name' => 'api']);
        $chiefSecurityApi->{$permissionMethod}([
            'approve-security-clearance',
        ]);

        // USG Admin
        $usgAdmin = Role::firstOrCreate(['name' => 'USG Admin', 'guard_name' => 'web']);
        $usgAdmin->{$permissionMethod}([
            'create-proposals',
            'invite-participant-scopes',
            'assign-scanners-own',
            'set-attendance-policy',
            'view-own-analytics',
        ]);
        $usgAdminApi = Role::firstOrCreate(['name' => 'USG Admin', 'guard_name' => 'api']);
        $usgAdminApi->{$permissionMethod}([
            'create-proposals',
            'invite-participant-scopes',
            'assign-scanners-own',
            'set-attendance-policy',
            'view-own-analytics',
        ]);

        // LSG Admin
        $lsgAdmin = Role::firstOrCreate(['name' => 'LSG Admin', 'guard_name' => 'web']);
        $lsgAdmin->{$permissionMethod}([
            'create-proposals',
            'invite-participant-scopes',
            'assign-scanners-own',
            'set-attendance-policy',
            'view-college-analytics',
            'view-constituent-data',
        ]);
        $lsgAdminApi = Role::firstOrCreate(['name' => 'LSG Admin', 'guard_name' => 'api']);
        $lsgAdminApi->{$permissionMethod}([
            'create-proposals',
            'invite-participant-scopes',
            'assign-scanners-own',
            'set-attendance-policy',
            'view-college-analytics',
            'view-constituent-data',
        ]);

        // Society Admin
        $societyAdmin = Role::firstOrCreate(['name' => 'Society Admin', 'guard_name' => 'web']);
        $societyAdmin->{$permissionMethod}([
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'set-late-threshold',
            'view-own-analytics',
        ]);
        $societyAdminApi = Role::firstOrCreate(['name' => 'Society Admin', 'guard_name' => 'api']);
        $societyAdminApi->{$permissionMethod}([
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'set-late-threshold',
            'view-own-analytics',
        ]);

        // Academic Unit Admin
        $academicUnitAdmin = Role::firstOrCreate(['name' => 'Academic Unit Admin', 'guard_name' => 'web']);
        $academicUnitAdmin->{$permissionMethod}([
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'invite-participant-scopes',
            'view-college-analytics',
            'view-constituent-data',
        ]);
        $academicUnitAdminApi = Role::firstOrCreate(['name' => 'Academic Unit Admin', 'guard_name' => 'api']);
        $academicUnitAdminApi->{$permissionMethod}([
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'invite-participant-scopes',
            'view-college-analytics',
            'view-constituent-data',
        ]);

        // Office Event Admin
        $officeEventAdmin = Role::firstOrCreate(['name' => 'Office Event Admin', 'guard_name' => 'web']);
        $officeEventAdmin->{$permissionMethod}([
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'invite-participant-scopes',
            'view-own-analytics',
        ]);
        $officeEventAdminApi = Role::firstOrCreate(['name' => 'Office Event Admin', 'guard_name' => 'api']);
        $officeEventAdminApi->{$permissionMethod}([
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'invite-participant-scopes',
            'view-own-analytics',
        ]);

        // HR Admin
        $hrAdmin = Role::firstOrCreate(['name' => 'HR Admin', 'guard_name' => 'web']);
        $hrAdmin->{$permissionMethod}([
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'create-hr-events',
            'manage-faculty-roster',
            'assign-hr-scanners',
            'view-hr-analytics',
            'export-hr-attendance',
            'view-own-analytics',
        ]);
        $hrAdminApi = Role::firstOrCreate(['name' => 'HR Admin', 'guard_name' => 'api']);
        $hrAdminApi->{$permissionMethod}([
            'create-proposals',
            'assign-scanners-own',
            'set-attendance-policy',
            'create-hr-events',
            'manage-faculty-roster',
            'assign-hr-scanners',
            'view-hr-analytics',
            'export-hr-attendance',
            'view-own-analytics',
        ]);

        // Scanner
        $scanner = Role::firstOrCreate(['name' => 'Scanner', 'guard_name' => 'web']);
        $scanner->{$permissionMethod}([
            'scan-qr-codes',
            'manual-entry-id',
        ]);
        $scannerApi = Role::firstOrCreate(['name' => 'Scanner', 'guard_name' => 'api']);
        $scannerApi->{$permissionMethod}([
            'scan-qr-codes',
            'manual-entry-id',
        ]);

        // Faculty
        $faculty = Role::firstOrCreate(['name' => 'Faculty', 'guard_name' => 'web']);
        $faculty->{$permissionMethod}([
            'view-own-history',
            'submit-evaluations',
        ]);
        $facultyApi = Role::firstOrCreate(['name' => 'Faculty', 'guard_name' => 'api']);
        $facultyApi->{$permissionMethod}([
            'view-own-history',
            'submit-evaluations',
        ]);

        // Student
        $student = Role::firstOrCreate(['name' => 'Student', 'guard_name' => 'web']);
        $student->{$permissionMethod}([
            'register-profile',
            'view-own-history',
            'submit-evaluations',
        ]);
        $studentApi = Role::firstOrCreate(['name' => 'Student', 'guard_name' => 'api']);
        $studentApi->{$permissionMethod}([
            'register-profile',
            'view-own-history',
            'submit-evaluations',
        ]);
    }
}
