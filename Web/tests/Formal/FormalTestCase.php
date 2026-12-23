<?php

namespace Tests\Formal;

use App\Models\Department;
use App\Models\Organization;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class FormalTestCase extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertSame('pgsql', DB::connection()->getDriverName());
        self::assertSame('eaes_formal_phpunit', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    protected function student(Organization $organization, array $attributes = []): User
    {
        $department = $organization->department ?? Department::factory()->for($organization->college)->create();
        $program = $organization->programs()->first() ?? Program::factory()->for($department)->create();
        $organization->programs()->syncWithoutDetaching([$program->id]);

        return User::factory()->create([
            'email' => fake()->unique()->userName().'@example.test',
            'user_type' => 'student',
            'organization_id' => $organization->id,
            'college_id' => $organization->college_id,
            'department_id' => $department->id,
            'program_id' => $program->id,
            'program_code' => $program->code,
            'year_level' => '3rd_year',
            ...$attributes,
        ])->assignRole('Student');
    }
}
