<?php

declare(strict_types=1);

use App\Livewire\Admissions\ApplyForm;
use Illuminate\Support\Facades\Route;

// Public pages (roadmap 8.5): no login. The admission form limits submissions per IP itself.
Route::livewire('/apply', ApplyForm::class)->middleware('throttle:60,1')->name('admissions.apply');
