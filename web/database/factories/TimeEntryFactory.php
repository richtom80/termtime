<?php

namespace Database\Factories;

use App\Enums\EntryKind;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class TimeEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'device_id' => null,
            'project_id' => Project::factory(),
            'work_date' => now()->subDay()->toDateString(),
            'minutes' => 30,
            'kind' => EntryKind::Manual,
            'uuid' => fake()->uuid(),
            'reverses_uuid' => null,
            'note' => fake()->sentence(),
            'source' => 'web',
            'client_created_at' => null,
        ];
    }
}
