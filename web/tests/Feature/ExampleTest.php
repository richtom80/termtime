<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_hitting_home_end_up_at_login(): void
    {
        User::factory()->create();
        $this->followingRedirects()->get('/')->assertOk()->assertSee('Log in');
    }
}
