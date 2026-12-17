<?php

use App\Http\Controllers\Api\Admin\BookingMonitorController;
use App\Http\Controllers\Api\Admin\ProviderReviewController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BarangayController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\Provider\BookingController as ProviderBookingController;
use App\Http\Controllers\Api\Provider\ReviewController as ReceivedReviewController;
use App\Http\Controllers\Api\ProviderDirectoryController;
use App\Http\Controllers\Api\ProviderProfileController;
use App\Http\Controllers\Api\RegisterProviderController;
use App\Http\Controllers\Api\RegisterResidentController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\ServiceCategoryController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/register', RegisterResidentController::class)->middleware('throttle:10,1');
Route::post('/register/provider', RegisterProviderController::class)->middleware('throttle:10,1');
Route::get('/service-categories', [ServiceCategoryController::class, 'index']);
Route::get('/barangays', [BarangayController::class, 'index']);

// Logged in (Authorization: Bearer <token>)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // In-app notifications (every role)
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id');

    // Provider directory (approved providers only)
    Route::get('/providers', [ProviderDirectoryController::class, 'index']);
    Route::get('/providers/{provider}', [ProviderDirectoryController::class, 'show'])->whereNumber('provider');

    // Chat between a booking's resident and provider (others get 404)
    Route::middleware('role:resident,provider')->group(function () {
        Route::get('/conversations', [MessageController::class, 'conversations']);
        Route::get('/bookings/{booking}/messages', [MessageController::class, 'index']);
        Route::post('/bookings/{booking}/messages', [MessageController::class, 'store'])->middleware('throttle:30,1');
    });

    // Residents only: their own bookings and reviews
    Route::middleware('role:resident')->group(function () {
        Route::get('/bookings', [BookingController::class, 'index']);
        Route::post('/bookings', [BookingController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/bookings/{booking}', [BookingController::class, 'show']);
        Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
        Route::post('/bookings/{booking}/review', [ReviewController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/reviews', [ReviewController::class, 'index']);
    });

    // Providers only
    Route::middleware('role:provider')->prefix('provider')->group(function () {
        Route::get('/profile', [ProviderProfileController::class, 'show']);

        Route::get('/bookings', [ProviderBookingController::class, 'index']);
        Route::get('/bookings/{booking}', [ProviderBookingController::class, 'show']);
        foreach (['accept', 'decline', 'start', 'complete', 'cancel'] as $action) {
            Route::post("/bookings/{booking}/{$action}", [ProviderBookingController::class, $action]);
        }

        Route::get('/reviews', [ReceivedReviewController::class, 'index']);
    });

    // Admins only
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/providers', [ProviderReviewController::class, 'index']);
        Route::get('/providers/{provider}', [ProviderReviewController::class, 'show']);
        Route::post('/providers/{provider}/approve', [ProviderReviewController::class, 'approve']);
        Route::post('/providers/{provider}/reject', [ProviderReviewController::class, 'reject']);

        Route::get('/bookings', [BookingMonitorController::class, 'index']);
        Route::get('/bookings/{booking}', [BookingMonitorController::class, 'show']);
    });
});
