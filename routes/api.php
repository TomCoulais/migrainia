<?php

use App\Http\Controllers\Api\MigraineController;
use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\TokenController;
use App\Http\Controllers\ExportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * API JSON pour une future app native (tokens Sanctum).
 * L'app Livewire, elle, n'en a pas besoin : elle appelle directement les services.
 */

Route::post('/tokens', [TokenController::class, 'store'])->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::delete('/tokens/current', [TokenController::class, 'destroy']);

    Route::get('/user', fn (Request $request) => $request->user()->only(['id', 'name', 'email', 'timezone']));

    Route::get('/migraines/active', [MigraineController::class, 'active']);
    Route::post('/migraines/start', [MigraineController::class, 'start']);
    Route::post('/migraines/{migraine}/stop', [MigraineController::class, 'stop']);
    Route::apiResource('migraines', MigraineController::class);

    Route::get('/stats', StatsController::class);

    // App mobile hors-ligne
    Route::post('/sync', SyncController::class)->middleware('throttle:30,1');
    Route::get('/sync/version', [SyncController::class, 'version'])->middleware('throttle:120,1');
    Route::get('/sync/changes', [SyncController::class, 'changes'])->middleware('throttle:60,1');
    Route::get('/options', [SyncController::class, 'options']);
    Route::post('/app/web-session', [SyncController::class, 'webSession']);
    Route::get('/export/pdf', [ExportController::class, 'pdf']);
});
