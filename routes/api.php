<?php

declare(strict_types=1);

use App\Http\Controllers\Api\BriCallbackController;
use App\Http\Controllers\Api\RfidAttendanceController;
use App\Http\Controllers\Api\RfidDeviceCommandController;
use App\Http\Controllers\EmailService\IncomingEmailController;
use App\Http\Controllers\Api\Mobile\V1\AuthController;
use App\Http\Controllers\Api\Mobile\V1\AttendanceController;
use App\Http\Controllers\Api\Mobile\V1\AcademicReportController;
use App\Http\Controllers\Api\Mobile\V1\AcademicSubjectController;
use App\Http\Controllers\Api\Mobile\V1\ClassroomPromotionController;
use App\Http\Controllers\Api\Mobile\V1\ClassroomController;
use App\Http\Controllers\Api\Mobile\V1\DashboardController;
use App\Http\Controllers\Api\Mobile\V1\LessonScheduleController;
use App\Http\Controllers\Api\Mobile\V1\TeacherConsultationController;
use App\Http\Controllers\Api\Mobile\V1\EmailController;
use App\Http\Controllers\Api\Mobile\V1\ExportController;
use App\Http\Controllers\Api\Mobile\V1\NotificationController;
use App\Http\Controllers\Api\Mobile\V1\TeachingJournalController;
use App\Http\Controllers\Api\Mobile\V1\WebsiteAdminController;
use App\Http\Controllers\Api\Mobile\V1\WebsitePublicController;
use App\Http\Controllers\Api\Mobile\V1\Finance\FeeTypeController as MobileFeeTypeController;
use App\Http\Controllers\Api\Mobile\V1\Finance\InvoiceController as MobileInvoiceController;
use App\Http\Controllers\Api\Mobile\V1\Finance\PaymentController as MobilePaymentController;
use App\Http\Controllers\Api\Mobile\V1\Finance\ReconciliationController as MobileReconciliationController;
use App\Http\Controllers\Api\Mobile\V1\Finance\ReportController as MobileReportController;
use App\Http\Controllers\Api\Mobile\V1\Finance\SppController as MobileSppController;
use App\Http\Controllers\Api\Mobile\V1\Hrd\AttendanceController as HrdAttendanceController;
use App\Http\Controllers\Api\Mobile\V1\Hrd\CashAdvanceController as HrdCashAdvanceController;
use App\Http\Controllers\Api\Mobile\V1\Hrd\DeviceController as HrdDeviceController;
use App\Http\Controllers\Api\Mobile\V1\Hrd\LeaveController as HrdLeaveController;
use App\Http\Controllers\Api\Mobile\V1\Hrd\PayrollController as HrdPayrollController;
use App\Http\Controllers\Api\Mobile\V1\Hrd\PersonnelController as HrdPersonnelController;
use App\Http\Controllers\Api\Mobile\V1\Hrd\ReportController as HrdReportController;
use App\Http\Controllers\Api\Mobile\V1\GradeController;
use App\Http\Controllers\Api\Mobile\V1\MenuController;
use App\Http\Controllers\Api\Mobile\V1\ParentPortalController;
use App\Http\Controllers\Api\Mobile\V1\Pmbm\AdminApplicantController as PmbmAdminApplicantController;
use App\Http\Controllers\Api\Mobile\V1\Pmbm\AdminReportController as PmbmAdminReportController;
use App\Http\Controllers\Api\Mobile\V1\Pmbm\AdminSettingsController as PmbmAdminSettingsController;
use App\Http\Controllers\Api\Mobile\V1\Pmbm\PublicPaymentController as PmbmPublicPaymentController;
use App\Http\Controllers\Api\Mobile\V1\Pmbm\PublicRegistrationController as PmbmPublicRegistrationController;
use App\Http\Controllers\Api\Mobile\V1\ProfileController;
use App\Http\Controllers\Api\Mobile\V1\SchoolController;
use App\Http\Controllers\Api\Mobile\V1\StudentController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/email/incoming', [IncomingEmailController::class, 'store'])
    ->middleware('email.incoming')
    ->name('api.email.incoming');
Route::prefix('bri/snap-bi')->middleware(['bri.callback','throttle:60,1'])->group(function (): void {
    Route::post('briva/inquiry', [BriCallbackController::class, 'inquiry'])->name('api.bri.briva.inquiry');
    Route::post('briva/payment', [BriCallbackController::class, 'brivaPayment'])->name('api.bri.briva.payment');
    Route::post('qris/payment', [BriCallbackController::class, 'qrisPayment'])->name('api.bri.qris.payment');
});
Route::post('/rfid/attendance', RfidAttendanceController::class)
    ->middleware(['rfid.attendance.diagnostics', 'rfid.device', 'throttle:rfid-attendance'])
    ->name('api.rfid.attendance');
Route::middleware(['rfid.device','throttle:rfid-device'])->prefix('rfid/device')->group(function():void{Route::post('/heartbeat',[RfidDeviceCommandController::class,'heartbeat']);Route::get('/command',[RfidDeviceCommandController::class,'next']);Route::post('/command/{command}/complete',[RfidDeviceCommandController::class,'complete']);Route::post('/command/{command}/fail',[RfidDeviceCommandController::class,'fail']);});

Route::prefix('v1/mobile')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');

    Route::middleware(['auth:sanctum', 'mobile.active'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
        Route::post('/auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:10,1');
        Route::put('/auth/password', [AuthController::class, 'updatePassword']);

        Route::get('/profile', [ProfileController::class, '__invoke']);
        Route::put('/profile', [ProfileController::class, 'update']);
        Route::get('/menu', [MenuController::class, 'index']);
        Route::get('/dashboard', [DashboardController::class, 'show']);
        Route::get('/school-profile', [SchoolController::class, 'profile']);
        Route::get('/academic-years', [SchoolController::class, 'academicYears']);
        Route::get('/academic-years/{academicYear}/semesters', [SchoolController::class, 'semesters']);
        Route::get('/periods/active', [SchoolController::class, 'activePeriod']);

        Route::get('/students', [StudentController::class, 'index'])->middleware('permission:students.view');
        Route::get('/students/{id}', [StudentController::class, 'show'])->middleware('permission:students.view');
        Route::post('/students', [StudentController::class, 'store'])->middleware('permission:students.create');
        Route::put('/students/{id}', [StudentController::class, 'update'])->middleware('permission:students.update');
        Route::patch('/students/{id}/status', [StudentController::class, 'changeStatus'])->middleware('permission:students.change-status');

        Route::get('/classes', [ClassroomController::class, 'index'])->middleware('permission:classrooms.view');
        Route::get('/classes/{id}', [ClassroomController::class, 'show'])->middleware('permission:classrooms.view');
        Route::post('/classes', [ClassroomController::class, 'store'])->middleware('permission:classrooms.create');
        Route::put('/classes/{id}', [ClassroomController::class, 'update'])->middleware('permission:classrooms.update');
        Route::post('/classes/{id}/members', [ClassroomController::class, 'syncMember'])->middleware('permission:classrooms.manage-students');
        Route::delete('/classes/{id}/members/{studentId}', [ClassroomController::class, 'destroyMember'])->middleware('permission:classrooms.manage-students');

        Route::get('/attendance', [AttendanceController::class, 'index'])->middleware('permission:academic-attendance.view');
        Route::post('/attendance', [AttendanceController::class, 'store'])->middleware('permission:academic-attendance.manage');
        Route::post('/attendance/scan', [AttendanceController::class, 'scan'])->middleware('permission:academic-attendance.manage');

        Route::get('/grades', [GradeController::class, 'index'])->middleware('permission:academic-grades.view');
        Route::post('/grades', [GradeController::class, 'store'])->middleware('permission:academic-grades.manage');

        Route::get('/academic-subjects', [AcademicSubjectController::class, 'index'])->middleware('permission:academic-subjects.view');
        Route::get('/academic-subjects/{subject}', [AcademicSubjectController::class, 'show'])->middleware('permission:academic-subjects.view');
        Route::post('/academic-subjects', [AcademicSubjectController::class, 'store'])->middleware(['permission:academic-subjects.manage', 'throttle:10,1']);
        Route::put('/academic-subjects/{subject}', [AcademicSubjectController::class, 'update'])->middleware('permission:academic-subjects.manage');
        Route::patch('/academic-subjects/{subject}/deactivate', [AcademicSubjectController::class, 'deactivate'])->middleware(['permission:academic-subjects.manage', 'throttle:10,1']);

        Route::get('/schedules', [LessonScheduleController::class, 'index'])->middleware('permission:lesson-schedules.view');
        Route::get('/schedules/today', [LessonScheduleController::class, 'today'])->middleware('permission:lesson-schedules.view');
        Route::post('/schedules', [LessonScheduleController::class, 'store'])->middleware(['permission:lesson-schedules.manage', 'throttle:10,1']);
        Route::patch('/schedules/{lessonSchedule}/deactivate', [LessonScheduleController::class, 'deactivate'])->middleware(['permission:lesson-schedules.manage', 'throttle:10,1']);

        Route::get('/teaching-journals', [TeachingJournalController::class, 'index'])->middleware('permission:teaching-journals.view');
        Route::get('/teaching-journals/{teaching_journal}', [TeachingJournalController::class, 'show'])->middleware('permission:teaching-journals.view');
        Route::post('/teaching-journals', [TeachingJournalController::class, 'store'])->middleware(['permission:teaching-journals.manage', 'throttle:10,1']);
        Route::put('/teaching-journals/{teaching_journal}', [TeachingJournalController::class, 'update'])->middleware(['permission:teaching-journals.manage', 'throttle:10,1']);
        Route::post('/teaching-journals/{teaching_journal}/attachments', [TeachingJournalController::class, 'attach'])->middleware(['permission:teaching-journals.manage', 'throttle:20,1']);
        Route::get('/teaching-journals/{teaching_journal}/attachments/{attachment}/download', [TeachingJournalController::class, 'downloadAttachment'])
            ->middleware('permission:teaching-journals.view')
            ->name('mobile.teaching-journals.attachments.download');
        Route::delete('/teaching-journals/{teaching_journal}', [TeachingJournalController::class, 'destroy'])->middleware(['permission:teaching-journals.manage', 'throttle:10,1']);

        Route::get('/academic/reports', [AcademicReportController::class, 'index'])->middleware('permission:academic-reports.view');
        Route::get('/academic/reports/export', [AcademicReportController::class, 'exportCsv'])->middleware('permission:academic-reports.view');
        Route::get('/academic/reports/export/attendance', [AcademicReportController::class, 'exportAttendanceXlsx'])->middleware('permission:academic-reports.view');
        Route::get('/academic/reports/export/journals/{format}', [AcademicReportController::class, 'exportJournals'])
            ->whereIn('format', ['pdf', 'docx'])
            ->middleware('permission:academic-reports.view');

        Route::get('/consultations', [TeacherConsultationController::class, 'index'])->middleware('permission:consultations.reply');
        Route::get('/consultations/{consultation}', [TeacherConsultationController::class, 'show'])->middleware('permission:consultations.reply');
        Route::post('/consultations/{consultation}/messages', [TeacherConsultationController::class, 'store'])
            ->middleware(['permission:consultations.reply', 'throttle:30,1']);
        Route::get('/consultations/{consultation}/messages', [TeacherConsultationController::class, 'messages'])
            ->middleware('permission:consultations.reply');

        Route::get('/promotions', [ClassroomPromotionController::class, 'index'])->middleware('permission:classrooms.promote');
        Route::post('/promotions/preview', [ClassroomPromotionController::class, 'preview'])
            ->middleware(['permission:classrooms.promote', 'throttle:10,1']);
        Route::get('/promotions/{batch}', [ClassroomPromotionController::class, 'show'])->middleware('permission:classrooms.promote');
        Route::post('/promotions/{batch}/process', [ClassroomPromotionController::class, 'process'])
            ->middleware(['permission:classrooms.promote', 'throttle:10,1']);

        Route::prefix('finance')->group(function (): void {
            Route::get('/fee-types', [MobileFeeTypeController::class, 'index'])->middleware('permission:finance.fee-type.manage');
            Route::post('/fee-types', [MobileFeeTypeController::class, 'store'])->middleware(['permission:finance.fee-type.manage', 'throttle:10,1']);
            Route::get('/fee-types/{feeType}', [MobileFeeTypeController::class, 'show'])->middleware('permission:finance.fee-type.manage');
            Route::put('/fee-types/{feeType}', [MobileFeeTypeController::class, 'update'])->middleware('permission:finance.fee-type.manage');
            Route::patch('/fee-types/{feeType}/toggle', [MobileFeeTypeController::class, 'toggle'])->middleware('permission:finance.fee-type.manage');

            Route::get('/spp/preview', [MobileSppController::class, 'preview'])->middleware('permission:finance.invoice.create');
            Route::post('/spp/preview', [MobileSppController::class, 'preview'])->middleware('permission:finance.invoice.create');
            Route::post('/spp/generate', [MobileSppController::class, 'generate'])->middleware(['permission:finance.invoice.create', 'throttle:5,1']);

            Route::get('/invoices', [MobileInvoiceController::class, 'index'])->middleware('permission:finance.invoice.view');
            Route::get('/invoices/{invoice}', [MobileInvoiceController::class, 'show'])->middleware('permission:finance.invoice.view');

            Route::get('/payments', [MobilePaymentController::class, 'index'])->middleware('permission:finance.payment.view');
            Route::get('/payments/{payment}', [MobilePaymentController::class, 'show'])->middleware('permission:finance.payment.view');
            Route::post('/payments', [MobilePaymentController::class, 'store'])->middleware(['permission:finance.payment.create-manual', 'throttle:10,1']);

            Route::get('/bri/reconciliation', [MobileReconciliationController::class, 'index'])->middleware('permission:finance.bri.reconcile');
            Route::get('/bri/reconciliation/{transaction}', [MobileReconciliationController::class, 'show'])->middleware('permission:finance.bri.reconcile');
            Route::post('/bri/reconciliation', [MobileReconciliationController::class, 'reconcileByPayload'])->middleware(['permission:finance.bri.reconcile', 'throttle:20,1']);
            Route::post('/bri/reconciliation/{transaction}', [MobileReconciliationController::class, 'reconcile'])->middleware(['permission:finance.bri.reconcile', 'throttle:20,1']);

            Route::get('/reports', [MobileReportController::class, 'index'])->middleware('permission:finance.report.view');
            Route::get('/reports/export', [MobileReportController::class, 'export'])->middleware('permission:finance.report.view');
            Route::get('/reports/export/csv', [MobileReportController::class, 'export'])->middleware('permission:finance.report.view');
        });

        Route::prefix('pmbm')->group(function (): void {
            Route::get('/applicants', [PmbmAdminApplicantController::class, 'index']);
            Route::get('/applicants/{applicant}', [PmbmAdminApplicantController::class, 'show']);
            Route::get('/applicants/{applicant}/workflow', [PmbmAdminApplicantController::class, 'workflow']);
            Route::get('/applicants/{applicant}/history', [PmbmAdminApplicantController::class, 'history']);
            Route::post('/applicants/{applicant}/verify', [PmbmAdminApplicantController::class, 'finalizeVerification']);
            Route::post('/applicants/{applicant}/documents/{document}/verify', [PmbmAdminApplicantController::class, 'verifyDocument']);
            Route::post('/applicants/{applicant}/fitting/schedule', [PmbmAdminApplicantController::class, 'scheduleFitting']);
            Route::post('/applicants/{applicant}/fitting/complete', [PmbmAdminApplicantController::class, 'completeFitting']);
            Route::post('/applicants/{applicant}/interview/schedule', [PmbmAdminApplicantController::class, 'scheduleInterview']);
            Route::post('/applicants/{applicant}/interview/complete', [PmbmAdminApplicantController::class, 'completeInterview']);
            Route::post('/applicants/{applicant}/child-interview/schedule', [PmbmAdminApplicantController::class, 'scheduleChildInterview']);
            Route::post('/applicants/{applicant}/child-interview/complete', [PmbmAdminApplicantController::class, 'completeChildInterview']);
            Route::post('/applicants/{applicant}/observation/schedule', [PmbmAdminApplicantController::class, 'scheduleObservation']);
            Route::post('/applicants/{applicant}/observation/complete', [PmbmAdminApplicantController::class, 'completeObservation']);
            Route::post('/applicants/{applicant}/decision', [PmbmAdminApplicantController::class, 'recommendDecision']);
            Route::post('/applicants/{applicant}/decision/approve', [PmbmAdminApplicantController::class, 'approveDecision']);
            Route::post('/applicants/{applicant}/decision/publish', [PmbmAdminApplicantController::class, 'publishDecision']);
            Route::post('/applicants/{applicant}/waitlist/promote', [PmbmAdminApplicantController::class, 'promoteWaitlist']);
            Route::post('/applicants/{applicant}/enroll', [PmbmAdminApplicantController::class, 'enroll']);
            Route::get('/applicants/{applicant}/payments', [PmbmAdminApplicantController::class, 'payments']);
            Route::post('/applicants/{applicant}/payments', [PmbmAdminApplicantController::class, 'storePayment']);
            Route::post('/applicants/{applicant}/payments/{payment}/verify', [PmbmAdminApplicantController::class, 'verifyPayment']);
            Route::get('/applicants/{applicant}/payments/{payment}/proof', [PmbmAdminApplicantController::class, 'proof']);
            Route::get('/applicants/{applicant}/documents', [PmbmAdminApplicantController::class, 'documents']);
            Route::post('/applicants/{applicant}/documents', [PmbmAdminApplicantController::class, 'uploadDocument']);
            Route::post('/applicants/{applicant}/documents/{document}/replace', [PmbmAdminApplicantController::class, 'replaceDocument']);
            Route::delete('/applicants/{applicant}/documents/{document}', [PmbmAdminApplicantController::class, 'deleteDocument']);
            Route::get('/applicants/{applicant}/documents/{document}/download', [PmbmAdminApplicantController::class, 'downloadDocument']);
            Route::get('/applicants/{applicant}/documents/{document}/preview', [PmbmAdminApplicantController::class, 'previewDocument']);
            Route::get('/reports/summary', [PmbmAdminReportController::class, 'summary']);
            Route::get('/reports', [PmbmAdminReportController::class, 'index']);
            Route::get('/reports/export', [PmbmAdminReportController::class, 'export']);
            Route::get('/settings', [PmbmAdminSettingsController::class, 'index']);
            Route::post('/settings', [PmbmAdminSettingsController::class, 'store']);
            Route::get('/settings/{period}', [PmbmAdminSettingsController::class, 'show']);
            Route::put('/settings/{period}', [PmbmAdminSettingsController::class, 'update']);
            Route::put('/settings/{period}/fees', [PmbmAdminSettingsController::class, 'updateFees']);
            Route::put('/settings/{period}/documents', [PmbmAdminSettingsController::class, 'updateDocuments']);
            Route::post('/settings/{period}/documents', [PmbmAdminSettingsController::class, 'addRequirement']);
            Route::post('/settings/{period}/questions', [PmbmAdminSettingsController::class, 'addQuestion']);
            Route::put('/settings/{period}/schedule', [PmbmAdminSettingsController::class, 'updateSchedule']);
        });

        Route::get('/parent/children', [ParentPortalController::class, 'children'])->middleware('permission:parent.children.view');
        Route::get('/parent/children/{id}', [ParentPortalController::class, 'show'])->middleware('permission:parent.children.view');
        Route::get('/parent/children/{id}/schedule', [ParentPortalController::class, 'schedule'])->middleware('permission:parent.schedule.view');
        Route::get('/parent/children/{id}/attendances', [ParentPortalController::class, 'attendances'])->middleware('permission:parent.attendance.view');
        Route::post('/parent/children/{id}/leave-requests', [ParentPortalController::class, 'storeLeave'])->middleware(['permission:parent.leave.create', 'throttle:10,1']);
        Route::get('/parent/children/{id}/leave-requests', [ParentPortalController::class, 'leaveRequests'])->middleware('permission:parent.leave.view');
        Route::get('/parent/children/{id}/invoices', [ParentPortalController::class, 'invoices'])->middleware('permission:parent.finance.view');
        Route::get('/parent/children/{id}/invoices/{invoiceId}', [ParentPortalController::class, 'showInvoice'])->middleware('permission:parent.finance.view');
        Route::get('/parent/children/{id}/payments', [ParentPortalController::class, 'payments'])->middleware('permission:parent.finance.view');
        Route::get('/parent/children/{id}/payments/{paymentId}/receipt', [ParentPortalController::class, 'receipt'])->middleware('permission:parent.finance.view');
        Route::get('/parent/children/{id}/consultation', [ParentPortalController::class, 'consultation'])->middleware('permission:parent.consultation.use');
        Route::post('/parent/children/{id}/consultation', [ParentPortalController::class, 'storeConsultation'])->middleware(['permission:parent.consultation.use', 'throttle:30,1']);

        Route::prefix('hrd')->group(function (): void {
            Route::get('/personnel', [HrdPersonnelController::class, 'index'])->middleware('permission:personnel.view');
            Route::get('/personnel/me', [HrdPersonnelController::class, 'me']);
            Route::get('/personnel/{personnel}', [HrdPersonnelController::class, 'show'])->middleware('permission:personnel.view');

            Route::get('/attendance/today', [HrdAttendanceController::class, 'today'])->middleware('permission:personnel-attendance.check|personnel-attendance.view');
            Route::get('/attendance', [HrdAttendanceController::class, 'index'])->middleware('permission:personnel-attendance.view|personnel-attendance.view-all');
            Route::get('/attendance/{attendance}', [HrdAttendanceController::class, 'show'])->middleware('permission:personnel-attendance.view|personnel-attendance.view-all');
            Route::post('/attendance/challenge', [HrdAttendanceController::class, 'challenge'])->middleware(['permission:personnel-attendance.check', 'throttle:30,1']);
            Route::post('/attendance/check-in', [HrdAttendanceController::class, 'checkIn'])->middleware(['permission:personnel-attendance.check', 'throttle:30,1']);
            Route::post('/attendance/check-out', [HrdAttendanceController::class, 'checkOut'])->middleware(['permission:personnel-attendance.check', 'throttle:30,1']);
            Route::post('/attendance/face-verify', [HrdAttendanceController::class, 'faceVerify'])->middleware('permission:personnel-attendance.check');

            Route::get('/attendance-devices', [HrdDeviceController::class, 'index'])->middleware('permission:personnel-attendance.manage-devices|personnel-attendance.register-device');
            Route::get('/attendance-devices/mine', [HrdDeviceController::class, 'mine'])->middleware('permission:personnel-attendance.register-device');
            Route::post('/attendance-devices', [HrdDeviceController::class, 'store'])->middleware(['permission:personnel-attendance.register-device', 'throttle:10,1']);
            Route::patch('/attendance-devices/{device}/approve', [HrdDeviceController::class, 'approve'])->middleware('permission:personnel-attendance.manage-devices');
            Route::patch('/attendance-devices/{device}/revoke', [HrdDeviceController::class, 'revoke'])->middleware('permission:personnel-attendance.manage-devices');

            Route::get('/leave', [HrdLeaveController::class, 'index'])->middleware('permission:personnel-leave.view|personnel-leave.view-all');
            Route::post('/leave', [HrdLeaveController::class, 'store'])->middleware(['permission:personnel-leave.request', 'throttle:10,1']);
            Route::get('/leave/{leave}', [HrdLeaveController::class, 'show'])->middleware('permission:personnel-leave.view|personnel-leave.view-all');
            Route::post('/leave/{leave}/approve', [HrdLeaveController::class, 'approve'])->middleware('permission:personnel-leave.approve');
            Route::post('/leave/{leave}/reject', [HrdLeaveController::class, 'reject'])->middleware('permission:personnel-leave.approve');
            Route::post('/leave/{leave}/cancel', [HrdLeaveController::class, 'cancel'])->middleware('throttle:10,1');

            Route::get('/payroll', [HrdPayrollController::class, 'index'])->middleware('permission:personnel-payroll.view|personnel-payroll.view-own');
            Route::post('/payroll', [HrdPayrollController::class, 'store'])->middleware(['permission:personnel-payroll.create', 'throttle:5,1']);
            Route::get('/payroll/batches', [HrdPayrollController::class, 'batches'])->middleware('permission:personnel-payroll.view');
            Route::post('/payroll/batches', [HrdPayrollController::class, 'batchStore'])->middleware(['permission:personnel-payroll.create', 'throttle:10,1']);
            Route::get('/payroll/batches/{batch}', [HrdPayrollController::class, 'batchShow'])->middleware('permission:personnel-payroll.view');
            Route::post('/payroll/batches/{batch}/approve', [HrdPayrollController::class, 'batchApprove'])->middleware('permission:personnel-payroll.approve');
            Route::post('/payroll/batches/{batch}/execute', [HrdPayrollController::class, 'batchExecute'])->middleware('permission:personnel-payroll.disburse');
            Route::get('/payroll/{payroll}', [HrdPayrollController::class, 'show'])->middleware('permission:personnel-payroll.view|personnel-payroll.view-own');

            Route::get('/cash-advance', [HrdCashAdvanceController::class, 'index'])->middleware('permission:personnel-cash-advance.view|personnel-cash-advance.view-own');
            Route::post('/cash-advance', [HrdCashAdvanceController::class, 'store'])->middleware(['permission:personnel-cash-advance.create|personnel-cash-advance.request', 'throttle:10,1']);
            Route::post('/cash-advance/{advance}/approve', [HrdCashAdvanceController::class, 'approve'])->middleware('permission:personnel-cash-advance.approve');
            Route::post('/cash-advance/{advance}/reject', [HrdCashAdvanceController::class, 'reject'])->middleware('permission:personnel-cash-advance.approve');
            Route::post('/cash-advance/{advance}/disburse', [HrdCashAdvanceController::class, 'disburse'])->middleware('permission:personnel-cash-advance.disburse');
            Route::post('/cash-advance/{advance}/payment', [HrdCashAdvanceController::class, 'payment'])->middleware('permission:personnel-cash-advance.payment');

            Route::get('/reports', [HrdReportController::class, 'index'])->middleware('permission:personnel-attendance.report|personnel-payroll.report');
        });

        Route::prefix('website/admin/content/{type}')->group(function (): void {
            Route::get('/', [WebsiteAdminController::class, 'index'])->middleware('permission:website.content.manage');
            Route::post('/', [WebsiteAdminController::class, 'store'])->middleware(['permission:website.content.manage', 'throttle:10,1']);
            Route::get('/{id}', [WebsiteAdminController::class, 'show'])->middleware('permission:website.content.manage');
            Route::put('/{id}', [WebsiteAdminController::class, 'update'])->middleware('permission:website.content.manage');
            Route::delete('/{id}', [WebsiteAdminController::class, 'destroy'])->middleware('permission:website.content.manage');
            Route::post('/{id}/publish', [WebsiteAdminController::class, 'publish'])->middleware(['permission:website.content.manage', 'throttle:10,1']);
            Route::post('/{id}/archive', [WebsiteAdminController::class, 'archive'])->middleware(['permission:website.content.manage', 'throttle:10,1']);
        });
        Route::get('website/admin/settings', [WebsiteAdminController::class, 'settings'])->middleware('permission:website.settings.view');
        Route::put('website/admin/settings', [WebsiteAdminController::class, 'updateSettings'])->middleware(['permission:website.settings.update', 'throttle:10,1']);

        Route::get('email/outgoing', [EmailController::class, 'index'])->middleware('permission:email-service.view');
        Route::get('email/outgoing/{outgoingEmail}', [EmailController::class, 'show'])->middleware('permission:email-service.view');
        Route::get('email/outgoing/{outgoingEmail}/attachments/{attachment}/download', [EmailController::class, 'attachment'])
            ->middleware('permission:email-service.view');
        Route::post('email/outgoing', [EmailController::class, 'store'])->middleware(['permission:email-service.send', 'throttle:10,1']);
        Route::post('email/outgoing/{outgoingEmail}/send', [EmailController::class, 'send'])
            ->middleware(['permission:email-service.send', 'throttle:10,1']);
        Route::post('email/outgoing/{outgoingEmail}/resend', [EmailController::class, 'resend'])
            ->middleware(['permission:email-service.send', 'throttle:10,1']);

        Route::get('notifications', [NotificationController::class, 'index'])->middleware('throttle:30,1');
        Route::get('notifications/latest', [NotificationController::class, 'latest'])->middleware('throttle:30,1');
        Route::patch('notifications/read-all', [NotificationController::class, 'readAll'])->middleware('throttle:30,1');
        Route::patch('notifications/{notification}', [NotificationController::class, 'read'])->middleware('throttle:30,1');

        Route::get('exports/students', [ExportController::class, 'students'])
            ->middleware(['permission:students.export', 'throttle:20,1']);
        Route::get('exports/personnel', [ExportController::class, 'personnel'])
            ->middleware(['permission:personnel.export', 'throttle:20,1']);
    });

    Route::middleware('throttle:60,1')->group(function (): void {
        Route::get('/website', [WebsitePublicController::class, 'home']);
        Route::get('/website/news', [WebsitePublicController::class, 'news']);
        Route::get('/website/news/{slug}', [WebsitePublicController::class, 'show']);
    });

    Route::prefix('pmbm/public')->group(function (): void {
            Route::get('/information', [PmbmPublicRegistrationController::class, 'information']);
            Route::get('/requirements', [PmbmPublicRegistrationController::class, 'requirements']);
            Route::get('/fees', [PmbmPublicRegistrationController::class, 'fees']);
            Route::get('/schedules', [PmbmPublicRegistrationController::class, 'schedules']);
            Route::post('/drafts', [PmbmPublicRegistrationController::class, 'createDraft']);
            Route::patch('/drafts/{token}', [PmbmPublicRegistrationController::class, 'updateDraft']);
            Route::post('/drafts/{token}/submit', [PmbmPublicRegistrationController::class, 'submitDraft']);
            Route::post('/registrations', [PmbmPublicRegistrationController::class, 'register']);
            Route::get('/status/{token?}', [PmbmPublicRegistrationController::class, 'status']);
            Route::get('/drafts/{token}/documents', [PmbmPublicRegistrationController::class, 'documents']);
            Route::post('/drafts/{token}/documents', [PmbmPublicRegistrationController::class, 'uploadDocument']);
            Route::post('/drafts/{token}/documents/{document}/replace', [PmbmPublicRegistrationController::class, 'replaceDocument']);
            Route::delete('/drafts/{token}/documents/{document}', [PmbmPublicRegistrationController::class, 'deleteDocument']);
            Route::get('/drafts/{token}/documents/{document}/download', [PmbmPublicRegistrationController::class, 'downloadDocument']);
            Route::get('/drafts/{token}/acceptance', [PmbmPublicRegistrationController::class, 'acceptance']);
            Route::post('/drafts/{token}/payments', [PmbmPublicPaymentController::class, 'store']);
            Route::get('/drafts/{token}/payments', [PmbmPublicPaymentController::class, 'index']);
        });

});
