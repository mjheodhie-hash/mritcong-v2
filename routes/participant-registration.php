<?php

use App\Http\Controllers\IndividualRegistrationController;
use App\Http\Controllers\RegistrationReviewController;
use App\Http\Controllers\Admin\ParticipantPrivacyController;
use Illuminate\Support\Facades\Route;

Route::prefix('register/{kind}/email')->where(['kind'=>'individual|bulk|competition'])->group(function(){
    Route::get('/',[\App\Http\Controllers\RegistrationEmailController::class,'show'])->middleware('throttle:30,1,registration-email-show:')->block(60,10);
    Route::post('/request',[\App\Http\Controllers\RegistrationEmailController::class,'requestCode'])->middleware('throttle:5,1,registration-email-request:')->block(60,10);
    Route::post('/verify',[\App\Http\Controllers\RegistrationEmailController::class,'verify'])->middleware('throttle:10,1,registration-email-verify:')->block(60,10);
});

Route::prefix('register/individual')->name('individual.')->group(function(){
    Route::get('/',[IndividualRegistrationController::class,'show'])->name('show')->block(60,10);
    Route::post('/acknowledge',[IndividualRegistrationController::class,'acknowledge'])->middleware('throttle:15,1')->name('acknowledge')->block(60,10);
    Route::post('/',[IndividualRegistrationController::class,'store'])->middleware('throttle:8,1')->name('store')->block(60,10);
    Route::post('/restart',[IndividualRegistrationController::class,'restart'])->name('restart')->block(60,10);
    Route::get('/qr/{method}',[IndividualRegistrationController::class,'qr'])->whereNumber('method')->middleware('throttle:30,1')->name('qr')->block(60,10);
});
Route::middleware(['auth','verified','can:mritcong.workspace'])->prefix('manage/registrations/internal-individual')->name('internal-individual.')->group(function(){
    Route::get('/',[IndividualRegistrationController::class,'show'])->name('show')->block(60,10);
    Route::post('/acknowledge',[IndividualRegistrationController::class,'acknowledge'])->middleware('throttle:15,1,internal-ack:')->name('acknowledge')->block(60,10);
    Route::post('/',[IndividualRegistrationController::class,'store'])->middleware('throttle:8,1,internal-store:')->name('store')->block(60,10);
    Route::post('/restart',[IndividualRegistrationController::class,'restart'])->name('restart')->block(60,10);
    Route::get('/qr/{method}',[IndividualRegistrationController::class,'qr'])->whereNumber('method')->middleware('throttle:30,1,internal-qr:')->name('qr')->block(60,10);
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

Route::match(['get','post'],'/certificate/verify',[\App\Http\Controllers\CertificateController::class,'verify'])
    ->middleware('throttle:20,1,certificate-verify:');

Route::get('/certificate/download',[\App\Http\Controllers\CertificateController::class,'personal'])
    ->middleware('throttle:20,1,certificate-personal:')->block(60,10);

Route::middleware(['auth','verified','can:mritcong.workspace'])
    ->prefix('manage/certificates')
    ->group(function(){

    Route::get('/',[\App\Http\Controllers\CertificateController::class,'index']);

    Route::post('/preview-artwork',[\App\Http\Controllers\CertificateController::class,'previewArtwork'])->middleware(['can:mritcong.admin','throttle:12,1,certificate-preview:']);

    Route::post('/publish',[\App\Http\Controllers\CertificateController::class,'publish'])
        ->middleware(['can:mritcong.admin','throttle:6,1,certificate-publish:']);

    Route::post('/issue-selected',[\App\Http\Controllers\CertificateController::class,'issueSelected'])->middleware('throttle:6,1,certificate-batch:');

    Route::post('/{participant}/issue',[\App\Http\Controllers\CertificateController::class,'issue'])
        ->whereNumber('participant')
        ->middleware('throttle:30,1,certificate-issue:');

    Route::get('/{certificate}/download',[\App\Http\Controllers\CertificateController::class,'download'])
        ->whereNumber('certificate')
        ->middleware('throttle:30,1,certificate-download:');

    Route::post('/{certificate}/resend',[\App\Http\Controllers\CertificateController::class,'resend'])->whereNumber('certificate')->middleware('throttle:10,1,certificate-resend:');

    Route::post('/{certificate}/revoke',[\App\Http\Controllers\CertificateController::class,'revoke'])
        ->whereNumber('certificate')
        ->middleware(['can:mritcong.admin','throttle:10,1,certificate-revoke:']);
});
Route::get('/evaluation/group/open',[\App\Http\Controllers\EvaluationController::class,'group'])->middleware('throttle:30,1,evaluation-group-view:')->block(60,10);
Route::get('/evaluation/open',[\App\Http\Controllers\EvaluationController::class,'legacy'])->middleware('throttle:30,1,evaluation-link-view:')->block(60,10);
Route::get('/evaluation/group',[\App\Http\Controllers\EvaluationController::class,'group'])->middleware('throttle:30,1,evaluation-group-view:')->block(60,10);
Route::post('/evaluation/group',[\App\Http\Controllers\EvaluationController::class,'groupAccess'])->middleware('throttle:10,1,evaluation-group-access:')->block(60,10);
Route::post('/evaluation/group/exit',[\App\Http\Controllers\EvaluationController::class,'groupExit'])->middleware('throttle:10,1,evaluation-group-exit:')->block(60,10);
Route::get('/evaluation',[\App\Http\Controllers\EvaluationController::class,'show'])->name('evaluation.show')->block(60,10);
Route::post('/evaluation/access',[\App\Http\Controllers\EvaluationController::class,'access'])->middleware('throttle:10,1')->block(60,10);
Route::post('/evaluation/email/request',[\App\Http\Controllers\EvaluationController::class,'requestCode'])->middleware('throttle:5,1,evaluation-email-request:')->block(60,10);
Route::post('/evaluation/email/verify',[\App\Http\Controllers\EvaluationController::class,'verifyCode'])->middleware('throttle:10,1,evaluation-email-verify:')->block(60,10);
Route::post('/evaluation/exit',[\App\Http\Controllers\EvaluationController::class,'exit'])->middleware('throttle:10,1,evaluation-email-exit:')->block(60,10);
Route::post('/evaluation/delivery/request',[\App\Http\Controllers\EvaluationController::class,'requestDeliveryVerification'])->middleware('throttle:5,1,certificate-email-request:')->block(60,10);
Route::post('/evaluation/delivery/correct',[\App\Http\Controllers\EvaluationController::class,'correctDeliveryEmail'])->middleware('throttle:5,1,certificate-email-correct:')->block(60,10);
Route::post('/evaluation/delivery/verify',[\App\Http\Controllers\EvaluationController::class,'verifyDeliveryEmail'])->middleware('throttle:10,1,certificate-email-verify:')->block(60,10);
Route::post('/evaluation/submit',[\App\Http\Controllers\EvaluationController::class,'submit'])->middleware('throttle:10,1,evaluation-submit:')->block(60,10);
Route::middleware(['auth','verified','can:mritcong.workspace'])->group(function(){
    Route::get('/manage/evaluation',[\App\Http\Controllers\EvaluationController::class,'index'])->name('evaluation.index');
    Route::get('/manage/evaluation/share-qr',[\App\Http\Controllers\EvaluationController::class,'shareQr'])->middleware('throttle:30,1,evaluation-share-qr:')->name('evaluation.share-qr');
    Route::get('/manage/attendee-status/export',[\App\Http\Controllers\EvaluationController::class,'attendeeStatus'])->middleware('throttle:15,1,attendee-status-export:')->name('attendee-status.export');
    Route::post('/manage/attendees/{participant}/correct-email',[\App\Http\Controllers\EvaluationController::class,'correctEmail'])->whereNumber('participant')->middleware('throttle:15,1,evaluation-correct-email:');
    Route::post('/manage/attendees/{participant}/correct-profile',[RegistrationReviewController::class,'correctApprovedProfile'])->whereNumber('participant')->middleware('throttle:20,1,attendee-correction:');
    Route::post('/manage/attendees/{participant}/issue-personal-ticket',[RegistrationReviewController::class,'issueMissingPersonalTicket'])->whereNumber('participant')->middleware('throttle:20,1,personal-ticket-issue:');
    Route::post('/manage/attendees/{participant}/bulk-verification-email',[RegistrationReviewController::class,'retryBulkVerification'])->whereNumber('participant')->middleware('throttle:10,1,bulk-member-retry:');
    Route::post('/manage/attendees/{participant}/ticket-email',[RegistrationReviewController::class,'retryTicketEmail'])->whereNumber('participant')->middleware('throttle:10,1,ticket-email:');
    Route::get('/manage/attendee-status',[\App\Http\Controllers\EvaluationController::class,'attendeeStatus'])->name('attendee-status.index');
    Route::post('/manage/evaluation/publish',[\App\Http\Controllers\EvaluationController::class,'publish'])->middleware(['can:mritcong.admin','throttle:6,1']);
    Route::post('/manage/evaluation/{participant}/email',[\App\Http\Controllers\EvaluationController::class,'correctEmail'])->whereNumber('participant')->middleware('throttle:15,1,evaluation-correct-email:');
    Route::post('/manage/evaluation/{participant}/access',[\App\Http\Controllers\EvaluationController::class,'issue'])->whereNumber('participant')->middleware('throttle:30,1');
    Route::get('/manage/reports',[\App\Http\Controllers\CongressReportController::class,'index'])->name('reports.index');
    Route::get('/manage/reports/csv',[\App\Http\Controllers\CongressReportController::class,'csv'])->name('reports.csv');
    Route::get('/manage/reports/xlsx',[\App\Http\Controllers\CongressReportController::class,'xlsx'])->name('reports.xlsx');
    Route::get('/manage/reports/print',[\App\Http\Controllers\CongressReportController::class,'printable'])->name('reports.print');
    Route::post('/manage/attendance/manual-search',[\App\Http\Controllers\AttendanceController::class,'manualSearch'])->middleware('throttle:60,1,attendance-manual-search:');
    Route::post('/manage/attendance/manual',[\App\Http\Controllers\AttendanceController::class,'manual'])->middleware('throttle:30,1,attendance-manual:');
    Route::get('/manage/attendees/{participant}/ticket',[\App\Http\Controllers\AttendanceController::class,'personalTicket'])->whereNumber('participant')->middleware('throttle:60,1')->name('attendees.ticket');
    Route::get('/manage/attendance',[\App\Http\Controllers\AttendanceController::class,'index'])->name('attendance.index');
    Route::post('/manage/attendance/group-roster',[\App\Http\Controllers\AttendanceController::class,'groupRoster'])->middleware('throttle:60,1,group-roster:');
    Route::post('/manage/attendance/scan',[\App\Http\Controllers\AttendanceController::class,'scan'])->middleware('throttle:180,1')->name('attendance.scan');
    Route::get('/manage/registrations/{registration}/ticket',[\App\Http\Controllers\AttendanceController::class,'ticket'])->whereNumber('registration')->middleware('throttle:60,1')->name('registrations.ticket');
});

Route::middleware(['auth','verified','can:mritcong.workspace'])->prefix('manage/registrations/internal-bulk')->name('internal-bulk.')->group(function(){
    Route::get('/',[\App\Http\Controllers\BulkRegistrationController::class,'show'])->name('show')->block(60,10);
    Route::post('/acknowledge',[\App\Http\Controllers\BulkRegistrationController::class,'acknowledge'])->middleware('throttle:10,1,internal-bulk-agree:')->name('acknowledge')->block(60,10);
    Route::post('/preview',[\App\Http\Controllers\BulkRegistrationController::class,'preview'])->middleware('throttle:20,1,internal-bulk-preview:')->name('preview')->block(60,10);
    Route::post('/',[\App\Http\Controllers\BulkRegistrationController::class,'store'])->middleware('throttle:10,1,internal-bulk-submit:')->name('store')->block(60,10);
    Route::post('/restart',[\App\Http\Controllers\BulkRegistrationController::class,'restart'])->middleware('throttle:10,1,internal-bulk-restart:')->name('restart')->block(60,10);
    Route::get('/payment-qr/{method}',[\App\Http\Controllers\BulkRegistrationController::class,'qr'])->whereNumber('method')->middleware('throttle:30,1,internal-bulk-qr:')->name('qr')->block(60,10);
});

Route::prefix('register/bulk')->group(function(){
    Route::get('/member-verification',[\App\Http\Controllers\BulkMemberVerificationController::class,'show'])->middleware('throttle:30,1,bulk-member-page:');
    Route::post('/member-verification',[\App\Http\Controllers\BulkMemberVerificationController::class,'verify'])->middleware('throttle:12,1,bulk-member-verify:')->block(60,10);
    Route::get('/',[\App\Http\Controllers\BulkRegistrationController::class,'show'])->block(60,10);
    Route::post('/acknowledge',[\App\Http\Controllers\BulkRegistrationController::class,'acknowledge'])->middleware('throttle:10,1,bulk-agree:')->block(60,10);
    Route::post('/preview',[\App\Http\Controllers\BulkRegistrationController::class,'preview'])->middleware('throttle:20,1,bulk-preview:')->block(60,10);
    Route::post('/',[\App\Http\Controllers\BulkRegistrationController::class,'store'])->middleware('throttle:10,1,bulk-submit:')->block(60,10);
    Route::post('/restart',[\App\Http\Controllers\BulkRegistrationController::class,'restart'])->middleware('throttle:10,1,bulk-restart:')->block(60,10);
    Route::get('/template/{type}',[\App\Http\Controllers\BulkRegistrationController::class,'template'])->middleware('throttle:30,1,bulk-template:');
    Route::get('/payment-qr/{method}',[\App\Http\Controllers\BulkRegistrationController::class,'qr'])->whereNumber('method')->middleware('throttle:30,1,bulk-qr:')->block(60,10);
});
Route::middleware(['auth','verified','can:mritcong.workspace'])->prefix('manage/registrations')->group(function(){
    Route::get('/{registration}/roster',[RegistrationReviewController::class,'roster'])->whereNumber('registration')->middleware('throttle:30,1,bulk-roster:');
    Route::get('/{registration}/participants/{participant}/history',[RegistrationReviewController::class,'correctionHistory'])->whereNumber(['registration','participant'])->middleware('throttle:30,1,participant-history:');
    Route::post('/{registration}/participants/{participant}/correct',[RegistrationReviewController::class,'correctParticipant'])->whereNumber(['registration','participant'])->middleware('throttle:30,1,participant-correct:');
    Route::post('/{registration}/substitute',[RegistrationReviewController::class,'substitute'])->whereNumber('registration')->middleware('throttle:10,1,participant-substitute:');
    Route::get('/{registration}/roster-file',[RegistrationReviewController::class,'rosterFile'])->whereNumber('registration')->middleware('throttle:30,1,bulk-roster-file:');
});

Route::prefix('register/competition')->group(function(){
    Route::get('/',[\App\Http\Controllers\CompetitionController::class,'show'])->block(60,10);
    Route::get('/payment-qr/{method}',[\App\Http\Controllers\CompetitionController::class,'paymentQr'])->whereNumber('method')->middleware('throttle:30,1,competition-payment-qr:')->block(60,10);
    Route::post('/acknowledge',[\App\Http\Controllers\CompetitionController::class,'acknowledge'])->middleware('throttle:15,1,competition-agreement:')->block(60,10);
    Route::post('/',[\App\Http\Controllers\CompetitionController::class,'store'])->middleware('throttle:8,1,competition-submit:')->block(60,10);
    Route::post('/restart',[\App\Http\Controllers\CompetitionController::class,'restart'])->middleware('throttle:15,1,competition-restart:')->block(60,10);
});
Route::middleware(['auth','verified','can:mritcong.workspace'])->prefix('manage/competitions')->group(function(){
    Route::get('/',[\App\Http\Controllers\CompetitionController::class,'index']);
    Route::get('/export',[\App\Http\Controllers\CompetitionController::class,'csv'])->middleware('throttle:15,1,competition-export:');
    Route::get('/{entry}/submission/{submission}',[\App\Http\Controllers\CompetitionController::class,'supporting'])->whereNumber(['entry','submission'])->middleware('throttle:60,1,competition-submission:');
    Route::prefix('internal')->group(function(){
        Route::get('/',[\App\Http\Controllers\CompetitionController::class,'show'])->block(60,10);
        Route::get('/payment-qr/{method}',[\App\Http\Controllers\CompetitionController::class,'paymentQr'])->whereNumber('method')->middleware('throttle:30,1,competition-internal-payment-qr:')->block(60,10);
        Route::post('/acknowledge',[\App\Http\Controllers\CompetitionController::class,'acknowledge'])->middleware('throttle:15,1,competition-internal-agreement:')->block(60,10);
        Route::post('/',[\App\Http\Controllers\CompetitionController::class,'store'])->middleware('throttle:8,1,competition-internal-submit:')->block(60,10);
        Route::post('/restart',[\App\Http\Controllers\CompetitionController::class,'restart'])->middleware('throttle:15,1,competition-internal-restart:')->block(60,10);
    });
    Route::post('/publish',[\App\Http\Controllers\CompetitionController::class,'publish'])->middleware(['can:mritcong.admin','throttle:6,1,competition-publish:']);
    Route::get('/{entry}/receipt',[\App\Http\Controllers\CompetitionController::class,'receipt'])->whereNumber('entry')->middleware('throttle:60,1,competition-receipt:');
    Route::post('/{entry}/roster-correction',[\App\Http\Controllers\CompetitionController::class,'correctRoster'])->whereNumber('entry')->middleware('throttle:20,1,competition-roster-correction:');
    Route::post('/{entry}/amendments',[\App\Http\Controllers\CompetitionController::class,'requestAmendment'])->whereNumber('entry')->middleware('throttle:20,1,competition-amendment:');
    Route::post('/{entry}/amendments/{amendment}/decision',[\App\Http\Controllers\CompetitionController::class,'decideAmendment'])->whereNumber('entry')->whereNumber('amendment')->middleware('throttle:30,1,competition-amendment-decision:');
    Route::get('/{entry}/amendments/{amendment}/receipt',[\App\Http\Controllers\CompetitionController::class,'supplementalReceipt'])->whereNumber('entry')->whereNumber('amendment')->middleware('throttle:60,1,competition-amendment-receipt:');
    Route::post('/{entry}/review',[\App\Http\Controllers\CompetitionController::class,'review'])->whereNumber('entry')->middleware('throttle:30,1,competition-review:');
});
