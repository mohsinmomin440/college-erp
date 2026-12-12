<?php

declare(strict_types=1);

use App\Http\Controllers\Account\PasswordController;
use App\Http\Controllers\Account\RoleSwitchController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Livewire\Account\NotificationPreferences;
use Illuminate\Support\Facades\Route;

Route::prefix('account')->name('account.')->group(function (): void {
    Route::view('/security', 'account.security')->name('security');
    Route::livewire('/notifications/preferences', NotificationPreferences::class)->name('notifications.preferences');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
    Route::get('/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
    Route::post('/two-factor', [TwoFactorController::class, 'store'])->middleware('throttle:10,1')->name('two-factor.store');
    Route::delete('/two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');
    Route::post('/role', RoleSwitchController::class)->name('role.switch');
});
