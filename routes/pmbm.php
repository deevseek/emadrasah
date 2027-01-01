<?php

declare(strict_types=1);

use App\Http\Controllers\Pmbm\AdminApplicantController;
use App\Http\Controllers\Pmbm\PublicRegistrationController;
use App\Http\Controllers\Pmbm\PeriodSettingsController;
use App\Http\Controllers\Pmbm\PaymentController;
use App\Http\Controllers\Pmbm\ProcessController;
use App\Http\Controllers\Pmbm\DocumentController;
use App\Http\Controllers\Pmbm\DashboardController;
use App\Http\Controllers\Api\Mobile\V1\Pmbm\PublicRegistrationController as ApiPublicRegistrationController;
use App\Http\Controllers\Pmbm\ReportController;
use App\Http\Controllers\Pmbm\ApplicantFileController;
use App\Http\Controllers\Pmbm\DraftController;
use Illuminate\Support\Facades\Route;

Route::prefix('pmb')->name('pmbm.')->group(function (): void {
    Route::get('/', [PublicRegistrationController::class, 'index'])->name('index');
    Route::get('/daftar', [PublicRegistrationController::class, 'create'])->name('public.create');
    Route::post('/daftar', [PublicRegistrationController::class, 'store'])->middleware('throttle:5,1')->name('store');
    Route::post('/daftar/draft', [DraftController::class, 'save'])->middleware('throttle:30,1')->name('draft.save');
    Route::get('/status', [PublicRegistrationController::class, 'status'])->middleware('throttle:15,1')->name('status');
    Route::get('/tanda-terima/{number}', [PublicRegistrationController::class, 'receipt'])->middleware('throttle:15,1')->name('receipt');
    Route::get('/tanda-terima-token/{token}', [ApiPublicRegistrationController::class, 'acceptance'])->middleware('throttle:15,1')->name('public.acceptance');
    Route::post('/pembayaran/{applicant}', [PaymentController::class, 'upload'])->middleware('throttle:5,1')->name('payment.upload');
    Route::get('/dokumen/{applicant}/tanda-terima', [DocumentController::class, 'publicReceipt'])->middleware('throttle:15,1')->name('receipt.pdf');
    Route::get('/dokumen/{applicant}/formulir', [DocumentController::class, 'publicApplication'])->middleware('throttle:15,1')->name('application.pdf');
    Route::get('/dokumen/{applicant}/surat-diterima', [DocumentController::class, 'publicAcceptance'])->middleware('throttle:15,1')->name('acceptance.pdf');
    Route::get('/verifikasi/{code}', [DocumentController::class, 'verify'])->middleware('throttle:15,1')->name('verify');
    Route::post('/dokumen/{applicant}/{document}/perbaikan', [ApplicantFileController::class, 'replace'])->middleware('throttle:5,1')->name('document.replace');
});

Route::middleware(['auth', 'active', 'force-password-change'])->prefix('pmbm')->name('pmbm.admin.')->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->middleware('permission:pmbm.dashboard.view')->name('dashboard');
    Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:pmbm.report.view')->name('report.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->middleware('permission:pmbm.report.export')->name('report.export');
    Route::get('/settings', [PeriodSettingsController::class, 'edit'])->middleware('permission:pmbm.settings.view')->name('settings.edit');
    Route::get('/settings/create', [PeriodSettingsController::class, 'create'])->middleware('permission:pmbm.settings.update')->name('settings.create');
    Route::post('/settings', [PeriodSettingsController::class, 'store'])->middleware('permission:pmbm.settings.update')->name('settings.store');
    Route::put('/settings', [PeriodSettingsController::class, 'update'])->middleware('permission:pmbm.settings.update')->name('settings.update');
    Route::put('/settings/fees', [PeriodSettingsController::class, 'saveFees'])->middleware('permission:pmbm.settings.update')->name('settings.fees');
    Route::put('/settings/documents', [PeriodSettingsController::class, 'saveRequirements'])->middleware('permission:pmbm.settings.update')->name('settings.documents');
    Route::post('/settings/documents', [PeriodSettingsController::class, 'addRequirement'])->middleware('permission:pmbm.settings.update')->name('settings.documents.add');
    Route::post('/settings/questions', [PeriodSettingsController::class, 'addQuestion'])->middleware('permission:pmbm.settings.update')->name('settings.questions.add');
    Route::get('/', [AdminApplicantController::class, 'index'])->middleware('permission:pmbm.applicant.view')->name('index');
    Route::get('/create', [AdminApplicantController::class, 'create'])->middleware('permission:pmbm.applicant.create')->name('create');
    Route::post('/', [AdminApplicantController::class, 'store'])->middleware('permission:pmbm.applicant.create')->name('store');
    Route::delete('/bulk-destroy', [AdminApplicantController::class, 'bulkDestroy'])->middleware('permission:pmbm.applicant.delete')->name('bulk-destroy');
    Route::post('/draft', [DraftController::class, 'save'])->middleware('permission:pmbm.applicant.create')->name('draft.save');
    Route::post('/{applicant}/payments', [PaymentController::class, 'record'])->middleware('permission:pmbm.payment.record')->name('payment.record');
    Route::post('/{applicant}/payments/{payment}/verify', [PaymentController::class, 'verify'])->middleware('permission:pmbm.payment.verify')->name('payment.verify');
    Route::get('/{applicant}/payments/{payment}/proof', [PaymentController::class, 'proof'])->middleware('permission:pmbm.payment.view')->name('payment.proof');
    Route::get('/{applicant}/documents/{document}/preview', [ApplicantFileController::class, 'preview'])->middleware('permission:pmbm.document.view')->name('document.preview');
    Route::get('/{applicant}/documents/{document}/download', [ApplicantFileController::class, 'download'])->middleware('permission:pmbm.document.view')->name('document.download');
    Route::post('/{applicant}/fitting/schedule', [ProcessController::class, 'scheduleFitting'])->middleware('permission:pmbm.fitting.manage')->name('fitting.schedule');
    Route::post('/{applicant}/fitting/complete', [ProcessController::class, 'completeFitting'])->middleware('permission:pmbm.fitting.manage')->name('fitting.complete');
    Route::post('/{applicant}/documents/{document}/verify', [ProcessController::class, 'verifyDocument'])->middleware('permission:pmbm.document.verify')->name('document.verify');
    Route::post('/{applicant}/interview/schedule', [ProcessController::class, 'scheduleInterview'])->middleware('permission:pmbm.interview.manage')->name('interview.schedule');
    Route::post('/{applicant}/interview/complete', [ProcessController::class, 'completeInterview'])->middleware('permission:pmbm.interview.manage')->name('interview.complete');
    Route::post('/{applicant}/observation', [ProcessController::class, 'observe'])->middleware('permission:pmbm.observation.manage')->name('observation.store');
    Route::post('/{applicant}/decision', [ProcessController::class, 'decide'])->middleware('permission:pmbm.decision.approve')->name('decision.store');
    Route::post('/{applicant}/enroll', [ProcessController::class, 'enroll'])->middleware('permission:pmbm.enrollment.convert')->name('enroll');
    Route::get('/{applicant}/receipt.pdf', [DocumentController::class, 'adminReceipt'])->middleware('permission:pmbm.document-output.download')->name('receipt.pdf');
    Route::get('/{applicant}/application.pdf', [DocumentController::class, 'adminApplication'])->middleware('permission:pmbm.document-output.download')->name('application.pdf');
    Route::get('/{applicant}/acceptance.pdf', [DocumentController::class, 'adminAcceptance'])->middleware('permission:pmbm.document-output.download')->name('acceptance.pdf');
    Route::get('/{applicant}', [AdminApplicantController::class, 'show'])->middleware('permission:pmbm.applicant.view')->name('show');
});