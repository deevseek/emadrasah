<?php

declare(strict_types=1);

use App\Http\Controllers\Api\BriCallbackController;
use App\Http\Controllers\Api\RfidAttendanceController;
use App\Http\Controllers\Api\RfidDeviceCommandController;
use App\Http\Controllers\EmailService\IncomingEmailController;
use App\Http\Controllers\Api\Mobile\V1\AuthController;
use App\Http\Controllers\Api\Mobile\V1\AttendanceController;
use App\Http\Controllers\Api\Mobile\V1\ClassroomController;
use App\Http\Controllers\Api\Mobile\V1\DashboardController;
use App\Http\Controllers\Api\Mobile\V1\GradeController;
use App\Http\Controllers\Api\Mobile\V1\MenuController;
use App\Http\Controllers\Api\Mobile\V1\ParentPortalController;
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
    });
});
