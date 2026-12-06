<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectToSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        return User::exists() ? $next($request) : redirect()->route('setup.create');
    }
}
