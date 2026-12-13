<?php

declare(strict_types=1);

use App\Http\Controllers\Account\LocaleController;
use App\Http\Controllers\Auth\InviteController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1')->name('login.store');

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:20,1')->name('two-factor.challenge.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.update');

    // Signed + expiring; signature and single-use token are checked in the controller.
    Route::get('/invite/{user}/{token}', [InviteController::class, 'show'])->whereNumber('user')->name('invite.show');
    Route::post('/invite/{user}/{token}', [InviteController::class, 'store'])->whereNumber('user')->middleware('throttle:10,1')->name('invite.store');
});

Route::post('/locale', LocaleController::class)->name('locale.switch');

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
