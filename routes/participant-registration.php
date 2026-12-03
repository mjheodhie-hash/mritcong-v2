<?php

use App\Http\Controllers\IndividualRegistrationController;
use App\Http\Controllers\RegistrationReviewController;
use App\Http\Controllers\Admin\ParticipantPrivacyController;
use Illuminate\Support\Facades\Route;

Route::prefix('register/individual')->name('individual.')->group(function(){
    Route::get('/',[IndividualRegistrationController::class,'show'])->name('show');
    Route::post('/acknowledge',[IndividualRegistrationController::class,'acknowledge'])->middleware('throttle:15,1')->name('acknowledge');
    Route::post('/',[IndividualRegistrationController::class,'store'])->middleware('throttle:8,1')->name('store');
    Route::post('/restart',[IndividualRegistrationController::class,'restart'])->name('restart');
    Route::get('/qr/{method}',[IndividualRegistrationController::class,'qr'])->whereNumber('method')->middleware('throttle:30,1')->name('qr');
});
Route::middleware(['auth','verified','can:mritcong.workspace'])->prefix('manage/registrations')->group(function(){
    Route::get('/',[RegistrationReviewController::class,'index'])->name('registrations.index');
    Route::get('/{registration}/receipt/{file}',[RegistrationReviewController::class,'receipt'])->whereNumber(['registration','file'])->name('registrations.receipt');
    Route::post('/{registration}/review',[RegistrationReviewController::class,'review'])->whereNumber('registration')->middleware('throttle:30,1')->name('registrations.review');
});
Route::middleware(['auth','verified','can:mritcong.admin'])->prefix('admin/registration-privacy')->group(function(){
    Route::get('/',[ParticipantPrivacyController::class,'index'])->name('registration-privacy.index');
    Route::post('/',[ParticipantPrivacyController::class,'publish'])->middleware('throttle:6,1')->name('registration-privacy.publish');
});

Route::middleware(['auth','verified','can:mritcong.workspace'])->group(function(){
    Route::get('/manage/attendance',[\App\Http\Controllers\AttendanceController::class,'index'])->name('attendance.index');
    Route::post('/manage/attendance/scan',[\App\Http\Controllers\AttendanceController::class,'scan'])->middleware('throttle:180,1')->name('attendance.scan');
    Route::get('/manage/registrations/{registration}/ticket',[\App\Http\Controllers\AttendanceController::class,'ticket'])->whereNumber('registration')->middleware('throttle:60,1')->name('registrations.ticket');
});
