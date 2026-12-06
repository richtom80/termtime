<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** First-run wizard: creates the first admin, then disappears (404) once any user exists. */
class SetupController extends Controller
{
    public function create(): View
    {
        abort_if(User::exists(), 404);

        return view('setup.create', ['timezones' => timezone_identifiers_list()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if(User::exists(), 404);

        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($data) {
            abort_if(User::lockForUpdate()->exists(), 404); // two people racing the wizard: only one wins

            return User::create([
                'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
                'timezone' => $data['timezone'], 'role' => Role::Admin, 'active' => true,
            ]);
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('reports.index');
    }
}
