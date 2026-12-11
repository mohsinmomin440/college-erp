<?php

declare(strict_types=1);

use App\Http\Controllers\Fees\FeesHomeController;
use App\Http\Controllers\Fees\PaymentCallbackController;
use App\Http\Controllers\Fees\ReceiptController;
use App\Livewire\Fees\FeeApprovals;
use App\Livewire\Fees\FeeHeadIndex;
use App\Livewire\Fees\FeeReports;
use App\Livewire\Fees\FeeStructureEditor;
use App\Livewire\Fees\FeeStructureIndex;
use App\Livewire\Fees\InvoiceIndex;
use App\Livewire\Fees\PayOnline;
use App\Livewire\Fees\StudentLedger;
use Illuminate\Support\Facades\Route;

// Fees (Module 9). Per-student access is checked again in each page (FeePolicy + Student::visibleTo).
Route::prefix('fees')->name('fees.')->middleware('permission:fees.view|fees.structure.view|fees.structure.manage')->group(function (): void {
    Route::get('/', FeesHomeController::class)->name('index');
    Route::livewire('/invoices', InvoiceIndex::class)->name('invoices');
    Route::livewire('/heads', FeeHeadIndex::class)->name('heads');
    Route::livewire('/structures', FeeStructureIndex::class)->name('structures');
    Route::livewire('/structures/create', FeeStructureEditor::class)->name('structures.create');
    Route::livewire('/structures/{structure}', FeeStructureEditor::class)->whereNumber('structure')->name('structures.edit');
    Route::livewire('/students/{student}', StudentLedger::class)->whereNumber('student')->name('student');
    Route::livewire('/invoices/{invoice}/pay', PayOnline::class)->whereNumber('invoice')->middleware('permission:fees.pay')->name('pay');
    Route::post('/pay/callback', PaymentCallbackController::class)->middleware(['permission:fees.pay', 'throttle:30,1'])->name('pay.callback');
    Route::get('/receipts/{receipt}', ReceiptController::class)->whereNumber('receipt')->name('receipt');
    Route::livewire('/approvals', FeeApprovals::class)->middleware('permission:fees.concession.approve|fees.refund.approve')->name('approvals');
    Route::livewire('/reports', FeeReports::class)->middleware('permission:fees.collect|fees.structure.manage')->name('reports');
});
