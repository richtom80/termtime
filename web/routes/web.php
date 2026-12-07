<?php

use App\Http\Controllers\DeviceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\TimeEntryController;
use App\Http\Controllers\Admin;
use Illuminate\Support\Facades\Route;

Route::get('/setup', [SetupController::class, 'create'])->name('setup.create');
Route::post('/setup', [SetupController::class, 'store'])->name('setup.store')->middleware('throttle:10,1');

Route::redirect('/', '/reports');
Route::redirect('/dashboard', '/reports')->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports.csv', [ReportController::class, 'csv'])->name('reports.csv');
    Route::get('/reports.xlsx', [ReportController::class, 'xlsx'])->name('reports.xlsx');
});

Route::middleware('auth')->group(function () {
    Route::get('/entries', [TimeEntryController::class, 'index'])->name('entries.index');
    Route::post('/entries', [TimeEntryController::class, 'store'])->name('entries.store');
    Route::post('/entries/{uuid}/undo', [TimeEntryController::class, 'undo'])->name('entries.undo');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
});

Route::middleware(['auth', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('users', Admin\UserController::class)->only(['index', 'store', 'update']);
    Route::resource('clients', Admin\ClientController::class)->only(['index', 'store', 'update']);
    Route::resource('projects', Admin\ProjectController::class)->only(['index', 'store', 'update', 'show']);
    Route::put('projects/{project}/users', [Admin\ProjectController::class, 'syncUsers'])->name('projects.users');
});

require __DIR__.'/auth.php';
