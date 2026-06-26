<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\WorkOrderController;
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

    Route::apiResource('quotations', QuotationController::class)->only(['index', 'show', 'store', 'update']);
    Route::put('/quotations/{quotation}/transition', [QuotationController::class, 'transition']);
    Route::post('/quotations/{quotation}/convert', [QuotationController::class, 'convert']);

    Route::apiResource('campaigns', CampaignController::class)->only(['index', 'show', 'store']);
    Route::put('/campaigns/{campaign}/transition', [CampaignController::class, 'transition']);

    Route::apiResource('work-orders', WorkOrderController::class)->only(['index', 'show', 'store']);
    Route::put('/work-orders/{work_order}/transition', [WorkOrderController::class, 'transition']);

    Route::get('/work-orders/{work_order}/evidences', [EvidenceController::class, 'index']);
    Route::post('/work-orders/{work_order}/evidences', [EvidenceController::class, 'store']);
    Route::delete('/work-orders/{work_order}/evidences/{evidence}', [EvidenceController::class, 'destroy']);
});
