<?php

use App\Http\Controllers\Api\AuthController;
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

// Logged in (Authorization: Bearer <token>)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Providers only
    Route::middleware('role:provider')->prefix('provider')->group(function () {
        Route::get('/profile', [ProviderProfileController::class, 'show']);
    });
});
