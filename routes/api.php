<?php

use App\Http\Controllers\Api\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Api\Admin\ClassBookingController as AdminClassBookingController;
use App\Http\Controllers\Api\Admin\GymClassController as AdminGymClassController;
use App\Http\Controllers\Api\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Api\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Admin\VoucherController as AdminVoucherController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\Member\AttendanceController as MemberAttendanceController;
use App\Http\Controllers\Api\Member\ClassBookingController as MemberClassBookingController;
use App\Http\Controllers\Api\Member\GymClassController as MemberGymClassController;
use App\Http\Controllers\Api\Member\PaymentController as MemberPaymentController;
use App\Http\Controllers\Api\Member\PlanController as MemberPlanController;
use App\Http\Controllers\Api\Member\VoucherController as MemberVoucherController;
use App\Http\Controllers\Api\PaymentProofController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/dashboard', DashboardController::class);
    Route::get('/payments/{payment}/proof', [PaymentProofController::class, 'show']);

    Route::middleware('role:member')->group(function () {
        Route::get('/plans', [MemberPlanController::class, 'index']);
        Route::get('/plans/{plan}', [MemberPlanController::class, 'show']);
        Route::post('/vouchers/check', [MemberVoucherController::class, 'check']);

        Route::get('/my/payments', [MemberPaymentController::class, 'index']);
        Route::post('/my/payments', [MemberPaymentController::class, 'store']);
        Route::get('/my/payments/{payment}', [MemberPaymentController::class, 'show']);

        Route::get('/my/attendances', [MemberAttendanceController::class, 'index']);

        Route::get('/classes', [MemberGymClassController::class, 'index']);
        Route::post('/classes/{gymClass}/book', [MemberClassBookingController::class, 'store']);
        Route::get('/my/bookings', [MemberClassBookingController::class, 'index']);
        Route::patch('/my/bookings/{booking}/cancel', [MemberClassBookingController::class, 'cancel']);
    });

    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::apiResource('plans', AdminPlanController::class);
        Route::apiResource('vouchers', AdminVoucherController::class);
        Route::apiResource('users', AdminUserController::class)->except(['destroy']);
        Route::apiResource('classes', AdminGymClassController::class)->parameters(['classes' => 'gymClass']);

        Route::get('/classes/{gymClass}/bookings', [AdminClassBookingController::class, 'index']);
        Route::patch('/bookings/{booking}/attend', [AdminClassBookingController::class, 'attend']);

        Route::get('/payments', [AdminPaymentController::class, 'index']);
        Route::get('/payments/{payment}', [AdminPaymentController::class, 'show']);
        Route::post('/payments/{payment}/approve', [AdminPaymentController::class, 'approve']);
        Route::post('/payments/{payment}/reject', [AdminPaymentController::class, 'reject']);

        Route::get('/attendances', [AdminAttendanceController::class, 'index']);
        Route::post('/attendances', [AdminAttendanceController::class, 'store']);
        Route::delete('/attendances/{attendance}', [AdminAttendanceController::class, 'destroy']);
        Route::get('/members/active', [AdminAttendanceController::class, 'activeMembers']);

        Route::get('/reports', [AdminReportController::class, 'index']);
    });
});
