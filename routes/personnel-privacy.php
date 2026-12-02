<?php

use App\Http\Controllers\PersonnelPrivacyController;
use Illuminate\Support\Facades\Route;

Route::get('/personnel/privacy', [PersonnelPrivacyController::class, 'show'])->name('personnel.privacy.show');
Route::post('/personnel/privacy', [PersonnelPrivacyController::class, 'store'])->middleware('throttle:20,1')->name('personnel.privacy.store');
