<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'TrazaCost API',
]));

Route::apiResource('customers', CustomerController::class);
Route::apiResource('projects', ProjectController::class);
Route::apiResource('users', UserController::class)->except(['show']);
