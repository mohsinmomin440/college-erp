<?php

declare(strict_types=1);

use App\Http\Controllers\Notices\NoticeAttachmentController;
use App\Livewire\Notices\NoticeBoard;
use App\Livewire\Notices\NoticeManage;
use App\Livewire\Notices\NoticeShow;
use Illuminate\Support\Facades\Route;

// Notices (Module 12). Specific `/notices/manage` route precedes `/notices/{notice}`.
Route::prefix('notices')->name('notices.')->group(function (): void {
    Route::livewire('/', NoticeBoard::class)->middleware('permission:notices.view')->name('index');
    Route::livewire('/manage', NoticeManage::class)->middleware('permission:notices.manage')->name('manage');
    Route::livewire('/{notice}', NoticeShow::class)->whereNumber('notice')->middleware('permission:notices.view')->name('show');
    Route::get('/{notice}/attachment', NoticeAttachmentController::class)->whereNumber('notice')->middleware('permission:notices.view')->name('attachment');
});
