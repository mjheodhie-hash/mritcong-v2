<?php

use App\Http\Controllers\PublicHomeController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', PublicHomeController::class)->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->middleware('can:mritcong.workspace')->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/personnel-privacy.php';
require __DIR__.'/congress-editions.php';
require __DIR__.'/committee-invitations.php';
require __DIR__.'/personnel-management.php';

require __DIR__.'/participant-registration.php';
