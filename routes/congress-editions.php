<?php

use App\Http\Controllers\Admin\CongressEditionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:mritcong.admin'])->prefix('admin/congress-editions')->name('admin.editions.')->group(function () {
    Route::get('/', [CongressEditionController::class, 'index'])->name('index');
    Route::post('/', [CongressEditionController::class, 'store'])->name('store');
    Route::patch('/{edition}', [CongressEditionController::class, 'update'])->whereNumber('edition')->name('update');
    Route::post('/{edition}/publish', [CongressEditionController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1')->name('publish');
    Route::post('/{edition}/archive', [CongressEditionController::class, 'archive'])->whereNumber('edition')->middleware('throttle:6,1')->name('archive');
});
