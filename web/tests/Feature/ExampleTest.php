<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guests_hitting_home_end_up_at_login(): void
    {
        $this->followingRedirects()->get('/')->assertOk()->assertSee('Log in');
    }
}
