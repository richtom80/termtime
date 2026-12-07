<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Client;
use App\Models\Project;
use App\Models\TimeSegment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin]);
    }

    public function test_non_admins_get_403_on_every_admin_route(): void
    {
        $project = Project::factory()->create();
        $client = $project->client;
        $target = User::factory()->create();

        foreach (Role::cases() as $role) {
            if ($role === Role::Admin) {
                continue;
            }
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user);

            $this->get('/admin/users')->assertForbidden();
            $this->post('/admin/users', [])->assertForbidden();
            $this->patch("/admin/users/{$target->id}", [])->assertForbidden();
            $this->get('/admin/clients')->assertForbidden();
            $this->post('/admin/clients', [])->assertForbidden();
            $this->patch("/admin/clients/{$client->id}", [])->assertForbidden();
            $this->get('/admin/projects')->assertForbidden();
            $this->post('/admin/projects', [])->assertForbidden();
            $this->patch("/admin/projects/{$project->id}", [])->assertForbidden();
            $this->get("/admin/projects/{$project->id}")->assertForbidden();
            $this->put("/admin/projects/{$project->id}/users", [])->assertForbidden();
        }
    }

    public function test_admin_creates_user_with_role_and_temporary_password(): void
    {
        $this->actingAs($this->admin())->post('/admin/users', [
            'name' => 'Pat', 'email' => 'Pat@Example.com', 'role' => 'accounting',
            'timezone' => 'Pacific/Auckland', 'password' => 'temporary-pass-1',
        ])->assertRedirect('/admin/users');

        $user = User::where('email', 'pat@example.com')->firstOrFail();
        $this->assertSame(Role::Accounting, $user->role);
        $this->assertSame('Pacific/Auckland', $user->timezone);
        $this->assertTrue(password_verify('temporary-pass-1', $user->password));
    }

    public function test_email_must_be_unique_ignoring_case(): void
    {
        User::factory()->create(['email' => 'pat@example.com']);

        $this->actingAs($this->admin())->post('/admin/users', [
            'name' => 'Pat 2', 'email' => 'PAT@example.com', 'role' => 'individual',
            'timezone' => 'UTC', 'password' => 'temporary-pass-1',
        ])->assertSessionHasErrors('email');
    }

    public function test_invalid_role_and_timezone_are_rejected(): void
    {
        $this->actingAs($this->admin())->post('/admin/users', [
            'name' => 'X', 'email' => 'x@example.com', 'role' => 'superuser',
            'timezone' => 'Mars/Base', 'password' => 'temporary-pass-1',
        ])->assertSessionHasErrors(['role', 'timezone']);
    }

    public function test_admin_changes_role_and_deactivates_a_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin())->patch("/admin/users/{$user->id}", [
            'name' => $user->name, 'role' => 'project', 'timezone' => 'UTC', 'active' => '0',
        ])->assertRedirect('/admin/users');

        $this->assertSame(Role::Project, $user->fresh()->role);
        $this->assertFalse($user->fresh()->active);
    }

    public function test_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch("/admin/users/{$admin->id}", [
            'name' => $admin->name, 'role' => 'individual', 'timezone' => 'UTC', 'active' => '0',
        ])->assertSessionHasErrors();

        $this->assertSame(Role::Admin, $admin->fresh()->role);
        $this->assertTrue($admin->fresh()->active);
    }

    public function test_admin_creates_client_and_project(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/clients', ['name' => 'Acme'])->assertRedirect('/admin/clients');
        $client = Client::where('name', 'Acme')->firstOrFail();

        $this->post('/admin/projects', ['name' => 'Website', 'client_id' => $client->id])
            ->assertRedirect('/admin/projects');

        $this->assertSame($client->id, Project::where('name', 'Website')->firstOrFail()->client_id);
    }

    public function test_creating_a_project_assigns_only_its_creator(): void
    {
        $admin = $this->admin();
        $this->admin();

        $this->actingAs($admin)->post('/admin/projects', ['name' => 'Website']);

        $project = Project::where('name', 'Website')->firstOrFail();
        $this->assertSame([$admin->id], $project->users()->wherePivotNull('removed_at')->pluck('users.id')->all());
    }

    public function test_archiving_a_project_keeps_its_segments(): void
    {
        $project = Project::factory()->create();
        $segment = TimeSegment::factory()->create(['project_id' => $project->id]);

        $this->actingAs($this->admin())->patch("/admin/projects/{$project->id}", [
            'name' => $project->name, 'client_id' => $project->client_id, 'archived' => '1',
        ])->assertRedirect('/admin/projects');

        $this->assertNotNull($project->fresh()->archived_at);
        $this->assertSame(1, TimeSegment::whereKey($segment->id)->count());

        $this->patch("/admin/projects/{$project->id}", [
            'name' => $project->name, 'client_id' => $project->client_id, 'archived' => '0',
        ]);
        $this->assertNull($project->fresh()->archived_at);
    }

    public function test_assignment_sync_marks_removed_instead_of_deleting_and_readd_clears_it(): void
    {
        $project = Project::factory()->create();
        [$a, $b] = User::factory()->count(2)->create();
        $admin = $this->admin();

        $this->actingAs($admin)->put("/admin/projects/{$project->id}/users", ['user_ids' => [$a->id, $b->id]]);
        $this->assertSame(2, $project->users()->wherePivotNull('removed_at')->count());

        $this->put("/admin/projects/{$project->id}/users", ['user_ids' => [$a->id]]);
        $this->assertSame(1, $project->users()->wherePivotNull('removed_at')->count());
        $this->assertSame(2, $project->users()->count(), 'pivot row kept for history');
        $this->assertNotNull($project->users()->whereKey($b->id)->first()->pivot->removed_at);

        $this->put("/admin/projects/{$project->id}/users", ['user_ids' => [$a->id, $b->id]]);
        $this->assertSame(2, $project->users()->wherePivotNull('removed_at')->count());
    }

    public function test_assignment_sync_with_no_users_removes_everyone(): void
    {
        $project = Project::factory()->create();
        $project->users()->attach(User::factory()->create()->id);

        $this->actingAs($this->admin())->put("/admin/projects/{$project->id}/users", []);

        $this->assertSame(0, $project->users()->wherePivotNull('removed_at')->count());
    }
}
