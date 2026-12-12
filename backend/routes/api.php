<?php

use App\Http\Controllers\ClientPortalController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\RequireRole;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'TrazaCost API']));

Route::middleware('web')->group(function (): void {
    Route::get('/session', [SessionController::class, 'show']);
    Route::post('/session', [SessionController::class, 'store'])->middleware('throttle:8,1');
    Route::delete('/session', [SessionController::class, 'destroy']);

    Route::get('/portal/projects', ClientPortalController::class)
        ->middleware(['auth', RequireRole::class.':cliente']);

    Route::middleware(['auth', RequireRole::class.':administrador,gestor'])->group(function (): void {
        Route::apiResource('customers', CustomerController::class)->except(['destroy']);
        Route::apiResource('projects', ProjectController::class)->except(['destroy']);
    });

    Route::middleware(['auth', RequireRole::class.':administrador'])->group(function (): void {
        Route::apiResource('users', UserController::class)->only(['index', 'store']);
    });
});
