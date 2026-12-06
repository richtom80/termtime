<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use App\Support\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_matches_shared_fixture(): void
    {
        $cases = json_decode(file_get_contents(base_path('../tests/fixtures/billing_rounding.json')), true);
        $this->assertNotEmpty($cases);

        foreach ($cases as $c) {
            $this->assertSame($c['billable_seconds'], Billing::billable($c['real_seconds'], $c['block_minutes']),
                "block {$c['block_minutes']} real {$c['real_seconds']}");
        }
    }

    public function test_junk_blocks_mean_no_rounding(): void
    {
        foreach ([-5, 'abc', null, [], 0] as $junk) {
            $this->assertSame(123, Billing::billable(123, $junk));
        }
        $this->assertSame(1800, Billing::billable(5, '30'));
    }

    public function test_block_comes_from_latest_seen_device(): void
    {
        $user = User::factory()->create();
        Device::factory()->for($user)->create(['settings' => ['round_minutes' => 15], 'last_seen_at' => now()->subDay()]);
        Device::factory()->for($user)->create(['settings' => ['round_minutes' => 60], 'last_seen_at' => now()]);

        $this->assertSame(60, Billing::blockMinutesFor($user));
    }

    public function test_no_device_or_no_setting_means_zero(): void
    {
        $user = User::factory()->create();
        $this->assertSame(0, Billing::blockMinutesFor($user));

        Device::factory()->for($user)->create(['settings' => ['client' => 'x'], 'last_seen_at' => now()]);
        $this->assertSame(0, Billing::blockMinutesFor($user->fresh()));
    }
}
