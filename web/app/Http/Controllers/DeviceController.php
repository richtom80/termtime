<?php

namespace App\Http\Controllers;

use App\Models\Device;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function index(Request $request): View
    {
        return view('devices.index', ['devices' => $request->user()->devices()->latest()->get()]);
    }

    /** Creates the device and shows its token exactly once (only a hash is stored). */
    public function store(Request $request): View
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $device = $request->user()->devices()->create($data);
        $token = $device->createToken('device')->plainTextToken;

        return view('devices.created', ['device' => $device, 'token' => $token]);
    }

    public function destroy(Request $request, Device $device): RedirectResponse
    {
        abort_unless($device->user_id === $request->user()->id, 404);

        $device->tokens()->delete();
        $device->delete();

        return redirect()->route('devices.index')->with('status', 'Device removed.');
    }
}
