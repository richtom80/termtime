<?php

namespace Database\Factories;

use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

class TimeSegmentFactory extends Factory
{
    public function definition(): array
    {
        $device = Device::factory()->create();
        $start = now()->subHours(2)->startOfMinute();

        return [
            'user_id' => $device->user_id,
            'device_id' => $device->id,
            'project_id' => null,
            'started_at' => $start,
            'ended_at' => $start->copy()->addMinutes(30),
            'uuid' => fake()->uuid(),
        ];
    }
}
