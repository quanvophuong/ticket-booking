<?php

use App\Http\Controllers\Backoffice\Web\AdminController;
use App\Http\Controllers\Backoffice\Web\AuthController;
use App\Http\Controllers\Backoffice\Web\DashboardController;
use App\Http\Controllers\Backoffice\Web\ForgotPasswordController;
use App\Http\Controllers\Backoffice\Web\OrderController;
use App\Http\Controllers\Backoffice\Web\PaymentController;
use App\Http\Controllers\Backoffice\Web\ResetPasswordController;
use App\Http\Controllers\Backoffice\Web\RoleController;
use App\Http\Controllers\Backoffice\Web\TicketController;
use App\Http\Controllers\Backoffice\Web\UserController;
use Illuminate\Support\Facades\Route;

// Public Backoffice Web Auth & Password Recovery Routes
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:backoffice-auth')
    ->name('login.submit');

Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])
    ->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])
    ->middleware('throttle:backoffice-auth')
    ->name('password.email');

Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])
    ->name('password.reset');
Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware('throttle:backoffice-auth')
    ->name('password.update');

// Authenticated Backoffice Portal Routes (Guard: admin)
Route::middleware('admin.auth')->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/roles', [RoleController::class, 'index'])
        ->middleware('permission:roles.view_list')
        ->name('roles.index');
    Route::get('/admins', [AdminController::class, 'index'])
        ->middleware('permission:admins.view_list')
        ->name('admins.index');

    Route::get('/users', [UserController::class, 'index'])
        ->middleware('permission:users.view_list')
        ->name('users.index');
    Route::get('/tickets', [TicketController::class, 'index'])
        ->middleware('permission:tickets.view_list')
        ->name('tickets.index');

    Route::get('/orders', [OrderController::class, 'index'])
        ->middleware('permission:orders.view_list')
        ->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])
        ->whereNumber('order')
        ->middleware('permission:orders.view_detail')
        ->name('orders.show');
    Route::get('/payments', [PaymentController::class, 'index'])
        ->middleware('permission:payments.view_list')
        ->name('payments.index');

    Route::any('/{any}', static function (): never {
        abort(404);
    })->where('any', '.*');
});
