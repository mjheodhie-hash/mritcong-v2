<?php

use App\Http\Controllers\Admin\CongressEditionController;
use App\Http\Controllers\Admin\EditionSettingsController;
use App\Http\Controllers\Admin\EditionPaymentMethodController;
use App\Http\Controllers\Admin\EditionProgramController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:mritcong.admin'])->prefix('admin/congress-editions')->name('admin.editions.')->group(function () {
    Route::get('/{edition}/competitions', [\App\Http\Controllers\CompetitionController::class, 'index'])->whereNumber('edition');
    Route::post('/{edition}/competitions/publish', [\App\Http\Controllers\CompetitionController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1');
    Route::get('/{edition}/appearance', [\App\Http\Controllers\Admin\SystemCustomizationController::class, 'index'])->whereNumber('edition');
    Route::post('/{edition}/appearance', [\App\Http\Controllers\Admin\SystemCustomizationController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1');
    Route::get('/{edition}/evaluation', [\App\Http\Controllers\EvaluationController::class, 'index'])->whereNumber('edition');
    Route::post('/{edition}/evaluation/publish', [\App\Http\Controllers\EvaluationController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1');
    Route::get('/{edition}/certificates', [\App\Http\Controllers\CertificateController::class, 'index'])->whereNumber('edition');
    Route::get('/{edition}/certificates/artwork', [\App\Http\Controllers\CertificateController::class, 'publishedArtwork'])->whereNumber('edition');
    Route::post('/{edition}/certificates/preview-artwork', [\App\Http\Controllers\CertificateController::class, 'previewArtwork'])->whereNumber('edition')->middleware('throttle:12,1');
    Route::post('/{edition}/certificates/publish', [\App\Http\Controllers\CertificateController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1');
    Route::get('/{edition}/program', [EditionProgramController::class, 'show'])->whereNumber('edition')->name('program.show');
    Route::post('/{edition}/program/institutions/{institution}/approve', [EditionProgramController::class, 'approveInstitution'])->whereNumber(['edition','institution'])->middleware('throttle:12,1')->name('program.institutions.approve');
    Route::put('/{edition}/program/institutions', [EditionProgramController::class, 'institutions'])->whereNumber('edition')->middleware('throttle:12,1')->name('program.institutions');
    Route::post('/{edition}/program/schedule', [EditionProgramController::class, 'storeSchedule'])->whereNumber('edition')->middleware('throttle:12,1')->name('program.schedule.store');
    Route::patch('/{edition}/program/schedule/{item}', [EditionProgramController::class, 'updateSchedule'])->whereNumber(['edition','item'])->middleware('throttle:12,1')->name('program.schedule.update');
    Route::delete('/{edition}/program/schedule/{item}', [EditionProgramController::class, 'deleteSchedule'])->whereNumber(['edition','item'])->middleware('throttle:12,1')->name('program.schedule.delete');
    Route::get('/{edition}/payment-methods', [EditionPaymentMethodController::class, 'show'])->whereNumber('edition')->name('payment-methods.show');
    Route::post('/{edition}/payment-methods', [EditionPaymentMethodController::class, 'store'])->whereNumber('edition')->middleware('throttle:12,1')->name('payment-methods.store');
    Route::post('/{edition}/payment-methods/reorder', [EditionPaymentMethodController::class, 'reorder'])->whereNumber('edition')->middleware('throttle:12,1')->name('payment-methods.reorder');
    Route::post('/{edition}/payment-methods/{method}', [EditionPaymentMethodController::class, 'update'])->whereNumber(['edition','method'])->middleware('throttle:12,1')->name('payment-methods.update');
    Route::delete('/{edition}/payment-methods/{method}', [EditionPaymentMethodController::class, 'remove'])->whereNumber(['edition','method'])->middleware('throttle:12,1')->name('payment-methods.remove');
    Route::get('/{edition}/payment-methods/{method}/qr', [EditionPaymentMethodController::class, 'qr'])->whereNumber(['edition','method'])->name('payment-methods.qr');
    Route::get('/{edition}/settings', [EditionSettingsController::class, 'show'])->whereNumber('edition')->name('settings.show');
    Route::put('/{edition}/settings', [EditionSettingsController::class, 'save'])->whereNumber('edition')->name('settings.save');
    Route::post('/{edition}/settings/publish', [EditionSettingsController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1')->name('settings.publish');
    Route::get('/', [CongressEditionController::class, 'index'])->name('index');
    Route::post('/', [CongressEditionController::class, 'store'])->name('store');
    Route::patch('/{edition}/details', [CongressEditionController::class, 'updateDetails'])->whereNumber('edition')->middleware('throttle:6,1')->name('details.update');
    Route::patch('/{edition}', [CongressEditionController::class, 'update'])->whereNumber('edition')->name('update');
    Route::post('/{edition}/publish', [CongressEditionController::class, 'publish'])->whereNumber('edition')->middleware('throttle:6,1')->name('publish');
    Route::post('/{edition}/archive', [CongressEditionController::class, 'archive'])->whereNumber('edition')->middleware('throttle:6,1')->name('archive');
});
