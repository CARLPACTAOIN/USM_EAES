<?php

namespace Tests;

use App\Models\AdminAssignment;
use App\Models\User;
use App\Services\AdminAssignmentService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function grantOsaAuthority(User $user): User
    {
        $user->adminAssignments()->create([
            'role_name' => AdminAssignmentService::OSA_ROLE,
            'academic_year' => AdminAssignment::YEAR_UNASSIGNED,
            'status' => AdminAssignment::STATUS_ACTIVE,
            'is_primary_admin' => false,
        ]);

        return $user->assignRole(AdminAssignmentService::OSA_ROLE);
    }
}
