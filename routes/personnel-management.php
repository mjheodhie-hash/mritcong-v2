<?php

use App\Http\Controllers\Admin\PersonnelManagementController;
use App\Services\PersonnelManagement;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:mritcong.admin'])->prefix('admin/personnel')->name('admin.personnel.')->group(function () {
    Route::get('/', [PersonnelManagementController::class, 'index'])->name('index');
    Route::post('/{personnel}/transfer-administrator', [PersonnelManagementController::class, 'transfer'])->whereNumber('personnel')->middleware('throttle:3,1')->name('transfer');
    Route::post('/{personnel}/{action}', [PersonnelManagementController::class, 'change'])->whereNumber('personnel')
        ->whereIn('action', PersonnelManagement::ACTIONS)->middleware('throttle:6,1')->name('change');
});
