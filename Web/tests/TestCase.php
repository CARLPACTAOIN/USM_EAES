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

    /**
     * Strict comparison that ignores the key order of associative arrays (JSON
     * objects) but keeps list order. PostgreSQL jsonb does not preserve object
     * key order, while SQLite does.
     */
    protected function assertSameIgnoringObjectKeyOrder(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertSame(self::sortObjectKeys($expected), self::sortObjectKeys($actual), $message);
    }

    private static function sortObjectKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::sortObjectKeys(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
