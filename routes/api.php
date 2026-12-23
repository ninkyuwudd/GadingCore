<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ActivationController;
use App\Http\Controllers\MachineScanController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\MasterMachineController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\RegionController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Public access
Route::get('region/{level}', [RegionController::class, 'index']);
Route::get('region/{level}/{code}', [RegionController::class, 'show']);
// GET /v1/branch/by-city
Route::get('branch/by-city', [BranchController::class, 'getByCity']);
// Printable machine label opened from the customer app (signed link, 7 days)
Route::get('public/machine-label/{id}', [MachineScanController::class, 'publicLabel'])
    ->whereUuid('id')->middleware(['signed:relative', 'throttle:60,1'])->name('machine-label.public');
Route::get('public/machine-labels', [MachineScanController::class, 'publicLabels'])
    ->middleware(['signed:relative', 'throttle:60,1'])->name('machine-labels.public');
Route::prefix('master')->group(function () {
    Route::get('city', [ MasterDataController::class, 'getCities']);
    Route::get('mst_machine', [ MasterDataController::class, 'getMstMachines']);
    Route::get('mst_machine/{barcode}', [ MasterDataController::class, 'findMstMachineByBarcode']);
});

// grouping `/auth` prefix to all routes
Route::prefix('auth')->group(function () {
    // POST /v1/auth/register
    Route::post('register', [AuthController::class, 'register']);
    // POST /v1/auth/login
    Route::post('login', [AuthController::class, 'login']);
    // POST /v1/auth/forgot-password
    Route::post('forgot-password', [AuthController::class, 'requestResetPassword']);
    // POST /v1/auth/reset-password
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
    // Activation of a customer pre-registered by an admin (QR Aktivasi)
    Route::middleware('throttle:20,1')->group(function () {
        Route::get('activation/{code}', [ActivationController::class, 'show']);
        Route::post('activation/{code}/otp', [ActivationController::class, 'requestOtp'])->middleware('throttle:5,10');
        Route::post('activation/{code}/verify', [ActivationController::class, 'verify']);
    });
    // POST /v1/auth/email/verify
    // Route::get('email/verify', [AuthController::class, 'verificationNotice'])
    //     ->name('verification.notice');
    // POST /v1/email/verify/{id}/{hash}
    // Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    //     ->name('verification.verify');
    // Route::post('email/verification-notification', [AuthController::class, 'resendEmailVerification'])
    //     ->middleware([ 'verifiedCustom', 'jwt.auth' ])->name('verification.send');

    Route::middleware('jwt.auth')->group(function () {
        Route::post('change-password', [AuthController::class, 'changePassword']);
        Route::post('device-token', [AuthController::class, 'updateDeviceToken']);
        Route::post('verify', [AuthController::class, 'verifyRegistration']);
        Route::post('email/verification-notification', [AuthController::class, 'resendVerifyEmail']);

        Route::post('otp', [AuthController::class, 'requestOtp']);
    });
});

// All app features require a verified account for customers (OTP). The /auth
// routes above stay reachable so customers can request and enter the OTP.
Route::middleware(['jwt.auth', 'otp.verified'])->group(function () {
    // Machine QR stickers: scan + service history of one unit
    Route::get('machine-scan', [MachineScanController::class, 'scan']);
    Route::get('machine/{id}/history', [MachineScanController::class, 'history'])->whereUuid('id');
    Route::get('machine/label-link', [MachineScanController::class, 'labelsLink']);
    Route::get('machine/{id}/label-link', [MachineScanController::class, 'labelLink'])->whereUuid('id');
    // grouping `/customer` prefix to all routes
    Route::prefix('customer')->group(function () {
        // GET /v1/customer/profile
        Route::get('profile', [CustomerController::class, 'getProfile']);
        // PUT /v1/customer/datacompletion
        Route::put('address', [CustomerController::class, 'fillAddressData']);
        Route::put('profile', [CustomerController::class, 'fillProfileData']);
    });

    Route::prefix('machine')->group(function () {
        Route::get('', [MachineController::class, 'index']);
        Route::get('search', [MachineController::class, 'simpleSearch']);
        Route::get('{id}', [MachineController::class, 'find']);
        Route::post('', [MachineController::class, 'create']);
        Route::put('{id}', [MachineController::class, 'update']);
        Route::delete('{id}', [MachineController::class, 'delete']);
    });

    Route::prefix('master-machine')->group(function () {
        Route::get('', [MasterMachineController::class, 'index']);
        Route::get('{id}', [MasterMachineController::class, 'find']);
    });

    Route::prefix('service')->group(function () {
        Route::get('', [ServiceController::class, 'index']);
        Route::get('{service_id}', [ServiceController::class, 'getDetail']);
        Route::post('booking', [ServiceController::class, 'customerBooking']);
        Route::put('booking/{service_id}', [ServiceController::class, 'customerUpdateBooking']);
        Route::put('{service_id}/cancel', [ServiceController::class, 'cancel']);
        Route::put('{service_id}/finish', [ServiceController::class, 'finish']);
    });

    // POST /v1/image/upload
    Route::post('image/upload', [ImageController::class, 'upload']);

    // GET /v1/banner (active banners for the mobile app)
    Route::get('banner', [BannerController::class, 'active']);


    Route::prefix('inbox')->group(function () {
        Route::get('', [InboxController::class, 'index']);
        Route::get('count', [InboxController::class, 'count']);
        Route::post('read/{id}', [InboxController::class, 'read']);
        Route::post('read-all', [InboxController::class, 'readAll']);
    });

    Route::prefix('admin')->group(function() {
        Route::get('dashboard', [Admin\ServiceController::class, 'analytics']);
        // GET /v1/admin/storage-usage (photo storage indicator, Super Admin)
        Route::get('storage-usage', [Admin\StorageUsageController::class, 'index']);
        Route::get('performance', [Admin\PerformanceReportController::class, 'index']);
        // Dashboard: technician status; technician profile (history + rating)
        Route::get('technician-status', [Admin\TechnicianOverviewController::class, 'status']);
        Route::get('technician/{id}/profile', [Admin\TechnicianOverviewController::class, 'profile'])->whereUuid('id');
        // Laporan › Perjalanan Pesanan (Super Admin: all; Admin: own branches)
        Route::get('order-journey', [Admin\OrderJourneyController::class, 'index']);
        Route::get('order-journey/export', [Admin\OrderJourneyController::class, 'export']);
        Route::get('performance/export', [Admin\PerformanceReportController::class, 'export']);
        Route::get('advanced-analysis', [Admin\AdvancedReportController::class, 'index']);
        Route::get('advanced-analysis/export', [Admin\AdvancedReportController::class, 'export']);
        Route::get('quality-workflows', [Admin\QualityWorkflowController::class, 'index']);
        Route::get('quality-workflows/export', [Admin\QualityWorkflowController::class, 'export']);
        Route::put('quality-workflows/warranty-policy', [Admin\QualityWorkflowController::class, 'updatePolicy']);
        Route::get('quality-workflows/{type}/{id}/history', [Admin\QualityWorkflowController::class, 'history'])->whereUuid('id');
        Route::post('quality-workflows/complaints', [Admin\QualityWorkflowController::class, 'createComplaint']);
        Route::put('quality-workflows/complaints/{id}', [Admin\QualityWorkflowController::class, 'updateComplaint'])->whereUuid('id');
        Route::post('quality-workflows/claims', [Admin\QualityWorkflowController::class, 'createClaim']);
        Route::put('quality-workflows/claims/{id}', [Admin\QualityWorkflowController::class, 'decideClaim'])->whereUuid('id');
        Route::get('operations-report', [Admin\OperationsReportController::class, 'index']);
        Route::get('sla-billing', [Admin\SlaBillingController::class, 'index']);
        Route::get('sla-billing/export', [Admin\SlaBillingController::class, 'export']);
        Route::post('sla-billing/policies', [Admin\SlaBillingController::class, 'savePolicy']);
        Route::post('sla-billing/holidays', [Admin\SlaBillingController::class, 'addHoliday']);
        Route::delete('sla-billing/holidays/{id}', [Admin\SlaBillingController::class, 'removeHoliday'])->whereNumber('id');
        Route::post('sla-billing/invoices', [Admin\SlaBillingController::class, 'issue']);
        Route::post('sla-billing/invoices/{id}/payments', [Admin\SlaBillingController::class, 'recordPayment'])->whereUuid('id');
        Route::post('sla-billing/{type}/{id}/void', [Admin\SlaBillingController::class, 'voidEntry'])->whereUuid('id');
        Route::get('operations-report/export', [Admin\OperationsReportController::class, 'export']);
        Route::put('operations-report/classification/{id}', [Admin\OperationsReportController::class, 'classify'])->whereUuid('id');
        Route::prefix('role')->group(function() {
            // GET /v1/admin/role
            Route::get('', [RoleController::class, 'index']);
            // GET /v1/admin/role/{role_id}
            Route::get('{role_id}', [RoleController::class, 'detail']);
            // POST /v1/admin/role
            Route::post('', [RoleController::class, 'create']);
            // PUT /v1/admin/role/{role_id}
            Route::put('{role_id}', [RoleController::class, 'update']);
        });

        Route::prefix('profile')->group(function() {
            // GET /v1/admin/profile
            Route::get('', [UserController::class, 'getSelfProfile']);
            // PUT /v1/admin/profile
            Route::put('', [UserController::class, 'selfProfileUpdate']);
        });

        Route::prefix('user')->group(function() {
            // GET /v1/admin/user
            Route::get('', [UserController::class, 'index']);
            // GET /v1/admin/user/search
            Route::get('search', [UserController::class, 'simpleSearch']);
            // Excel import of users (template with dropdowns + check/commit)
            Route::get('import-template', [UserController::class, 'importTemplate']);
            Route::post('import', [UserController::class, 'import']);
            // GET /v1/admin/user/{user_id}
            Route::get('{user_id}', [UserController::class, 'detail']);
            // POST /v1/admin/user
            Route::post('', [UserController::class, 'create']);
            // PUT /v1/admin/user/{user_id}
            Route::put('{user_id}', [UserController::class, 'update']);
            // DELETE /v1/admin/user/{user_id} (soft delete, see DataDeletionController)
            Route::delete('{user_id}', [Admin\DataDeletionController::class, 'user']);
        });

        Route::prefix('machine')->group(function() {
            // GET /v1/admin/machine/search
            Route::get('', [Admin\MachineController::class, 'index']);
            Route::get('search', [Admin\MachineController::class, 'search']);
            Route::get('{id}', [Admin\MachineController::class, 'find']);
        });

        Route::prefix('master-machine')->group(function () {
            Route::get('', [Admin\MasterMachineController::class, 'index']);
            Route::get('import-template', [Admin\MasterMachineController::class, 'importTemplate']);
            Route::post('import', [Admin\MasterMachineController::class, 'import']);
            Route::get('{id}', [Admin\MasterMachineController::class, 'find']);
            Route::post('', [Admin\MasterMachineController::class, 'create']);
            Route::put('{id}', [Admin\MasterMachineController::class, 'update']);
            Route::delete('{id}', [Admin\DataDeletionController::class, 'masterMachine']);
        });

        Route::prefix('banner')->group(function () {
            Route::get('', [Admin\BannerController::class, 'index']);
            Route::post('', [Admin\BannerController::class, 'create']);
            Route::put('{id}', [Admin\BannerController::class, 'update'])->whereUuid('id');
            Route::delete('{id}', [Admin\BannerController::class, 'delete'])->whereUuid('id');
        });

        Route::prefix('machine-category')->group(function () {
            Route::get('', [Admin\MachineCategoryController::class, 'index']);
            Route::get('{id}', [Admin\MachineCategoryController::class, 'find']);
            Route::post('', [Admin\MachineCategoryController::class, 'create']);
            Route::put('{id}', [Admin\MachineCategoryController::class, 'update']);
            Route::delete('{id}', [Admin\MachineCategoryController::class, 'delete']);
        });

        // grouping `/branch` prefix to all routes
        Route::prefix('branch')->group(function () {
            // GET /v1/admin/branch
            Route::get('', [BranchController::class, 'getList']);
            // POST /v1/admin/branch
            Route::post('', [BranchController::class, 'create']);
            // PUT /v1/admin/branch/{branch_id}
            Route::put('{branch_id}', [BranchController::class, 'update']);
            // GET /v1/admin/branch/{branch_id}
            Route::get('{branch_id}', [BranchController::class, 'getDetail']);
            // DELETE /v1/admin/branch/{branch_id} (soft delete, see DataDeletionController)
            Route::delete('{branch_id}', [Admin\DataDeletionController::class, 'branch']);
        });

        Route::prefix('service')->group(function() {
            // GET /v1/admin/service
            Route::get('', [Admin\ServiceController::class, 'index']);
            Route::get('technician-locations', [Admin\TechnicianLocationController::class, 'index']);
            // GET /v1/admin/service/technician-locations/latest (one row per technician)
            Route::get('technician-locations/latest', [Admin\TechnicianLocationController::class, 'latestByTechnician']);
            // POST /v1/admin/service/technician-locations/idle (technician app, on open, only when no job)
            Route::post('technician-locations/idle', [Admin\TechnicianLocationController::class, 'storeIdle']);
            // GET /v1/admin/service/map-overview (dashboard map: customers + idle technicians)
            Route::get('map-overview', [Admin\TechnicianLocationController::class, 'mapOverview']);
            Route::get('export', [Admin\ServiceController::class, 'export']);
            Route::get('export-activity', [Admin\ServiceController::class, 'exportActivity']);
            // POST /v1/admin/service
            Route::post('', [Admin\ServiceController::class, 'create']);
            // GET /v1/admin/service/{service_id}
            Route::get('{service_id}', [Admin\ServiceController::class, 'getDetail']);
            // PUT /v1/admin/service/{service_id}/accept
            Route::put('{service_id}/data', [Admin\ServiceController::class, 'updateData']);
            // PUT /v1/admin/service/{service_id}/accept
            Route::put('{service_id}/accepted', [Admin\ServiceController::class, 'accept']);
            Route::put('{service_id}/branch', [Admin\ServiceBranchController::class, 'transfer']);
            // PUT /v1/admin/service/{service_id}/reject
            Route::put('{service_id}/reject', [Admin\ServiceController::class, 'reject']);
            // PUT /v1/admin/service/{service_id}/assign
            Route::put('{service_id}/assign', [Admin\ServiceController::class, 'assignTechnician']);
            // PUT /v1/admin/service/{service_id}/processing
            Route::put('{service_id}/processing', [Admin\ServiceController::class, 'processing']);
            // PUT /v1/admin/service/{service_id}/waiting-approval
            Route::put('{service_id}/waiting-approval', [Admin\ServiceController::class, 'toApproval']);
            // PUT /v1/admin/service/{service_id}/list
            Route::post('{service_id}/list', [Admin\ServiceController::class, 'updateList']);
            // PUT /v1/admin/service/{service_id}/log-geo-location
            Route::post('{service_id}/geo-location', [Admin\ServiceController::class, 'logGeoLocation']);
        });

        Route::get('machine-labels', [Admin\CustomerActivationController::class, 'labels']);
        // Quick suggestions for the note written when a booking is accepted.
        Route::prefix('note-suggestion')->group(function () {
            Route::get('', [Admin\NoteSuggestionController::class, 'index']);
            Route::post('', [Admin\NoteSuggestionController::class, 'store']);
            Route::put('reorder', [Admin\NoteSuggestionController::class, 'reorder']);
            Route::put('{id}', [Admin\NoteSuggestionController::class, 'update'])->whereNumber('id');
            Route::delete('{id}', [Admin\NoteSuggestionController::class, 'destroy'])->whereNumber('id');
        });
        Route::prefix('customer')->group(function () {
            Route::get('', [Admin\CustomerController::class, 'index']);
            Route::post('pre-register', [Admin\CustomerActivationController::class, 'preRegister']);
            Route::get('{id}/activation', [Admin\CustomerActivationController::class, 'show'])->whereUuid('id');
            Route::post('{id}/activation', [Admin\CustomerActivationController::class, 'regenerate'])->whereUuid('id');
            Route::get('export-master', [Admin\CustomerReportController::class, 'exportMaster']);
            Route::get('{id}/overview', [Admin\CustomerReportController::class, 'overview']);
            Route::get('{id}/export-profile', [Admin\CustomerReportController::class, 'export']);
            // Manage a customer's machines from the detail page (admin service).
            Route::post('{id}/machine', [Admin\CustomerMachineController::class, 'store'])->whereUuid('id');
            Route::put('{id}/machine/{machineId}', [Admin\CustomerMachineController::class, 'update'])->whereUuid('id')->whereUuid('machineId');
            Route::delete('{id}/machine/{machineId}', [Admin\CustomerMachineController::class, 'destroy'])->whereUuid('id')->whereUuid('machineId');
            Route::get('{id}', [Admin\CustomerController::class, 'find']);
            Route::post('', [Admin\CustomerController::class, 'create']);
            Route::put('{id}', [Admin\CustomerController::class, 'update']);
            Route::delete('{id}', [Admin\DataDeletionController::class, 'customer']);
        });
    });
});
