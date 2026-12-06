<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(): View
    {
        return view('admin.clients.index', ['clients' => Client::withCount('projects')->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Client::create($request->validate(['name' => ['required', 'string', 'max:255']]));

        return redirect()->route('admin.clients.index')->with('status', 'Client created.');
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'archived' => ['sometimes', 'boolean'],
        ]);

        $client->update([
            'name' => $data['name'],
            'archived_at' => ($data['archived'] ?? false) ? ($client->archived_at ?? now()) : null,
        ]);

        return redirect()->route('admin.clients.index')->with('status', 'Client updated.');
    }
}
