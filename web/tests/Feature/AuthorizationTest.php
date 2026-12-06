<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0:string, 1:list<string>}> */
    public static function gateMatrix(): array
    {
        return [
            'admin' => ['admin', ['admin']],
            'view-all-totals' => ['view-all-totals', ['accounting', 'admin']],
            'view-people' => ['view-people', ['admin']],
            'view-assigned-totals' => ['view-assigned-totals', ['project', 'accounting', 'admin']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('gateMatrix')]
    public function test_gate_allows_exactly_the_specified_roles(string $gate, array $allowed): void
    {
        foreach (Role::cases() as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->assertSame(
                in_array($role->value, $allowed, true),
                Gate::forUser($user)->allows($gate),
                "gate {$gate} for role {$role->value}",
            );
        }
    }

    public function test_deactivated_user_is_logged_out_on_next_request(): void
    {
        $user = User::factory()->create(['active' => false]);

        $this->actingAs($user)->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->create(['active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_active_user_can_log_in(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_create_admin_command_creates_an_admin(): void
    {
        $this->artisan('termtime:create-admin', ['email' => 'boss@example.com', 'name' => 'Boss'])
            ->expectsQuestion('Password (min 12 characters)', 'a-long-password-1')
            ->assertSuccessful();

        $user = User::where('email', 'boss@example.com')->firstOrFail();
        $this->assertSame(Role::Admin, $user->role);
        $this->assertTrue($user->active);
        $this->assertTrue(password_verify('a-long-password-1', $user->password));
    }

    public function test_create_admin_rejects_short_password(): void
    {
        $this->artisan('termtime:create-admin', ['email' => 'boss@example.com', 'name' => 'Boss'])
            ->expectsQuestion('Password (min 12 characters)', 'short')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
