<?php

declare(strict_types=1);

use App\Http\Controllers\Exams\VerifyCertificateController;
use App\Http\Controllers\Exams\VerifyHallTicketController;
use App\Http\Controllers\Exams\VerifyResultController;
use App\Http\Controllers\Fees\RazorpayWebhookController;
use App\Http\Controllers\Fees\VerifyReceiptController;
use App\Livewire\Admissions\ApplyForm;
use Illuminate\Support\Facades\Route;

// Public pages (roadmap 8.5): no login. The admission form limits submissions per IP itself.
Route::livewire('/apply', ApplyForm::class)->middleware('throttle:60,1')->name('admissions.apply');

// Receipt QR code target: signed link (ids cannot be guessed), shows a masked summary.
Route::get('/receipts/{receipt}/verify', VerifyReceiptController::class)->whereNumber('receipt')
    ->middleware(['signed', 'throttle:60,1'])->name('receipts.verify');

// Public verification endpoints (HMAC-signed token).
Route::get('/verify/result/{token}', VerifyResultController::class)
    ->middleware('throttle:60,1')->name('verify.result');
Route::get('/verify/certificate/{token}', VerifyCertificateController::class)
    ->middleware('throttle:60,1')->name('verify.certificate');
Route::get('/verify/hall-ticket/{token}', VerifyHallTicketController::class)
    ->middleware('throttle:60,1')->name('verify.hall-ticket');

// Razorpay webhook: no session or CSRF (excluded in bootstrap/app.php); the signature is checked instead.
Route::post('/webhooks/razorpay', RazorpayWebhookController::class)->middleware('throttle:120,1')->name('webhooks.razorpay');
