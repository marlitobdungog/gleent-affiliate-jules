<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PartnerAccountController;
use App\Http\Controllers\Api\PartnerPortalController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/{shortCode}', [PartnerPortalController::class, 'redirectAffiliateShortLink'])
    ->middleware('throttle:120,1')
    ->withoutMiddleware('web')
    ->where('shortCode', '[a-z0-9]{8}')
    ->name('affiliate.short-link');

Route::prefix('api')->middleware('web')->group(function () {
    Route::get('/admin/bootstrap-status', [AuthController::class, 'bootstrapStatus']);
    Route::post('/admin/bootstrap', [AuthController::class, 'bootstrapAdmin']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::prefix('partner')->group(function () {
        Route::post('/register', [PartnerAccountController::class, 'register'])->middleware('throttle:5,1,partner-registration');
        Route::post('/login', [PartnerAccountController::class, 'login'])->middleware('throttle:10,1,partner-login');
        Route::post('/forgot-password', [PartnerAccountController::class, 'requestPasswordReset'])->middleware('throttle:5,1,partner-forgot-password');
        Route::post('/reset-password', [PartnerAccountController::class, 'resetPassword'])->middleware('throttle:10,1,partner-reset-password');
        Route::get('/verify-email/{id}/{hash}', [PartnerAccountController::class, 'verify'])
            ->whereNumber('id')->middleware('signed:relative')->name('verification.verify');

        Route::middleware('auth')->group(function () {
            Route::get('/account', [PartnerAccountController::class, 'account']);
            Route::post('/resend-verification', [PartnerAccountController::class, 'resendVerification'])->middleware('throttle:3,1,partner-verification');
            Route::post('/application', [PartnerAccountController::class, 'submitApplication']);
        });
    });
    Route::post('/logout', [AuthController::class, 'logout']);
});

Route::get('/admin/{any?}', function () {
    return view('welcome');
})->where('any', '.*');

Route::get('/partner/{any?}', function () {
    return view('welcome');
})->where('any', '.*');
