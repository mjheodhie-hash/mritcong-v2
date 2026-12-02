<?php

use App\Http\Controllers\Admin\CommitteeInvitationController;
use App\Http\Controllers\PersonnelActivationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth','verified','can:mritcong.admin'])->prefix('admin/committee-invitations')->name('personnel.invitations.')->group(function () {
    Route::get('/', [CommitteeInvitationController::class,'index'])->name('index');
    Route::post('/', [CommitteeInvitationController::class,'store'])->middleware('throttle:6,1')->name('store');
    Route::post('/{invitation}/revoke', [CommitteeInvitationController::class,'revoke'])->whereNumber('invitation')->middleware('throttle:6,1')->name('revoke');
    Route::post('/{invitation}/resend', [CommitteeInvitationController::class,'resend'])->whereNumber('invitation')->middleware('throttle:6,1')->name('resend');
});
Route::middleware(['guest','throttle:10,1'])->prefix('personnel/invitations')->name('personnel.invitations.')->group(function () {
    Route::get('/{invitation}', [PersonnelActivationController::class,'show'])->whereUuid('invitation')->name('show');
    Route::post('/{invitation}', [PersonnelActivationController::class,'activate'])->whereUuid('invitation')->name('activate');
});
