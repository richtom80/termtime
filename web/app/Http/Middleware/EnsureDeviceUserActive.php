<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDeviceUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $device = $request->user();

        if (! $device instanceof Device || ! $device->user?->active) {
            abort(401, 'Unauthenticated.');
        }

        if ($device->last_seen_at === null || $device->last_seen_at->diffInSeconds(now(), true) >= 60) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
