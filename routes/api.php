<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/login', [AuthController::class, 'login']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/assets/{asset}/availability', [AvailabilityController::class, 'check']);
    Route::apiResource('assets', AssetController::class);
    Route::apiResource('clients', ClientController::class)->except(['destroy']);
    Route::apiResource('clients.contacts', ClientContactController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('reservations', ReservationController::class)->only(['index', 'show', 'store']);
});
