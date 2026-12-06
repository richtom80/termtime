<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetupTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'First Admin', 'email' => 'First@Example.com', 'timezone' => 'Pacific/Auckland',
            'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1',
        ], $over);
    }

    public function test_with_no_users_the_login_page_leads_to_setup(): void
    {
        $this->get('/login')->assertRedirect('/setup');
        $this->get('/reports')->assertRedirect('/login');
    }

    public function test_setup_page_renders_when_there_are_no_users(): void
    {
        $this->get('/setup')->assertOk()->assertSee('Welcome to Termtime')->assertSee('Create admin account');
    }

    public function test_setup_creates_the_first_admin_and_signs_them_in(): void
    {
        $this->post('/setup', $this->payload())->assertRedirect('/reports');

        $user = User::firstOrFail();
        $this->assertSame(Role::Admin, $user->role);
        $this->assertSame('first@example.com', $user->email);
        $this->assertSame('Pacific/Auckland', $user->timezone);
        $this->assertTrue($user->active);
        $this->assertAuthenticatedAs($user);
    }

    public function test_setup_validates_input(): void
    {
        $this->post('/setup', $this->payload(['password' => 'short', 'password_confirmation' => 'short', 'timezone' => 'Mars/Base']))
            ->assertSessionHasErrors(['password', 'timezone']);
        $this->post('/setup', $this->payload(['password_confirmation' => 'different-password-1']))
            ->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    public function test_setup_is_gone_once_any_user_exists(): void
    {
        User::factory()->create();

        $this->get('/setup')->assertNotFound();
        $this->post('/setup', $this->payload())->assertNotFound();
        $this->assertSame(1, User::count());
        $this->get('/login')->assertOk();
    }

    public function test_pages_use_the_termtime_icon_not_the_laravel_logo(): void
    {
        User::factory()->create();

        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('alt="Termtime"', $html);
        $this->assertStringNotContainsString('viewBox="0 0 316 316"', $html, 'Laravel logo svg');
    }
}
