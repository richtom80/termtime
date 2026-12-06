<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::orderBy('name')->get(),
            'roles' => Role::cases(),
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(Role::values())],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ]);

        User::create($data + ['active' => true]);

        return redirect()->route('admin.users.index')->with('status', 'User created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(Role::values())],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:12', 'max:255'],
        ]);

        $active = (bool) ($data['active'] ?? $user->active);

        if ($user->is($request->user()) && ($data['role'] !== Role::Admin->value || ! $active)) {
            throw ValidationException::withMessages([
                'role' => 'You cannot demote or deactivate yourself.',
            ]);
        }

        $user->fill([
            'name' => $data['name'],
            'role' => $data['role'],
            'timezone' => $data['timezone'],
            'active' => $active,
        ]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return redirect()->route('admin.users.index')->with('status', 'User updated.');
    }
}
