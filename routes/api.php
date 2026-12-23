<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Backoffice\AdminController as BackofficeAdminController;
use App\Http\Controllers\Api\Backoffice\AuthController as BackofficeAuthController;
use App\Http\Controllers\Api\Backoffice\DashboardController as BackofficeDashboardController;
use App\Http\Controllers\Api\Backoffice\OrderController as BackofficeOrderController;
use App\Http\Controllers\Api\Backoffice\PaymentController as BackofficePaymentController;
use App\Http\Controllers\Api\Backoffice\PermissionController as BackofficePermissionController;
use App\Http\Controllers\Api\Backoffice\RoleController as BackofficeRoleController;
use App\Http\Controllers\Api\Backoffice\TicketController as BackofficeTicketController;
use App\Http\Controllers\Api\Backoffice\UserController as BackofficeUserController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\TicketController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware('throttle:api')
    ->group(function (): void {
        // Public & Authenticated Auth Routes
        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::middleware('throttle:auth')->group(function (): void {
                Route::post('/register', [AuthController::class, 'register'])->name('register');
                Route::post('/login', [AuthController::class, 'login'])->name('login');
            });

            Route::middleware('auth:sanctum')->group(function (): void {
                Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
                Route::get('/me', [AuthController::class, 'me'])->name('me');
            });
        });

        // Public Ticket Routes (Cursor Pagination + Filter)
        Route::prefix('tickets')
            ->name('tickets.')
            ->withoutMiddleware('throttle:api')
            ->middleware('throttle:tickets-read')
            ->group(function (): void {
                Route::get('/', [TicketController::class, 'index'])->name('index');
                Route::get('/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('show');
            });

        // Authenticated Booking Routes (Customer & Admin)
        Route::middleware(['auth:sanctum', 'role:customer,admin'])
            ->prefix('orders')
            ->name('orders.')
            ->group(function (): void {
                Route::get('/', [OrderController::class, 'index'])->name('index');
                Route::post('/', [OrderController::class, 'store'])
                    ->middleware(['throttle:booking', 'idempotency'])
                    ->name('store');
                Route::get('/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('show');
            });

        // Admin-only Routes (Legacy Week 1 RBAC - deprecated in favor of /api/v1/backoffice/tickets)
        Route::middleware(['auth:sanctum', 'role:admin'])
            ->prefix('admin')
            ->name('admin.')
            ->group(function (): void {
                Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
            });

        // Dedicated Backoffice API Routes (Isolated Admin Guard + Spatie RBAC)
        Route::prefix('backoffice')
            ->name('backoffice.')
            ->withoutMiddleware('throttle:api')
            ->middleware('throttle:backoffice-api')
            ->group(function (): void {
                Route::prefix('auth')->name('auth.')->group(function (): void {
                    Route::post('/login', [BackofficeAuthController::class, 'login'])
                        ->middleware('throttle:backoffice-auth')
                        ->name('login');

                    Route::middleware('admin.api')->group(function (): void {
                        Route::post('/logout', [BackofficeAuthController::class, 'logout'])->name('logout');
                        Route::get('/me', [BackofficeAuthController::class, 'me'])->name('me');
                    });
                });

                Route::middleware('admin.api')->group(function (): void {
                    // Permission Tree (for Role & Admin management)
                    Route::get('/permissions/tree', [BackofficePermissionController::class, 'tree'])
                        ->middleware('permission:roles.view_list|roles.create|roles.update')
                        ->name('permissions.tree');

                    // Roles CRUD
                    Route::prefix('roles')->name('roles.')->group(function (): void {
                        Route::get('/all', [BackofficeRoleController::class, 'all'])
                            ->middleware('permission:roles.view_list|admins.create|admins.update')
                            ->name('all');
                        Route::get('/', [BackofficeRoleController::class, 'index'])
                            ->middleware('permission:roles.view_list')
                            ->name('index');
                        Route::post('/', [BackofficeRoleController::class, 'store'])
                            ->middleware('permission:roles.create')
                            ->name('store');
                        Route::get('/{role}', [BackofficeRoleController::class, 'show'])
                            ->whereNumber('role')
                            ->middleware('permission:roles.view_detail')
                            ->name('show');
                        Route::match(['put', 'patch'], '/{role}', [BackofficeRoleController::class, 'update'])
                            ->whereNumber('role')
                            ->middleware('permission:roles.update')
                            ->name('update');
                        Route::delete('/{role}', [BackofficeRoleController::class, 'destroy'])
                            ->whereNumber('role')
                            ->middleware('permission:roles.delete')
                            ->name('destroy');
                    });

                    // Admins CRUD
                    Route::prefix('admins')->name('admins.')->group(function (): void {
                        Route::get('/', [BackofficeAdminController::class, 'index'])
                            ->middleware('permission:admins.view_list')
                            ->name('index');
                        Route::post('/', [BackofficeAdminController::class, 'store'])
                            ->middleware('permission:admins.create')
                            ->name('store');
                        Route::get('/{admin}', [BackofficeAdminController::class, 'show'])
                            ->whereNumber('admin')
                            ->middleware('permission:admins.view_detail')
                            ->name('show');
                        Route::match(['put', 'patch'], '/{admin}', [BackofficeAdminController::class, 'update'])
                            ->whereNumber('admin')
                            ->middleware('permission:admins.update')
                            ->name('update');
                        Route::delete('/{admin}', [BackofficeAdminController::class, 'destroy'])
                            ->whereNumber('admin')
                            ->middleware('permission:admins.delete')
                            ->name('destroy');
                    });

                    // Users (Customers) CRUD
                    Route::prefix('users')->name('users.')->group(function (): void {
                        Route::get('/', [BackofficeUserController::class, 'index'])
                            ->middleware('permission:users.view_list')
                            ->name('index');
                        Route::post('/', [BackofficeUserController::class, 'store'])
                            ->middleware('permission:users.create')
                            ->name('store');
                        Route::get('/{user}', [BackofficeUserController::class, 'show'])
                            ->whereNumber('user')
                            ->middleware('permission:users.view_detail')
                            ->name('show');
                        Route::match(['put', 'patch'], '/{user}', [BackofficeUserController::class, 'update'])
                            ->whereNumber('user')
                            ->middleware('permission:users.update')
                            ->name('update');
                        Route::delete('/{user}', [BackofficeUserController::class, 'destroy'])
                            ->whereNumber('user')
                            ->middleware('permission:users.delete')
                            ->name('destroy');
                        Route::get('/{user}/orders', [BackofficeUserController::class, 'orders'])
                            ->whereNumber('user')
                            ->middleware('permission:users.view_detail|orders.view_list')
                            ->name('orders');
                    });

                    // Tickets CRUD
                    Route::prefix('tickets')->name('tickets.')->group(function (): void {
                        Route::get('/', [BackofficeTicketController::class, 'index'])
                            ->middleware('permission:tickets.view_list')
                            ->name('index');
                        Route::post('/', [BackofficeTicketController::class, 'store'])
                            ->middleware('permission:tickets.create')
                            ->name('store');
                        Route::get('/{ticket}', [BackofficeTicketController::class, 'show'])
                            ->whereNumber('ticket')
                            ->middleware('permission:tickets.view_detail')
                            ->name('show');
                        Route::match(['put', 'patch'], '/{ticket}', [BackofficeTicketController::class, 'update'])
                            ->whereNumber('ticket')
                            ->middleware('permission:tickets.update')
                            ->name('update');
                        Route::delete('/{ticket}', [BackofficeTicketController::class, 'destroy'])
                            ->whereNumber('ticket')
                            ->middleware('permission:tickets.delete')
                            ->name('destroy');
                    });

                    // Dashboard Summary
                    Route::get('/dashboard/summary', [BackofficeDashboardController::class, 'summary'])
                        ->name('dashboard.summary');

                    // Orders CRUD
                    Route::prefix('orders')->name('orders.')->group(function (): void {
                        Route::get('/', [BackofficeOrderController::class, 'index'])
                            ->middleware('permission:orders.view_list')
                            ->name('index');
                        Route::post('/', [BackofficeOrderController::class, 'store'])
                            ->middleware('permission:orders.create')
                            ->name('store');
                        Route::get('/{order}', [BackofficeOrderController::class, 'show'])
                            ->whereNumber('order')
                            ->middleware('permission:orders.view_detail')
                            ->name('show');
                        Route::match(['put', 'patch'], '/{order}', [BackofficeOrderController::class, 'update'])
                            ->whereNumber('order')
                            ->middleware('permission:orders.update')
                            ->name('update');
                        Route::delete('/{order}', [BackofficeOrderController::class, 'destroy'])
                            ->whereNumber('order')
                            ->middleware('permission:orders.delete')
                            ->name('destroy');
                    });

                    // Payments CRUD
                    Route::prefix('payments')->name('payments.')->group(function (): void {
                        Route::get('/', [BackofficePaymentController::class, 'index'])
                            ->middleware('permission:payments.view_list')
                            ->name('index');
                        Route::post('/', [BackofficePaymentController::class, 'store'])
                            ->middleware('permission:payments.create')
                            ->name('store');
                        Route::get('/{payment}', [BackofficePaymentController::class, 'show'])
                            ->whereNumber('payment')
                            ->middleware('permission:payments.view_detail')
                            ->name('show');
                        Route::match(['put', 'patch'], '/{payment}', [BackofficePaymentController::class, 'update'])
                            ->whereNumber('payment')
                            ->middleware('permission:payments.update')
                            ->name('update');
                        Route::delete('/{payment}', [BackofficePaymentController::class, 'destroy'])
                            ->whereNumber('payment')
                            ->middleware('permission:payments.delete')
                            ->name('destroy');
                    });
                });
            });
    });
