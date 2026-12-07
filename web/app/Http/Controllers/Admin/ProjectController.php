<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(): View
    {
        return view('admin.projects.index', [
            'projects' => Project::with('client')->orderBy('name')->get(),
            'clients' => Client::whereNull('archived_at')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $project = Project::create($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'client_id' => ['nullable', 'exists:clients,id'],
        ]));

        // Devices only receive assigned projects, so start with the creator on it.
        $project->users()->attach($request->user());

        return redirect()->route('admin.projects.index')->with('status', 'Project created.');
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'archived' => ['sometimes', 'boolean'],
        ]);

        $project->update([
            'name' => $data['name'],
            'client_id' => $data['client_id'] ?? null,
            'archived_at' => ($data['archived'] ?? false) ? ($project->archived_at ?? now()) : null,
        ]);

        return redirect()->route('admin.projects.index')->with('status', 'Project updated.');
    }

    public function show(Project $project): View
    {
        return view('admin.projects.show', [
            'project' => $project->load('client'),
            'users' => User::where('active', true)->orderBy('name')->get(),
            'assigned' => $project->users()->wherePivotNull('removed_at')->pluck('users.id')->all(),
        ]);
    }

    /** Assign users: rows are kept with removed_at so history stays attributable. */
    public function syncUsers(Request $request, Project $project): RedirectResponse
    {
        $ids = collect($request->validate([
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ])['user_ids'] ?? [])->unique()->values();

        $existing = $project->users()->get()->keyBy('id');

        foreach ($ids as $id) {
            $existing->has($id)
                ? $project->users()->updateExistingPivot($id, ['removed_at' => null])
                : $project->users()->attach($id);
        }
        foreach ($existing as $id => $user) {
            if (! $ids->contains($id) && $user->pivot->removed_at === null) {
                $project->users()->updateExistingPivot($id, ['removed_at' => now()]);
            }
        }

        return redirect()->route('admin.projects.show', $project)->with('status', 'Assignments saved.');
    }
}
