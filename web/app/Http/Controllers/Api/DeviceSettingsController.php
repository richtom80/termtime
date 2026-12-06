<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class DeviceSettingsController extends Controller
{
    private const MAX_BYTES = 8192;

    public function update(Request $request): Response
    {
        $data = $request->validate(['settings' => ['required', 'array']]);

        if (strlen(json_encode($data['settings'])) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['settings' => 'Settings snapshot must be 8 KB or less.']);
        }

        $request->user()->forceFill(['settings' => $data['settings'], 'last_seen_at' => now()])->save();

        return response()->noContent();
    }
}
