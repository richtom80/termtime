<?php

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return ['client_id' => Client::factory(), 'name' => fake()->unique()->words(2, true)];
    }
}
