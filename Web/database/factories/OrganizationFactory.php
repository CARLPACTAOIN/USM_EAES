<?php

namespace Database\Factories;

use App\Models\College;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'college_id' => College::factory(),
            'name' => fake()->unique()->words(3, true).' Society',
            'acronym' => Str::upper(fake()->unique()->lexify('????')),
            'type' => 'society',
            'status' => 'active',
        ];
    }
}
