<?php

use App\Http\Controllers\PublicHomeController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', PublicHomeController::class)->name('home');
Route::get('/brand/current/{kind}', [\App\Http\Controllers\Admin\SystemCustomizationController::class,'currentBrandImage'])->whereIn('kind',['logo','icon'])->name('brand.current');
Route::get('/brand/image/{version}/{kind}/{digest}', [\App\Http\Controllers\Admin\SystemCustomizationController::class,'brandImage'])->whereNumber('version')->whereIn('kind',['logo','banner'])->where('digest','[a-f0-9]{64}')->name('brand.image');
Route::get('/email-logo/{version}/{digest}.png', [\App\Http\Controllers\Admin\SystemCustomizationController::class,'logo'])->whereNumber('version')->where('digest','[a-f0-9]{64}')->middleware('throttle:120,1')->name('email-logo.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->middleware('can:mritcong.workspace')->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/personnel-privacy.php';
require __DIR__.'/congress-editions.php';
require __DIR__.'/committee-invitations.php';
require __DIR__.'/personnel-management.php';

require __DIR__.'/participant-registration.php';

Route::get('/manage/audit-logs', [\App\Http\Controllers\Admin\AuditLogController::class,'committee'])->middleware(['auth','verified','can:mritcong.workspace'])->name('manage.audit-logs');

Route::middleware(['auth','verified','can:mritcong.admin'])->group(function () {
    Route::get('/admin/audit-logs', [\App\Http\Controllers\Admin\AuditLogController::class,'index'])->name('admin.audit-logs');
    Route::get('/admin/system-customization', [\App\Http\Controllers\Admin\SystemCustomizationController::class,'index'])->name('admin.system-customization.index');
    Route::post('/admin/system-customization', [\App\Http\Controllers\Admin\SystemCustomizationController::class,'publish'])->middleware('throttle:6,1')->name('admin.system-customization.publish');
});

Route::prefix('track-registration')->controller(\App\Http\Controllers\RegistrationTrackingController::class)->group(function(){
    Route::get('/','show')->middleware('throttle:30,1,tracking-show:')->name('tracking.show')->block(60,10);
    Route::post('/acknowledge','acknowledge')->middleware('throttle:10,1,tracking-ack:')->block(60,10);
    Route::post('/request','requestCode')->middleware('throttle:5,1,tracking-request:')->block(60,10);
    Route::post('/verify','verifyCode')->middleware('throttle:10,1,tracking-verify:')->block(60,10);
    Route::post('/restart','restart')->middleware('throttle:10,1,tracking-restart:')->block(60,10);
    Route::post('/payment','resubmitPayment')->middleware('throttle:5,1,tracking-payment:')->block(60,10);
});
