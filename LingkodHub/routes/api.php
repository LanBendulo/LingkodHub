<?php

use App\Http\Controllers\Api\Admin\ProviderReviewController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BarangayController;
use App\Http\Controllers\Api\ProviderDirectoryController;
use App\Http\Controllers\Api\ProviderProfileController;
use App\Http\Controllers\Api\RegisterProviderController;
use App\Http\Controllers\Api\RegisterResidentController;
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

    // Provider directory (approved providers only)
    Route::get('/providers', [ProviderDirectoryController::class, 'index']);
    Route::get('/providers/{provider}', [ProviderDirectoryController::class, 'show'])->whereNumber('provider');

    // Providers only
    Route::middleware('role:provider')->prefix('provider')->group(function () {
        Route::get('/profile', [ProviderProfileController::class, 'show']);
    });

    // Admins only
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/providers', [ProviderReviewController::class, 'index']);
        Route::get('/providers/{provider}', [ProviderReviewController::class, 'show']);
        Route::post('/providers/{provider}/approve', [ProviderReviewController::class, 'approve']);
        Route::post('/providers/{provider}/reject', [ProviderReviewController::class, 'reject']);
    });
});
