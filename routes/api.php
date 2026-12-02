<?php

use App\Http\Controllers\AdminHospitalController;
use App\Http\Controllers\AdminNakesController;
use App\Http\Controllers\AdminRequestController;
use App\Http\Controllers\AdminStatisticsController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DistrictController;
use App\Http\Controllers\DonorApiController;
use App\Http\Controllers\DonorProfileController;
use App\Http\Controllers\DonorRequestController;
use App\Http\Controllers\HospitalApiController;
use App\Http\Controllers\NakesRequestController;
use App\Http\Controllers\NotificationApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/districts', [DistrictController::class, 'index']);
    Route::get('/hospitals', [HospitalApiController::class, 'index']);

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::get('/phone-available', [AuthController::class, 'phoneAvailability']);
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    Route::middleware(['auth:sanctum', 'role:*'])->get('/me', [AuthController::class, 'me']);

    Route::middleware(['auth:sanctum', 'role:user'])->prefix('donor')->group(function () {
        Route::get('/profile', [DonorProfileController::class, 'show']);
        Route::put('/profile', [DonorProfileController::class, 'update']);
        Route::put('/onboarding', [DonorApiController::class, 'onboarding']);
        Route::get('/screening-questions', [DonorApiController::class, 'screeningQuestions']);
        Route::get('/trust-events', [DonorApiController::class, 'trustEvents']);
        Route::get('/requests', [DonorRequestController::class, 'index']);
        Route::get('/requests/{bloodRequest}', [DonorRequestController::class, 'show']);
        Route::post('/requests/{bloodRequest}/open', [DonorRequestController::class, 'open']);
        Route::post('/requests/{bloodRequest}/decline', [DonorRequestController::class, 'decline']);
        Route::post('/requests/{bloodRequest}/screening', [DonorApiController::class, 'submitScreening']);
        Route::post('/requests/{bloodRequest}/otw', [DonorRequestController::class, 'otw'])
            ->middleware('throttle:otw');
        Route::post('/requests/{bloodRequest}/cancel', [DonorRequestController::class, 'cancel']);
        Route::get('/requests/{bloodRequest}/arrival-code', [DonorRequestController::class, 'arrivalCode']);
        Route::get('/history', [DonorRequestController::class, 'history']);
        Route::get('/notifications', [NotificationApiController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationApiController::class, 'unreadCount']);
        Route::post('/notifications/{notification}/read', [NotificationApiController::class, 'markRead']);
        Route::post('/notifications/read-all', [NotificationApiController::class, 'markAllRead']);
    });

    Route::middleware(['auth:sanctum', 'role:nakes'])->prefix('nakes')->group(function () {
        Route::put('/hospital', [HospitalApiController::class, 'update']);
        Route::patch('/hospital', [HospitalApiController::class, 'updateDetails']);
        Route::get('/requests', [NakesRequestController::class, 'index']);
        Route::post('/requests', [NakesRequestController::class, 'store']);
        Route::get('/requests/{bloodRequest}', [NakesRequestController::class, 'show']);
        Route::post('/requests/{bloodRequest}/arrivals/confirm', [NakesRequestController::class, 'confirmArrival']);
        Route::post('/requests/{bloodRequest}/complete', [NakesRequestController::class, 'complete']);
        Route::post('/requests/{bloodRequest}/cancel', [NakesRequestController::class, 'cancel']);
    });

    Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
        Route::get('/hospitals', [AdminHospitalController::class, 'index']);
        Route::post('/hospitals', [AdminHospitalController::class, 'store']);
        Route::post('/hospitals/{hospital}/approve', [AdminHospitalController::class, 'approve']);
        Route::post('/hospitals/{hospital}/reject', [AdminHospitalController::class, 'reject']);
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
