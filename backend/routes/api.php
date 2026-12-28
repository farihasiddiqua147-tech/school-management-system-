<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\LibraryController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PlatformManagementController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SchoolController;
use App\Http\Controllers\Api\SchoolRecordController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\SubscriptionPaymentController;
use App\Http\Controllers\Api\SuperAdminController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [HealthController::class, 'show']);
Route::get('/plans', [PlanController::class, 'index']);
Route::get('/platform-info', [PlatformManagementController::class, 'publicInfo']);
Route::post('/register-school', [AuthController::class, 'registerSchool'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/forgot-password', [PasswordResetController::class, 'requestLink'])->middleware('throttle:5,1');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/dashboard', [SchoolController::class, 'dashboard']);

    Route::get('/library/books', [LibraryController::class, 'books']);
    Route::post('/library/books', [LibraryController::class, 'storeBook']);
    Route::get('/library/loans', [LibraryController::class, 'loans']);
    Route::post('/library/loans', [LibraryController::class, 'storeLoan']);
    Route::patch('/library/loans/{loan}/return', [LibraryController::class, 'returnLoan']);
    Route::post('/library/loans/{loan}/return', [LibraryController::class, 'returnLoan']);

    Route::get('/inventory', [InventoryController::class, 'index']);
    Route::post('/inventory', [InventoryController::class, 'store']);
    Route::patch('/inventory/{item}', [InventoryController::class, 'update']);
    Route::delete('/inventory/{item}', [InventoryController::class, 'destroy']);
    Route::get('/reports/students/{student}', [ReportController::class, 'student']);
    Route::get('/reports/fee-receipts/{payment}', [ReportController::class, 'feeReceipt']);
    Route::get('/subscription-payments', [SubscriptionPaymentController::class, 'mine']);
    Route::post('/subscription-payments', [SubscriptionPaymentController::class, 'submit']);
    Route::get('/school', [SchoolController::class, 'show']);
    Route::patch('/school', [SchoolController::class, 'update']);
    Route::post('/school/branding', [SchoolController::class, 'uploadBranding']);

    Route::get('/students', [StudentController::class, 'index']);
    Route::post('/students', [StudentController::class, 'store']);
    Route::get('/students/{student}', [StudentController::class, 'show']);
    Route::patch('/students/{student}', [StudentController::class, 'update']);
    Route::delete('/students/{student}', [StudentController::class, 'destroy']);

    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::patch('/users/{user}/status', [UserController::class, 'updateStatus']);
    Route::patch('/users/{user}/guardian-students', [UserController::class, 'updateGuardianStudents']);

    Route::get('/records/{module}', [SchoolRecordController::class, 'index']);
    Route::post('/records/{module}', [SchoolRecordController::class, 'store']);
    Route::patch('/records/{module}/{record}', [SchoolRecordController::class, 'update']);
    Route::delete('/records/{module}/{record}', [SchoolRecordController::class, 'destroy']);

    Route::get('/subscription-invoices', [PlatformManagementController::class, 'myRenewalInvoices']);
    Route::get('/support-tickets', [PlatformManagementController::class, 'supportTickets']);
    Route::post('/support-tickets', [PlatformManagementController::class, 'createSupportTicket']);
    Route::patch('/support-tickets/{ticket}', [PlatformManagementController::class, 'updateSupportTicket']);
    Route::get('/identity-verification', [PlatformManagementController::class, 'myIdentityRequests']);
    Route::post('/identity-verification', [PlatformManagementController::class, 'submitIdentityRequest']);
    Route::post('/coupons/validate', [PlatformManagementController::class, 'validateCoupon']);

    Route::prefix('/super-admin')->group(function (): void {
        Route::get('/settings', [PlatformManagementController::class, 'settings']);
        Route::patch('/settings', [PlatformManagementController::class, 'updateSettings']);
        Route::post('/settings/branding', [PlatformManagementController::class, 'uploadBranding']);
        Route::get('/reports', [PlatformManagementController::class, 'reports']);
        Route::get('/audit-logs', [PlatformManagementController::class, 'auditLogs']);
        Route::get('/renewal-invoices', [PlatformManagementController::class, 'renewalInvoices']);
        Route::patch('/renewal-invoices/{invoice}', [PlatformManagementController::class, 'updateRenewalInvoice']);
        Route::get('/coupons', [PlatformManagementController::class, 'coupons']);
        Route::post('/coupons', [PlatformManagementController::class, 'createCoupon']);
        Route::patch('/coupons/{coupon}', [PlatformManagementController::class, 'updateCoupon']);
        Route::delete('/coupons/{coupon}', [PlatformManagementController::class, 'deleteCoupon']);
        Route::get('/support-tickets', [PlatformManagementController::class, 'supportTickets']);
        Route::patch('/support-tickets/{ticket}', [PlatformManagementController::class, 'updateSupportTicket']);
        Route::get('/security-alerts', [PlatformManagementController::class, 'securityAlerts']);
        Route::patch('/security-alerts/{alert}', [PlatformManagementController::class, 'updateSecurityAlert']);
        Route::get('/identity-verification', [PlatformManagementController::class, 'identityRequests']);
        Route::patch('/identity-verification/{verification}', [PlatformManagementController::class, 'reviewIdentityRequest']);
        Route::get('/overview', [SuperAdminController::class, 'overview']);
        Route::get('/plans', [SuperAdminController::class, 'plans']);
        Route::get('/subscription-payments', [SubscriptionPaymentController::class, 'all']);
        Route::post('/subscription-payments/{payment}/review', [SubscriptionPaymentController::class, 'review']);
        Route::post('/plans', [SuperAdminController::class, 'storePlan']);
        Route::patch('/plans/{plan}', [SuperAdminController::class, 'updatePlan']);
        Route::get('/schools', [SuperAdminController::class, 'schools']);
        Route::get('/schools/pending', [SuperAdminController::class, 'pendingSchools']);
        Route::post('/schools/{school}/approve', [SuperAdminController::class, 'approveSchool']);
        Route::post('/schools/{school}/reject', [SuperAdminController::class, 'rejectSchool']);
        Route::post('/schools/{school}/suspend', [SuperAdminController::class, 'suspendSchool']);
        Route::post('/schools/{school}/reactivate', [SuperAdminController::class, 'reactivateSchool']);
        Route::patch('/schools/{school}/subscription', [SuperAdminController::class, 'updateSchoolSubscription']);
    });
});
