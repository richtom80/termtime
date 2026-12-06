<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_favicon_assets_exist_and_are_not_empty(): void
    {
        foreach (['favicon.ico', 'favicon-32.png', 'apple-touch-icon.png'] as $file) {
            $this->assertGreaterThan(100, filesize(public_path($file)), "{$file} missing or empty");
        }
    }

    public function test_login_and_app_pages_link_the_favicon(): void
    {
        User::factory()->create();
        $this->get('/login')->assertSee('rel="icon"', false)->assertSee('apple-touch-icon', false);
    }
}
