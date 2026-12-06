<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForceHttpsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create();
    }

    public function test_plain_http_is_redirected_to_https_when_enabled(): void
    {
        config(['termtime.force_https' => true]);

        $this->get('http://termtime.example/login')->assertStatus(301)->assertRedirect('https://termtime.example/login');
    }

    public function test_requests_the_proxy_marked_https_pass_and_get_hsts(): void
    {
        config(['termtime.force_https' => true]);

        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('http://termtime.example/login')
            ->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_api_clients_over_http_are_refused_not_redirected_with_a_body_resend(): void
    {
        config(['termtime.force_https' => true]);

        $this->postJson('http://termtime.example/api/v1/segments', [])->assertStatus(426);
    }

    public function test_disabled_by_default_so_local_development_works(): void
    {
        $this->get('http://termtime.example/login')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }
}
