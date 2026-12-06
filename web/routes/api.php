<?php

use App\Http\Controllers\Api;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:sanctum', 'device.active', 'throttle:device-api'])->group(function () {
    Route::get('projects', [Api\ProjectController::class, 'index']);
    Route::post('segments', [Api\SegmentController::class, 'store']);
    Route::post('ledger', [Api\LedgerController::class, 'store']);
    Route::put('device/settings', [Api\DeviceSettingsController::class, 'update']);
});
