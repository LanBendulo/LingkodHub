<?php

use App\Http\Controllers\Api\Admin\BookingMonitorController;
use App\Http\Controllers\Api\Admin\DisputeController;
use App\Http\Controllers\Api\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\Admin\SettlementController;
use App\Http\Controllers\Api\Admin\JobTimesController as AdminJobTimesController;
use App\Http\Controllers\Api\Admin\ProviderRequestController as AdminProviderRequestController;
use App\Http\Controllers\Api\Admin\ProviderReviewController;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AccountSidesController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\DemandController;
use App\Http\Controllers\Api\Admin\ReportController;
use App\Http\Controllers\Api\Admin\SettingsController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BarangayController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\HighlightsController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\Provider\BookingController as ProviderBookingController;
use App\Http\Controllers\Api\Provider\EarningsController;
use App\Http\Controllers\Api\Provider\InsightsController as ProviderInsightsController;
use App\Http\Controllers\Api\Provider\RequestsController as ProviderRequestsController;
use App\Http\Controllers\Api\Provider\ScheduleController as ProviderScheduleController;
use App\Http\Controllers\Api\Provider\ServicesController as ProviderServicesController;
use App\Http\Controllers\Api\Provider\ReviewController as ReceivedReviewController;
use App\Http\Controllers\Api\ProviderDirectoryController;
use App\Http\Controllers\Api\ProviderProfileController;
use App\Http\Controllers\Api\RegisterProviderController;
use App\Http\Controllers\Api\RegisterResidentController;
use App\Http\Controllers\Api\ResidentProfileController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\ServiceCategoryController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/register', RegisterResidentController::class)->middleware('throttle:10,1');
Route::post('/register/provider', RegisterProviderController::class)->middleware('throttle:10,1');
Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1');
// The link in the "confirm your email" email; signed, so it works without signing in.
Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->whereNumber('id')->middleware('throttle:10,1')->name('verification.verify');
Route::get('/service-categories', [ServiceCategoryController::class, 'index']);
Route::get('/barangays', [BarangayController::class, 'index']);
// Public platform rules (provider sign-ups open, late-cancel and auto-confirm hours).
Route::get('/platform', [SettingsController::class, 'platform']);
// Real figures and latest reviews for the landing page.
Route::get('/highlights', HighlightsController::class)->middleware('throttle:60,1');

// Logged in (Authorization: Bearer <token>)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Login details (every role); both need the current password
    Route::put('/account/email', [AccountController::class, 'updateEmail'])->middleware('throttle:10,1');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1');
    Route::put('/account/email-notifications', [AccountController::class, 'updateEmailNotifications'])->middleware('throttle:20,1');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:3,5');
    // One account, two sides: a resident applies to become a provider; a provider adds a resident side.
    Route::post('/account/provider-side', [AccountSidesController::class, 'provider'])->middleware(['role:resident', 'email-confirmed', 'throttle:5,1']);
    Route::post('/account/resident-side', [AccountSidesController::class, 'resident'])->middleware(['role:provider', 'throttle:10,1']);

    // In-app notifications (every role)
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id');

    // Platform fee and the ways to pay (GCash/Maya only once an admin has set LingkodHub's account)
    Route::get('/payment-options', [PaymentController::class, 'options']);

    // Provider directory (approved providers only)
    Route::get('/providers', [ProviderDirectoryController::class, 'index']);
    Route::get('/providers/{provider}', [ProviderDirectoryController::class, 'show'])->whereNumber('provider');
    Route::get('/providers/{provider}/slots', [ProviderDirectoryController::class, 'slots'])->whereNumber('provider');

    // Chat between a booking's resident and provider (others get 404)
    Route::middleware('role:resident,provider')->group(function () {
        Route::get('/conversations', [MessageController::class, 'conversations']);
        Route::get('/bookings/{booking}/messages', [MessageController::class, 'index']);
        Route::post('/bookings/{booking}/messages', [MessageController::class, 'store'])->middleware(['email-confirmed', 'throttle:30,1']);
    });

    // Residents only: their own bookings and reviews
    Route::middleware('role:resident')->group(function () {
        Route::get('/bookings', [BookingController::class, 'index']);
        Route::post('/bookings', [BookingController::class, 'store'])->middleware(['email-confirmed', 'throttle:20,1']);
        Route::get('/bookings/{booking}', [BookingController::class, 'show']);
        Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
        Route::post('/bookings/{booking}/confirm', [BookingController::class, 'confirm']);
        Route::post('/bookings/{booking}/report-problem', [BookingController::class, 'reportProblem'])->middleware('throttle:10,1');
        Route::post('/bookings/{booking}/price-change/respond', [BookingController::class, 'respondToPrice']);
        Route::post('/bookings/{booking}/reschedule', [BookingController::class, 'reschedule'])->middleware('throttle:20,1');
        Route::post('/bookings/{booking}/reschedule/respond', [BookingController::class, 'respondToReschedule']);
        Route::post('/bookings/{booking}/reschedule/withdraw', [BookingController::class, 'withdrawReschedule']);
        Route::post('/bookings/{booking}/review', [ReviewController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/bookings/{booking}/payment', [PaymentController::class, 'submit'])->middleware('throttle:10,1');
        Route::get('/reviews', [ReviewController::class, 'index']);
        Route::put('/reviews/{review}', [ReviewController::class, 'update'])->whereNumber('review')->middleware('throttle:20,1');
    });

    // Residents only: their home page summary and their own profile
    Route::middleware('role:resident')->prefix('resident')->group(function () {
        Route::get('/overview', [BookingController::class, 'overview']);
        Route::get('/profile', [ResidentProfileController::class, 'show']);
        Route::put('/profile', [ResidentProfileController::class, 'update']);
        Route::post('/profile/photo', [ResidentProfileController::class, 'uploadPhoto'])->middleware('throttle:10,1');
        Route::delete('/profile/photo', [ResidentProfileController::class, 'deletePhoto']);
    });

    // Providers only
    Route::middleware('role:provider')->prefix('provider')->group(function () {
        Route::get('/profile', [ProviderProfileController::class, 'show']);
        Route::put('/profile', [ProviderProfileController::class, 'update']);
        Route::post('/profile/logo', [ProviderProfileController::class, 'uploadLogo'])->middleware('throttle:10,1');
        Route::delete('/profile/logo', [ProviderProfileController::class, 'deleteLogo']);
        Route::get('/dashboard', [ProviderInsightsController::class, 'dashboard']);
        Route::get('/analytics', [ProviderInsightsController::class, 'analytics']);
        Route::get('/services', [ProviderServicesController::class, 'index']);
        Route::post('/services', [ProviderServicesController::class, 'store']);
        Route::patch('/services/{providerService}', [ProviderServicesController::class, 'update']);
        Route::get('/requests', [ProviderRequestsController::class, 'index']);
        Route::post('/requests/business-name', [ProviderRequestsController::class, 'storeName'])->middleware('throttle:10,1');
        Route::post('/requests/service', [ProviderRequestsController::class, 'storeService'])->middleware('throttle:10,1');
        Route::post('/requests/{providerRequest}/withdraw', [ProviderRequestsController::class, 'withdraw'])->whereNumber('providerRequest');

        Route::get('/bookings', [ProviderBookingController::class, 'index']);
        Route::get('/bookings/{booking}', [ProviderBookingController::class, 'show']);
        foreach (['accept', 'decline', 'start', 'complete', 'cancel'] as $action) {
            Route::post("/bookings/{booking}/{$action}", [ProviderBookingController::class, $action]);
        }
        Route::post('/bookings/{booking}/payment/confirm-cash', [PaymentController::class, 'confirmCash']);
        Route::post('/bookings/{booking}/price-change', [ProviderBookingController::class, 'proposePrice'])->middleware('throttle:20,1');
        Route::post('/bookings/{booking}/price-change/withdraw', [ProviderBookingController::class, 'withdrawPrice']);
        Route::post('/bookings/{booking}/photos', [ProviderBookingController::class, 'addPhotos'])->middleware('throttle:20,1');
        Route::delete('/bookings/{booking}/photos/{image}', [ProviderBookingController::class, 'deletePhoto']);
        Route::post('/bookings/{booking}/report-answer', [ProviderBookingController::class, 'answerReport'])->middleware('throttle:10,1');
        Route::post('/bookings/{booking}/reschedule', [ProviderBookingController::class, 'reschedule'])->middleware('throttle:20,1');
        Route::post('/bookings/{booking}/reschedule/respond', [ProviderBookingController::class, 'respondToReschedule']);
        Route::post('/bookings/{booking}/reschedule/withdraw', [ProviderBookingController::class, 'withdrawReschedule']);
        Route::get('/schedule', [ProviderScheduleController::class, 'show']);
        Route::put('/schedule', [ProviderScheduleController::class, 'update']);
        Route::post('/days-off', [ProviderScheduleController::class, 'storeDayOff'])->middleware('throttle:30,1');
        Route::delete('/days-off/{dayOff}', [ProviderScheduleController::class, 'destroyDayOff'])->whereNumber('dayOff');

        Route::get('/reviews', [ReceivedReviewController::class, 'index']);
        Route::put('/reviews/{review}/reply', [ReceivedReviewController::class, 'reply'])->whereNumber('review')->middleware('throttle:30,1');
        Route::delete('/reviews/{review}/reply', [ReceivedReviewController::class, 'destroyReply'])->whereNumber('review');
        Route::get('/earnings', EarningsController::class);
    });

    // Admins only
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'show']);
        Route::get('/attention', [AdminDashboardController::class, 'attention']);
        Route::get('/demand', [DemandController::class, 'show']);
        Route::get('/reports', [ReportController::class, 'summary']);
        Route::get('/reports/{type}.csv', [ReportController::class, 'download'])->whereIn('type', ReportController::TYPES);
        Route::get('/job-times', [AdminJobTimesController::class, 'index']);
        Route::patch('/services/{service}/estimate', [AdminJobTimesController::class, 'update']);

        Route::get('/users', [AdminUserController::class, 'index']);
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->withTrashed();
        foreach (['suspend', 'reactivate', 'archive', 'restore'] as $action) {
            Route::post("/users/{user}/{$action}", [AdminUserController::class, $action])->withTrashed();
        }

        Route::get('/providers', [ProviderReviewController::class, 'index']);
        Route::get('/providers/{provider}', [ProviderReviewController::class, 'show']);
        Route::post('/providers/{provider}/approve', [ProviderReviewController::class, 'approve']);
        Route::post('/providers/{provider}/reject', [ProviderReviewController::class, 'reject']);
        // Runs the automatic ID check again (it can take up to a minute when the AI check is on).
        Route::post('/providers/{provider}/id-check', [ProviderReviewController::class, 'checkIds'])->middleware('throttle:10,1');

        Route::get('/requests', [AdminProviderRequestController::class, 'index']);
        Route::post('/requests/{providerRequest}/approve', [AdminProviderRequestController::class, 'approve'])->whereNumber('providerRequest');
        Route::post('/requests/{providerRequest}/decline', [AdminProviderRequestController::class, 'decline'])->whereNumber('providerRequest');

        Route::get('/bookings', [BookingMonitorController::class, 'index']);
        Route::get('/bookings/{booking}', [BookingMonitorController::class, 'show']);
        Route::get('/bookings/{booking}/messages', [BookingMonitorController::class, 'messages']);
        Route::post('/bookings/{booking}/cancel', [BookingMonitorController::class, 'cancel']);

        Route::get('/disputes', [DisputeController::class, 'index']);
        Route::get('/disputes/{dispute}/messages', [DisputeController::class, 'messages']);
        Route::post('/disputes/{dispute}/resolve', [DisputeController::class, 'resolve']);

        Route::get('/payments', [AdminPaymentController::class, 'index']);
        Route::post('/payments/{payment}/verify', [AdminPaymentController::class, 'verify']);
        Route::post('/payments/{payment}/reject', [AdminPaymentController::class, 'reject']);
        Route::post('/payments/{payment}/refund', [AdminPaymentController::class, 'refund']);
        Route::get('/refunds', [AdminPaymentController::class, 'partRefunds']);
        Route::post('/refunds/{refund}/send', [AdminPaymentController::class, 'sendPartRefund']);
        Route::get('/settings/payments', [AdminPaymentController::class, 'settings']);
        Route::put('/settings/payments', [AdminPaymentController::class, 'updateSettings']);
        Route::get('/settings/booking-rules', [SettingsController::class, 'bookingRules']);
        Route::put('/settings/booking-rules', [SettingsController::class, 'updateBookingRules']);

        Route::get('/settlements', [SettlementController::class, 'index']);
        Route::post('/providers/{provider}/settlements', [SettlementController::class, 'store']);
    });
});
