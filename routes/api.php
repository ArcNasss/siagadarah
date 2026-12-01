<?php

use App\Http\Controllers\AdminNakesController;
use App\Http\Controllers\AdminRequestController;
use App\Http\Controllers\AdminStatisticsController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DonorProfileController;
use App\Http\Controllers\DonorRequestController;
use App\Http\Controllers\NakesRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    Route::middleware(['auth:sanctum', 'role:*'])->get('/me', [AuthController::class, 'me']);

    Route::middleware(['auth:sanctum', 'role:user'])->prefix('donor')->group(function () {
        Route::get('/profile', [DonorProfileController::class, 'show']);
        Route::put('/profile', [DonorProfileController::class, 'update']);
        Route::get('/requests', [DonorRequestController::class, 'index']);
        Route::get('/requests/{bloodRequest}', [DonorRequestController::class, 'show']);
        Route::post('/requests/{bloodRequest}/open', [DonorRequestController::class, 'open']);
        Route::post('/requests/{bloodRequest}/decline', [DonorRequestController::class, 'decline']);
        Route::post('/requests/{bloodRequest}/otw', [DonorRequestController::class, 'otw'])
            ->middleware('throttle:otw');
        Route::get('/requests/{bloodRequest}/arrival-code', [DonorRequestController::class, 'arrivalCode']);
        Route::get('/history', [DonorRequestController::class, 'history']);
    });

    Route::middleware(['auth:sanctum', 'role:nakes'])->prefix('nakes')->group(function () {
        Route::get('/requests', [NakesRequestController::class, 'index']);
        Route::post('/requests', [NakesRequestController::class, 'store']);
        Route::get('/requests/{bloodRequest}', [NakesRequestController::class, 'show']);
        Route::post('/requests/{bloodRequest}/arrivals/confirm', [NakesRequestController::class, 'confirmArrival']);
        Route::post('/requests/{bloodRequest}/complete', [NakesRequestController::class, 'complete']);
        Route::post('/requests/{bloodRequest}/cancel', [NakesRequestController::class, 'cancel']);
    });

    Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
        Route::get('/nakes', [AdminNakesController::class, 'index']);
        Route::get('/nakes/{nakes}', [AdminNakesController::class, 'show']);
        Route::get('/nakes/{nakes}/str', [AdminNakesController::class, 'downloadStr']);
        Route::post('/nakes/{nakes}/approve', [AdminNakesController::class, 'approve']);
        Route::post('/nakes/{nakes}/reject', [AdminNakesController::class, 'reject']);
        Route::get('/requests', [AdminRequestController::class, 'index']);
        Route::get('/users', [AdminUserController::class, 'index']);
        Route::get('/users/{user}', [AdminUserController::class, 'show']);
        Route::post('/users/{user}/deactivate', [AdminUserController::class, 'deactivate']);
        Route::get('/statistics', [AdminStatisticsController::class, 'index']);
    });
});
