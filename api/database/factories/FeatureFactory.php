<?php

namespace Database\Factories;

use App\Models\Feature;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Feature>
 */
class FeatureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => Str::slug(fake()->unique()->words(2, true), '_'),
            'name' => fake()->words(2, true),
            'type' => 'boolean',
            'unit' => null,
        ];
    }

    public function limit(): static
    {
        return $this->state(['type' => 'limit', 'unit' => 'count']);
    }
}
