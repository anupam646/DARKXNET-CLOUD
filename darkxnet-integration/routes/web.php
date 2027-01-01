<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\IdentityLinkController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'DARKXNET CLOUD integration API',
        'status' => 'ok',
    ]);
});

Route::prefix('api/auth')->group(function (): void {
    Route::get('/csrf', [AuthController::class, 'csrfToken']);
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/password/forgot', [AuthController::class, 'sendPasswordResetLink'])
        ->middleware('throttle:password-reset');
    Route::post('/password/reset', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:password-reset');
    Route::post('/two-factor/challenge', [TwoFactorController::class, 'challenge'])
        ->middleware('throttle:login');

    Route::middleware('auth')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'currentUser']);
        Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');
        Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware(['throttle:6,1'])
            ->name('verification.send');
        Route::patch('/profile', [AuthController::class, 'updateProfile'])
            ->middleware('throttle:account');
        Route::put('/password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:account');
        Route::post('/two-factor/setup', [TwoFactorController::class, 'setup'])
            ->middleware('throttle:account');
        Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])
            ->middleware('throttle:account');
        Route::post('/two-factor/disable', [TwoFactorController::class, 'disable'])
            ->middleware('throttle:account');
    });
});

Route::prefix('api/account')->middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/identity-links', [IdentityLinkController::class, 'index']);
    Route::post('/identity-links', [IdentityLinkController::class, 'store'])
        ->middleware('throttle:account');
    Route::delete('/identity-links/{mappingId}', [IdentityLinkController::class, 'destroy'])
        ->whereNumber('mappingId');
});
