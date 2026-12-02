<?php

use App\Http\Controllers\Admin\CongressEditionController;
use App\Http\Controllers\Admin\EditionSettingsController;
use App\Http\Controllers\Admin\EditionPaymentMethodController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:mritcong.admin'])->prefix('admin/congress-editions')->name('admin.editions.')->group(function () {
    Route::get('/{edition}/payment-methods', [EditionPaymentMethodController::class, 'show'])->whereNumber('edition')->name('payment-methods.show');
    Route::post('/{edition}/payment-methods', [EditionPaymentMethodController::class, 'store'])->whereNumber('edition')->middleware('throttle:12,1')->name('payment-methods.store');
    Route::post('/{edition}/payment-methods/{method}', [EditionPaymentMethodController::class, 'update'])->whereNumber(['edition','method'])->middleware('throttle:12,1')->name('payment-methods.update');
    Route::get('/{edition}/payment-methods/{method}/qr', [EditionPaymentMethodController::class, 'qr'])->whereNumber(['edition','method'])->name('payment-methods.qr');
    Route::get('/{edition}/settings', [EditionSettingsController::class, 'show'])->whereNumber('edition')->name('settings.show');
    Route::put('/{edition}/settings', [EditionSettingsController::class, 'save'])->whereNumber('edition')->name('settings.save');
    Route::post('/{edition}/settings/publish', [EditionSettingsController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1')->name('settings.publish');
    Route::get('/', [CongressEditionController::class, 'index'])->name('index');
    Route::post('/', [CongressEditionController::class, 'store'])->name('store');
    Route::patch('/{edition}', [CongressEditionController::class, 'update'])->whereNumber('edition')->name('update');
    Route::post('/{edition}/publish', [CongressEditionController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1')->name('publish');
    Route::post('/{edition}/archive', [CongressEditionController::class, 'archive'])->whereNumber('edition')->middleware('throttle:6,1')->name('archive');
});
