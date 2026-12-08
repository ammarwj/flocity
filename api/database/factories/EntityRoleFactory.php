<?php

namespace Database\Factories;

use App\Models\EntityRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EntityRole>
 */
class EntityRoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'is_system' => false,
        ];
    }
}
